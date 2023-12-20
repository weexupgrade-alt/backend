<?php

namespace Tests\Commands\Ones\Robot;

use App\Commodity;
use App\OrderItem;
use App\Warehouse;
use App\OutboundOrder;
use Tests\FeatureTestCase;
use App\WarehouseCommoditiesArea;
use Database\Seeders\TestingSeeder;

class ClassifyWaitingForSortOutboundOrdersTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }
    /**
     * 将出库单分类为混合区域
     * @group Robots/Command
     */
    public function testClassifySortAreaMixSuccess()
    {
        $userId = 80000;
        $commodityRack = factory(Commodity::class)->create([
            'user_id' => $userId,
        ]);
        factory(WarehouseCommoditiesArea::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => $commodityRack->id,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $commodityStack = factory(Commodity::class)->create([
            'user_id' => $userId,
        ]);
        factory(WarehouseCommoditiesArea::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => $commodityStack->id,
            'storage_area' => Warehouse::AREA_STACK,
        ]);

        $order = factory(OutboundOrder::class)->create([
            'user_id' => $userId,
            'warehouse_id' => 1,
        ]);
        $order->state = OutboundOrder::STATE_WAITING_FOR_SORT;
        $order->save();

        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodityRack['id'],
            'count' => 2,
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodityStack['id'],
            'count' => 2,
        ]);

        $this->artisan('ones:classify-waiting-for-sort-outbound-orders');
        $this->assertEquals(OutboundOrder::SORT_AREA_MIX, $order->refresh()->sort_area);
    }
    /**
     * 将出库单分类为流通区
     * @group Robots/Command
     */
    public function testClassifySortAreaRackSuccess()
    {
        $userId = 80000;
        $commodityRack = factory(Commodity::class)->create([
            'user_id' => $userId,
        ]);
        factory(WarehouseCommoditiesArea::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => $commodityRack->id,
            'storage_area' => Warehouse::AREA_RACK,
        ]);

        $order = factory(OutboundOrder::class)->create([
            'user_id' => $userId,
            'warehouse_id' => 1,
        ]);
        $order->state = OutboundOrder::STATE_WAITING_FOR_SORT;
        $order->save();

        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodityRack['id'],
            'count' => 2,
        ]);

        $this->artisan('ones:classify-waiting-for-sort-outbound-orders');
        $this->assertEquals(OutboundOrder::SORT_AREA_RACK, $order->refresh()->sort_area);
    }
    /**
     * 将出库单分类为密集区
     * @group Robots/Command
     */
    public function testClassifySortAreaStackSuccess()
    {
        $userId = 80000;
        $commodityStack = factory(Commodity::class)->create([
            'user_id' => $userId,
        ]);
        factory(WarehouseCommoditiesArea::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => $commodityStack->id,
            'storage_area' => Warehouse::AREA_STACK,
        ]);

        $order = factory(OutboundOrder::class)->create([
            'user_id' => $userId,
            'warehouse_id' => 1,
        ]);
        $order->state = OutboundOrder::STATE_WAITING_FOR_SORT;
        $order->save();

        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodityStack['id'],
            'count' => 2,
        ]);

        $this->artisan('ones:classify-waiting-for-sort-outbound-orders');
        $this->assertEquals(OutboundOrder::SORT_AREA_STACK, $order->refresh()->sort_area);
    }
    /**
     * 跳过已设置 sort_area 的出库单
     * @group Robots/Command
     */
    public function testClassifySkipSettledSortAreaOrderSuccess()
    {
        $userId = 80000;
        $commodityStack = factory(Commodity::class)->create([
            'user_id' => $userId,
        ]);
        factory(WarehouseCommoditiesArea::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => $commodityStack->id,
            'storage_area' => Warehouse::AREA_STACK,
        ]);
        $order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);
        $order->sort_area = OutboundOrder::SORT_AREA_RACK;
        $order->state = OutboundOrder::STATE_WAITING_FOR_SORT;
        $order->save();

        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodityStack['id'],
        ]);

        $this->artisan('ones:classify-waiting-for-sort-outbound-orders');
        // 若没有跳过新设置的区域应为 OutboundOrder::SORT_AREA_STACK
        $this->assertEquals(OutboundOrder::SORT_AREA_RACK, $order->refresh()->sort_area);
    }
}
