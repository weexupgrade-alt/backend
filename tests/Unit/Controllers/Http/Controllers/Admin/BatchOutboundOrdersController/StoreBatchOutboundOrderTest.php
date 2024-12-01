<?php

namespace Tests\Unit\Controllers\Http\Controllers\Admin\BatchOutboundOrdersController;

use App\OutboundOrderPickingBatch;
use App\Commodity;
use App\Models\RobotOrderJob;
use App\Models\WarehouseStorageCommodityBacklog;
use App\OrderItem;
use App\OutboundOrder;
use App\User;
use App\Warehouse;
use App\Jobs\Robot\OrderJob\BatchOutboundOrderCreateRobotOrderJob;
use Illuminate\Support\Facades\Queue;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Support\Facades\Artisan;
use SebastianBergmann\RecursionContext\InvalidArgumentException;
use PHPUnit\Framework\ExpectationFailedException;
use InvalidArgumentException as GlobalInvalidArgumentException;

class StoreBatchOutboundOrderTest extends RobotTestCase
{
    public function setUp(): void
    {
        parent::setUp();
    }

    /**
     * 模拟出库单
     * @param mixed $warehouseId
     * @param mixed $storageArea
     * @return \App\OutboundOrder
     * @throws BindingResolutionException
     * @throws Exception
     */
    public function mockOrder($warehouseId, $storageArea)
    {
        $user = \factory(User::class)->create();
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $user->id,
            'warehouse_id' => $warehouseId,
        ]);
        $order->state = OutboundOrder::STATE_WAITING_FOR_SORT;
        $order->stock_sufficiency = true;
        $order->save();

        $commodity = factory(Commodity::class)->create([
            'user_id' => $user->id,
        ]);

        $orderItem = factory(OrderItem::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity->id,
            'count' => \random_int(1, 100),
        ]);
        $orderItem->lock_status = OrderItem::SKU_SUFFINCIENCY;
        $orderItem->save();

        if (Warehouse::AREA_RACK == $storageArea) {
            $this->factoryWarehouseStorage($commodity, $order, $storageArea);
        } elseif (Warehouse::AREA_STACK == $storageArea) {
            $this->factoryWarehouseStorage($commodity, $order, $storageArea);
        } else {
            $this->factoryWarehouseStorage($commodity, $order, Warehouse::AREA_RACK);

            for ($i = 0; $i < 4; $i++) {
                $commodity = factory(Commodity::class)->create([
                    'user_id' => $user->id,
                ]);

                $orderItem = factory(OrderItem::class)->create([
                    'orderable_id' => $order->id,
                    'orderable_type' => OutboundOrder::class,
                    'commodity_id' => $commodity->id,
                    'count' => \random_int(1, 100),
                ]);
                $orderItem->lock_status = OrderItem::SKU_SUFFINCIENCY;
                $orderItem->save();

                // 流通区
                if ($i % 2 == 0) {
                    $this->factoryWarehouseStorage($commodity, $order, Warehouse::AREA_RACK);
                // 密集区
                } else {
                    $this->factoryWarehouseStorage($commodity, $order, Warehouse::AREA_STACK);
                }
            }
        }

        return $order;
    }

    /**
     * 创建从指定区域拣货的拣货批次
     * @param string $sortArea
     * @return \Illuminate\Testing\TestResponse $response
     * @throws BindingResolutionException
     * @throws InvalidArgumentException
     * @throws ExpectationFailedException
     * @throws GlobalInvalidArgumentException
     */
    public function storeBatchOutboundOrderSpecifySortArea($sortArea = 'rack', $sortWith = OutboundOrderPickingBatch::SORT_WITH_MANUAL, $containerId = 'rand')
    {
        $orderIds = [];
        for ($i = 0; $i < 10; $i++) {
            $order = $this->mockOrder(1, $sortArea);

            $backLogs = WarehouseStorageCommodityBacklog::with('commodity')
                ->where([
                    'source_id'     => $order->id,
                ])
                ->orderByDesc('created_at')
                ->get();

            /** @var WarehouseStorageCommodityBacklog $backLog */
            foreach ($backLogs as $backLog) {
                $backLog->container_id = 'rand' == $containerId ? \rand(1, RobotOrderJob::MAX_RACK_CONTAINER_ID) : $containerId;
                $backLog->storage_area = $sortArea;
                $backLog->save();
                $backLog->container->container_id = $backLog->container_id;
                $backLog->container->save();
            }

            $orderIds[] = $order->id;
        }

        $response = $this->adminSignIn()->postJson(
            route('admin.batch-outbound-orders.store'),
            [
                'ids' => $orderIds,
                'sortWith' => $sortWith,
                'orderType' => OutboundOrder::TYPE_OUTBOUND_ORDER,
            ]
        );

        return $response;
    }

    /**
     * storeBatchOutboundOrder - 纯流通区拣货 - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testStoreSortAreaRackSuccess()
    {
        $response = $this->storeBatchOutboundOrderSpecifySortArea();

        $response->assertOk();
        $this->assertEquals(
            1,
            OutboundOrderPickingBatch::query()
                ->where('sort_area', OutboundOrderPickingBatch::SORT_AREA_RACK)
                ->count()
        );
    }

    /**
     * storeBatchOutboundOrder - 纯密集区拣货 - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testStoreSortAreaStackSuccess()
    {
        $response = $this->storeBatchOutboundOrderSpecifySortArea(OutboundOrderPickingBatch::SORT_AREA_STACK);

        $response->assertOk();
        $this->assertEquals(
            1,
            OutboundOrderPickingBatch::query()
                ->where('sort_area', OutboundOrderPickingBatch::SORT_AREA_STACK)
                ->count()
        );
    }

    /**
     * storeBatchOutboundOrder - 混合区拣货 - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testStoreSortAreaMixSuccess()
    {
        $response = $this->storeBatchOutboundOrderSpecifySortArea(OutboundOrderPickingBatch::SORT_AREA_MIX);

        $response->assertOk();
        $this->assertEquals(
            1,
            OutboundOrderPickingBatch::query()
                ->where('sort_area', OutboundOrderPickingBatch::SORT_AREA_MIX)
                ->count()
        );
    }

    /**
     * storeBatchOutboundOrder 拣货方式为机器人 - 拣货区域为密集区 - 储位id > RobotOrderJob::MAX_STACK_CONTAINER_ID - 失败
     * @test
     * @group Unit/Controllers
     */
    public function testStoreSortWithRobotStackContainerIdLtMaxFail()
    {
        $response = $this->storeBatchOutboundOrderSpecifySortArea(
            OutboundOrderPickingBatch::SORT_AREA_STACK,
            OutboundOrderPickingBatch::SORT_WITH_ROBOT,
            \rand(RobotOrderJob::MAX_STACK_CONTAINER_ID + 1, 10000)
        );

        $response->assertStatus(422);
        $result = \array_filter(\json_decode($response->getContent(), true), function ($k) {
            return \mb_strpos($k, RobotOrderJob::MAX_STACK_CONTAINER_ID . ' 不能创建批次');
        });

        $this->assertEquals(1, \count($result));
    }

    /**
     * storeBatchOutboundOrder 拣货方式为机器人 - 拣货区域为流通区 - 储位id > RobotOrderJob::MAX_RACK_CONTAINER_ID - 失败
     * @test
     * @group Unit/Controllers
     */
    public function testStoreSortWithRobotRackContainerIdLtMaxFail()
    {
        $response = $this->storeBatchOutboundOrderSpecifySortArea(
            OutboundOrderPickingBatch::SORT_AREA_RACK,
            OutboundOrderPickingBatch::SORT_WITH_ROBOT,
            \rand(RobotOrderJob::MAX_RACK_CONTAINER_ID + 1, 10000)
        );

        $response->assertStatus(422);
        $result = \array_filter(\json_decode($response->getContent(), true), function ($k) {
            return \mb_strpos($k, RobotOrderJob::MAX_RACK_CONTAINER_ID . ' 不能创建批次');
        });
        $this->assertEquals(1, \count($result));
    }

    /**
     * storeBatchOutboundOrder - 纯密集区拣货 - 拣货方式为机器人 - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testStoreSortAreaStackSortWithRobotSuccess()
    {
        $response = $this->storeBatchOutboundOrderSpecifySortArea(
            OutboundOrderPickingBatch::SORT_AREA_STACK,
            OutboundOrderPickingBatch::SORT_WITH_ROBOT,
            \rand(1, (RobotOrderJob::MAX_STACK_CONTAINER_ID - 1))
        );

        $response->assertOk();
        $this->assertEquals(
            1,
            OutboundOrderPickingBatch::query()
                ->where('sort_area', OutboundOrderPickingBatch::SORT_AREA_STACK)
                ->where('sort_with', OutboundOrderPickingBatch::SORT_WITH_ROBOT)
                ->count()
        );
    }

    /**
     * storeBatchOutboundOrder - 混合区拣货 - 拣货方式为机器人 - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testStoreSortAreaMixSortWithRobotSuccess()
    {
        $response = $this->storeBatchOutboundOrderSpecifySortArea(
            OutboundOrderPickingBatch::SORT_AREA_MIX,
            OutboundOrderPickingBatch::SORT_WITH_ROBOT,
            \rand(1, (RobotOrderJob::MAX_STACK_CONTAINER_ID - 1))
        );

        $response->assertOk();
        $this->assertEquals(
            1,
            OutboundOrderPickingBatch::query()
                ->where('sort_area', OutboundOrderPickingBatch::SORT_AREA_MIX)
                ->where('sort_with', OutboundOrderPickingBatch::SORT_WITH_ROBOT)
                ->count()
        );
    }

    public function testCheckRobotPickableIsTrue()
    {
        $order = $this->mockOrder(1, 'rack');

        $backLogs = WarehouseStorageCommodityBacklog::with('commodity')
        ->where([
            'source_id'     => $order->id,
        ])
            ->orderByDesc('created_at')
            ->get();

        /** @var WarehouseStorageCommodityBacklog $backLog */
        foreach ($backLogs as $backLog) {
            $backLog->container_id = \rand(1, RobotOrderJob::MAX_RACK_CONTAINER_ID);
            $backLog->save();
            $backLog->container->container_id = $backLog->container_id;
            $backLog->container->save();
        }

        $robotPickable = $order->checkRobotPickable();
        $this->assertTrue($robotPickable);
    }

    public function testCheckRobotPickableNotTrue()
    {
        $order = $this->mockOrder(1, 'rack');

        $backLogs = WarehouseStorageCommodityBacklog::with('commodity')
        ->where([
            'source_id'     => $order->id,
        ])
            ->orderByDesc('created_at')
            ->get();

        /** @var WarehouseStorageCommodityBacklog $backLog */
        foreach ($backLogs as $backLog) {
            $backLog->container_id = \rand(RobotOrderJob::MAX_RACK_CONTAINER_ID + 1, 10000);
            $backLog->save();
            $backLog->container->container_id = $backLog->container_id;
            $backLog->container->save();
        }

        $robotPickable = $order->checkRobotPickable();
        $this->assertNotTrue($robotPickable);
    }

    public function testUpdateIsRobotPickableToOutboundOrders()
    {
        $order = $this->mockOrder(1, 'rack');

        $backLogs = WarehouseStorageCommodityBacklog::with('commodity')
        ->where([
            'source_id'     => $order->id,
        ])
            ->orderByDesc('created_at')
            ->get();

        /** @var WarehouseStorageCommodityBacklog $backLog */
        foreach ($backLogs as $backLog) {
            $backLog->container_id = \rand(1, RobotOrderJob::MAX_RACK_CONTAINER_ID);
            $backLog->save();
            $backLog->container->container_id = $backLog->container_id;
            $backLog->container->save();
        }
        $this->assertNotTrue($order->is_robot_pickable);

        Artisan::call('ones:update-is-robot-pickable-to-outbound-orders --confirm=yes');
        $this->assertTrue($order->refresh()->is_robot_pickable);
    }


    public function testAutoCreateRobotPickBatch()
    {
        Queue::fake();

        $orders = [];
        for ($i = 0; $i < 6; $i++) {
            $order = $this->mockOrder(1, 'rack');

            if (2 == $i || 3 == $i) {
                $order->order_type = OutboundOrder::TYPE_CUSTOMER_LABEL;
                $order->save();
            }

            if ($i > 3) {
                $order->order_type = OutboundOrder::TYPE_BILL_TO_THIRD;
                $order->save();
            }

            $backLogs = WarehouseStorageCommodityBacklog::with('commodity')
                ->where(['source_id' => $order->id,])
                ->orderByDesc('created_at')
                ->get();

            /** @var WarehouseStorageCommodityBacklog $backLog */
            foreach ($backLogs as $backLog) {
                $backLog->container_id = \rand(1, RobotOrderJob::MAX_RACK_CONTAINER_ID);
                $backLog->save();
                $backLog->container->container_id = $backLog->container_id;
                $backLog->container->save();
            }

            $order->checkRobotPickable();
        }

        Artisan::call('robot:robot-auto-create-pick-batch');

        foreach ($orders as $outBoundOrder) {
            $outBoundOrder->refresh();
            $this->assertNotNull($outBoundOrder->batch_id);
            $this->assertEquals(OutboundOrder::STATE_SORTING, $outBoundOrder->state);
        }

        Queue::assertPushed(BatchOutboundOrderCreateRobotOrderJob::class);
    }

    public function testUpdateIsRobotPickableToCustomerOutboundOrders()
    {
        $order = $this->mockOrder(1, 'rack');
        $order->order_type = OutboundOrder::TYPE_CUSTOMER_LABEL;
        $order->save();

        $backLogs = WarehouseStorageCommodityBacklog::with('commodity')
        ->where([
            'source_id'     => $order->id,
        ])
            ->orderByDesc('created_at')
            ->get();

        /** @var WarehouseStorageCommodityBacklog $backLog */
        foreach ($backLogs as $backLog) {
            $backLog->container_id = \rand(1, RobotOrderJob::MAX_RACK_CONTAINER_ID);
            $backLog->save();
            $backLog->container->container_id = $backLog->container_id;
            $backLog->container->save();
        }
        $this->assertNotTrue($order->is_robot_pickable);

        Artisan::call('ones:update-is-robot-pickable-to-customer-outbound-orders --confirm=yes');
        $this->assertTrue($order->refresh()->is_robot_pickable);
    }

    public function testCustomerOrderCheckRobotPickableIsTrue()
    {
        $order = $this->mockOrder(1, 'rack');
        $order->order_type = OutboundOrder::TYPE_CUSTOMER_LABEL;
        $order->save();

        $backLogs = WarehouseStorageCommodityBacklog::with('commodity')
        ->where([
            'source_id'     => $order->id,
        ])
            ->orderByDesc('created_at')
            ->get();

        /** @var WarehouseStorageCommodityBacklog $backLog */
        foreach ($backLogs as $backLog) {
            $backLog->container_id = \rand(1, RobotOrderJob::MAX_RACK_CONTAINER_ID);
            $backLog->save();
            $backLog->container->container_id = $backLog->container_id;
            $backLog->container->save();
        }

        $robotPickable = $order->checkRobotPickable();
        $this->assertTrue($robotPickable);
    }

    public function testCustomerOrderCheckRobotPickableNotTrue()
    {
        $order = $this->mockOrder(1, 'rack');
        $order->order_type = OutboundOrder::TYPE_CUSTOMER_LABEL;
        $order->save();

        $backLogs = WarehouseStorageCommodityBacklog::with('commodity')
        ->where([
            'source_id'     => $order->id,
        ])
            ->orderByDesc('created_at')
            ->get();

        /** @var WarehouseStorageCommodityBacklog $backLog */
        foreach ($backLogs as $backLog) {
            $backLog->container_id = \rand(RobotOrderJob::MAX_RACK_CONTAINER_ID + 1, 10000);
            $backLog->save();
            $backLog->container->container_id = $backLog->container_id;
            $backLog->container->save();
        }

        $robotPickable = $order->checkRobotPickable();
        $this->assertNotTrue($robotPickable);
    }
}
