<?php

namespace Tests\Unit\Controllers\Http\Controllers\Admin\BatchOutboundOrdersController;

use App\BatchOutboundOrder;
use App\Commodity;
use App\OrderItem;
use App\OutboundOrder;
use App\User;
use App\Warehouse;
use Illuminate\Contracts\Container\BindingResolutionException;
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
            for ($i = 0; $i < 3; $i++) {
                $this->factoryWarehouseStorage($commodity, $order, $storageArea);
            }
        } else {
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
     * @return void
     * @throws BindingResolutionException
     * @throws InvalidArgumentException
     * @throws ExpectationFailedException
     * @throws GlobalInvalidArgumentException
     */
    public function storeBatchOutboundOrderSpecifySortArea($sortArea = 'rack', $sortWith = BatchOutboundOrder::SORT_WITH_MANUAL)
    {
        $orderIds = [];
        for ($i = 0; $i < 10; $i++) {
            $order = $this->mockOrder(1, $sortArea);
            $orderIds[] = $order->id;
        }

        $response = $this->adminSignIn()->postJson(
            route('admin.batch-outbound-orders.store'),
            [
                'ids' => $orderIds,
                'sortWith' => $sortWith,
            ]
        );

        if (BatchOutboundOrder::SORT_WITH_ROBOT == $sortWith) {
            $response->assertStatus(422);
            $response->assertExactJson([
                'message' => '不是纯流通区拣货不支持创建机器人拣货批次',
                'code' => 0,
            ]);
        } else {
            $response->assertOk();

            $this->assertEquals(
                1,
                BatchOutboundOrder::query()
                    ->where('sort_area', $sortArea)
                    ->count()
            );
        }
    }

    /**
     * storeBatchOutboundOrder - 纯流通区拣货 - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testStoreSortAreaRackSuccess()
    {
        $this->storeBatchOutboundOrderSpecifySortArea();
    }

    /**
     * storeBatchOutboundOrder - 纯密集区拣货 - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testStoreSortAreaStackSuccess()
    {
        $this->storeBatchOutboundOrderSpecifySortArea(BatchOutboundOrder::SORT_AREA_STACK);
    }

    /**
     * storeBatchOutboundOrder - 混合区拣货 - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testStoreSortAreaMixSuccess()
    {
        $this->storeBatchOutboundOrderSpecifySortArea(BatchOutboundOrder::SORT_AREA_MIX);
    }

    /**
     * storeBatchOutboundOrder - 非纯流通区拣货 - 拣货方式为机器人 - 失败
     * @test
     * @group Unit/Controllers
     */
    public function testStoreSortAreaNotRackSortWithRobotFail()
    {
        $this->storeBatchOutboundOrderSpecifySortArea(BatchOutboundOrder::SORT_AREA_MIX, BatchOutboundOrder::SORT_WITH_ROBOT);
    }
}
