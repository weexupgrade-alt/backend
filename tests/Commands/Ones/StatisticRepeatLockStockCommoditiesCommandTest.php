<?php

namespace Tests\Commands\Ones;

use App\BulkCommodityWarehouse;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryItem;
use App\CommodityWarehouse;
use App\OrderItem;
use App\OutboundOrder;
use App\SortableOrder;
use Database\Seeders\TestingSeeder;
use Tests\FeatureTestCase;

class StatisticRepeatLockStockCommoditiesCommandTest extends FeatureTestCase
{
    private $order = null;
    private $bulkOrder = null;
    private $commodityWarehouse = null;
    private $bulkCommodityWarehouse = null;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);

        $this->mockUserPanel([
            'credit' => 1000,
            'balance' => 1000,
        ]);

        // 构造小包数据
        $this->commodityWarehouse = \factory(CommodityWarehouse::class)->create([
            'sorting_count' => 3
        ]);

        $this->order = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => $this->commodityWarehouse->warehouse_id,
            'stock_sufficiency' => true,
        ]);
        $this->order->changeState(OutboundOrder::STATE_SORTED);

        \factory(OrderItem::class)->create([
            'orderable_id' => $this->order->id,
            'commodity_id' => $this->commodityWarehouse->commodity_id,
            'count' => 2,
        ]);

        // 构造大宗数据
        $this->bulkCommodityWarehouse = \factory(BulkCommodityWarehouse::class)->create([
            'sorting_count' => 3,
            'warehouse_id' => $this->commodityWarehouse->warehouse_id,
        ]);

        $this->bulkOrder = factory(BulkOutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => $this->bulkCommodityWarehouse->warehouse_id,
            'stock_sufficiency' => true,
        ]);
        $this->bulkOrder->changeState(BulkOutboundOrder::STATE_SORTED);

        $delivery = \factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $this->bulkOrder->id
        ]);

        \factory(BulkOutboundOrderDeliveryItem::class)->create([
            'delivery_id' => $delivery->id,
            'commodity_id' => $this->bulkCommodityWarehouse->commodity_id,
            'count' => 2,
        ]);
    }

    /**
     * 统计大宗、小包商品重复锁库存产生的商品脏数据 - 成功
     * @test
     * @group feature/commands
     */
    public function testStatisticSuccess()
    {
        $this->artisan('ones:statistic-repeat-lock-stock-commodities')->assertSuccessful();
    }

    /**
     * 统计大宗、小包商品重复锁库存产生的商品脏数据并修复 - 成功
     * @test
     * @group feature/commands
     */
    public function testStatisticAndFixSuccess()
    {
        $this->artisan('ones:statistic-repeat-lock-stock-commodities --fix=1')->assertSuccessful();
        $this->assertEquals(
            2,
            CommodityWarehouse::query()
                ->where('id', $this->commodityWarehouse->id)
                ->value('sorting_count')
        );

        $this->assertEquals(
            2,
            BulkCommodityWarehouse::query()
                ->where('id', $this->bulkCommodityWarehouse->id)
                ->value('sorting_count')
        );
    }
}
