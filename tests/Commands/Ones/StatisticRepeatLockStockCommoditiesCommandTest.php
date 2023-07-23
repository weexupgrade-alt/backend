<?php

namespace Tests\Commands\Ones;

use App\BulkCommodityWarehouse;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryItem;
use App\CommodityWarehouse;
use App\Jobs\Inventory\AvaiInventoryIncreaseJob;
use App\OrderItem;
use App\OutboundOrder;
use Database\Seeders\TestingSeeder;
use Illuminate\Support\Facades\Bus;
use ReflectionClass;
use Tests\FeatureTestCase;

class StatisticRepeatLockStockCommoditiesCommandTest extends FeatureTestCase
{
    private $order = null;
    private $lackStockOrder = null;
    private $bulkOrder = null;
    private $lackStockBulkOrder = null;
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

        // 构造有货订单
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

        // 构造缺货订单
        $this->lackStockOrder = factory(OutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => $this->commodityWarehouse->warehouse_id,
            'stock_sufficiency' => false,
        ]);
        $this->lackStockOrder->changeState(OutboundOrder::STATE_WAITING_FOR_SORT);

        \factory(OrderItem::class)->create([
            'orderable_id' => $this->lackStockOrder->id,
            'commodity_id' => $this->commodityWarehouse->commodity_id,
            'count' => 1,
        ]);

        // 构造大宗数据
        $this->bulkCommodityWarehouse = \factory(BulkCommodityWarehouse::class)->create([
            'sorting_count' => 3,
            'warehouse_id' => $this->commodityWarehouse->warehouse_id,
        ]);

        // 构造有货大宗订单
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

        // 构造缺货大宗订单
        $this->lackStockBulkOrder = factory(BulkOutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => $this->bulkCommodityWarehouse->warehouse_id,
            'stock_sufficiency' => false,
        ]);
        $this->bulkOrder->changeState(BulkOutboundOrder::STATE_WAITING_FOR_SORT);

        $lackStockDelivery = \factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $this->lackStockBulkOrder->id
        ]);

        \factory(BulkOutboundOrderDeliveryItem::class)->create([
            'delivery_id' => $lackStockDelivery->id,
            'commodity_id' => $this->bulkCommodityWarehouse->commodity_id,
            'count' => 1,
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
        // 模拟任务
        $busFake = Bus::fake();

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

        // 获取已分发任务列表
        $dispatchedJobs = $busFake->dispatched(AvaiInventoryIncreaseJob::class);

        // 断言任务数量
        $this->assertCount(2, $dispatchedJobs);

        // 断言任务类型
        foreach ($busFake->dispatched(AvaiInventoryIncreaseJob::class) as $key => $job) {
            $reflectionJob = new ReflectionClass($job);
            $protectedPropertyWarehouseId = $reflectionJob->getProperty('warehouseId');
            $protectedPropertyWarehouseId->setAccessible(true);
            $protectedPropertyCommodityId = $reflectionJob->getProperty('commodityId');
            $protectedPropertyCommodityId->setAccessible(true);
            $protectedPropertyType = $reflectionJob->getProperty('type');
            $protectedPropertyType->setAccessible(true);

            $jobWarehouseId = $protectedPropertyWarehouseId->getValue($job);
            $jobCommodityId = $protectedPropertyCommodityId->getValue($job);
            $jobType = $protectedPropertyType->getValue($job);

            if (0 == $key) {
                $this->assertEquals($this->bulkCommodityWarehouse->warehouse_id, $jobWarehouseId);
                $this->assertEquals($this->bulkCommodityWarehouse->commodity_id, $jobCommodityId);
                $this->assertEquals(\get_class($this->lackStockBulkOrder), $jobType);
            } else {
                $this->assertEquals($this->commodityWarehouse->warehouse_id, $jobWarehouseId);
                $this->assertEquals($this->commodityWarehouse->commodity_id, $jobCommodityId);
                $this->assertEquals(\get_class($this->lackStockOrder), $jobType);
            }
        }
    }
}
