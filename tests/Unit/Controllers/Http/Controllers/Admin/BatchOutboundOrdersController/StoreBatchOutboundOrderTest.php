<?php

namespace Tests\Unit\Controllers\Http\Controllers\Admin\BatchOutboundOrdersController;

use App\Commodity;
use App\Jobs\Robot\OrderJob\BatchOutboundOrderCreateRobotOrderJob;
use App\Models\HybridPickingOrderJob;
use App\Models\HybridPickingOrderJobEventLog;
use App\Models\HybridPickingOrderJobTask;
use App\Models\RobotOrderJob;
use App\Models\WarehouseStorageCommodityBacklog;
use App\OrderItem;
use App\OutboundOrder;
use App\OutboundOrderPickingBatch;
use App\User;
use App\Warehouse;
use App\WarehouseStorage;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use InvalidArgumentException as GlobalInvalidArgumentException;
use PHPUnit\Framework\ExpectationFailedException;
use SebastianBergmann\RecursionContext\InvalidArgumentException;

// @codingStandardsIgnoreStart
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
     * 必须每个 商品都库存充足， 才能创建拣货批次
     */
    public function testStoreWhileNotSuffiency()
    {
        $user = \factory(User::class)->create();
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $user->id,
            'warehouse_id' => 1,
            'order_type' => $this->faker->randomElement([
                OutboundOrder::TYPE_OUTBOUND_ORDER,
                OutboundOrder::TYPE_CUSTOMER_LABEL,
                OutboundOrder::TYPE_BILL_TO_THIRD,
            ]),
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
        // 只要不是 充足的状态，就不能创建拣货批次
        $orderItem->lock_status = $this->faker->randomElement([
            OrderItem::SKU_CONTAINER_INSUFFINCIENCY,
            OrderItem::SKU_WAIT_SUPPLY,
            OrderItem::SKU_INSUFFINCIENCY
        ]);
        $orderItem->save();

        $response = $this->adminSignIn()->postJson(
            route('admin.batch-outbound-orders.store'),
            [
                'ids' => [$order->id],
                'sortWith' => OutboundOrderPickingBatch::SORT_WITH_MANUAL,
                'orderType' => $order->order_type,
            ]
        );
        $response->assertStatus(422);
        $message = $response->json('message');
        $this->assertEquals("订单：{$order->orderId}，SKU：{$commodity->SKU} 库存不足,无法创建批次", $message);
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
            return \mb_strpos($k, RobotOrderJob::MAX_STACK_CONTAINER_ID . ' 不能创建批次');// @codingStandardsIgnoreLine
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
            \rand(RobotOrderJob::MAX_RACK_CONTAINER_ID + 1, 20000)
        );

        $response->assertStatus(422);
        $result = \array_filter(\json_decode($response->getContent(), true), function ($k) {
            return \mb_strpos($k, RobotOrderJob::MAX_RACK_CONTAINER_ID . ' 不能创建批次');// @codingStandardsIgnoreLine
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
            $backLog->container_id = \rand(RobotOrderJob::MAX_RACK_CONTAINER_ID + 1, 20000);
            $backLog->save();
            $backLog->container->container_id = $backLog->container_id;
            $backLog->container->save();
        }

        $robotPickable = $order->checkRobotPickable();
        $this->assertNotTrue($robotPickable);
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

    public function testAutoCreateRobotPickBatch2()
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
                $container = factory(WarehouseStorage::class)->create([
                    'warehouse_id' => 1,
                    'layer' => $i == 1 ? 2 : 1,
                    'storage_area' => Warehouse::AREA_RACK,
                    'container_id' => \rand(1, RobotOrderJob::MAX_RACK_CONTAINER_ID)
                ]);

                $backLog->container_id = $container->container_id;
                $backLog->warehouses_storages_id = $container->id;
                $backLog->save();
            }
            $result = $order->checkRobotPickable();
            if ($result) {
                $orders[] = $order;
            }
        }

        Artisan::call('robot:robot-auto-create-pick-batch');

        foreach ($orders as $outBoundOrder) {
            $outBoundOrder->refresh();
            $this->assertNotNull($outBoundOrder->batch_id);
            $batch = OutboundOrderPickingBatch::query()->find($outBoundOrder->batch_id);
        }
        $batch = OutboundOrderPickingBatch::query()->find($orders[0]->batch_id);
        $this->assertTrue($batch->layer == [1, 2]);

        Queue::assertPushed(BatchOutboundOrderCreateRobotOrderJob::class);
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
            $backLog->container_id = \rand(RobotOrderJob::MAX_RACK_CONTAINER_ID + 1, 20000);
            $backLog->save();
            $backLog->container->container_id = $backLog->container_id;
            $backLog->container->save();
        }

        $robotPickable = $order->checkRobotPickable();
        $this->assertNotTrue($robotPickable);
    }

    /**
     * storeSortWithHybridSortAreaRack - 混合拣货模式 - 纯流通区拣货 - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testStoreSortWithHybridSortAreaRackSuccess()
    {
        $response = $this->storeBatchOutboundOrderSpecifySortArea(OutboundOrderPickingBatch::SORT_AREA_RACK, OutboundOrderPickingBatch::SORT_WITH_HYBRID);
        $response->assertOk();

        $query = OutboundOrderPickingBatch::query()
        ->where('sort_area', OutboundOrderPickingBatch::SORT_AREA_RACK)
        ->where('sort_with', OutboundOrderPickingBatch::SORT_WITH_HYBRID)
        ->where('hybrid_job_created', true);

        $this->assertEquals(
            1,
            $query->count()
        );

        $batchOutboundOrder = $query->first();

        foreach ($batchOutboundOrder->hybridPickingOrderJobs as $orderJob) {
            $this->assertGreaterThan(
                0,
                HybridPickingOrderJobTask::query()->where('job_id', $orderJob->id)->count()
            );


            $this->assertEquals(
                1,
                HybridPickingOrderJobEventLog::query()->where('jobable_id', $orderJob->id)
                    ->where('event_name', 'NEW')
                    ->where('jobable_type', HybridPickingOrderJob::class)
                    ->count()
            );
        }

        $this->assertEquals(
            10,
            HybridPickingOrderJob::query()
                ->where('batch_id', $batchOutboundOrder->id)
                ->where('state', RobotOrderJob::STATE_CREATED)
                ->count()
        );
        $this->assertNull(Cache::get('batch_create_hybrid_job_' . $batchOutboundOrder->id));
    }
}
// @codingStandardsIgnoreEnd
