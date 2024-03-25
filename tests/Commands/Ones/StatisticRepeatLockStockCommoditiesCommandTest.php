<?php

namespace Tests\Commands\Ones;

use App\BulkCommodity;
use App\BulkCommodityWarehouse;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryItem;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkStorageHistory;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\CommodityWarehouse;
use App\Console\Commands\Ones\StatisticRepeatLockStockCommoditiesCommand;
use App\Jobs\Inventory\AvaiInventoryIncreaseJob;
use App\Jobs\Inventory\OrderBacklogLockJob;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\OrderItem;
use App\OutboundOrder;
use App\Services\BusinessEvents\BusinessEventsInventory;
use App\User;
use App\Warehouse;
use App\WarehouseCommoditiesArea;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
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
        $user = User::query()->first();
        $this->user = $user;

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

    public function testCheckNotLockWhileSuffiency()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $storage = factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'release_at' => null,
        ]);
        factory(WarehousesStorageCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $storage->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        factory(CommodityWarehouse::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'sorting_count' => 0
        ]);

        // 这单库存充足，但标记为不足，应当要检测出来
        $orderSufficiency = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'stock_sufficiency' => false,
            'warehouse_id' => 1,
            'label_image_url' => '',
        ]);
        $orderSufficiency->changeState(OutboundOrder::STATE_WAITING_FOR_SORT);
        factory(OrderItem::class)->create([
            'orderable_id' => $orderSufficiency['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);
        // 这单库存确实库存不足
        $orderNotSufficiency = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'stock_sufficiency' => false,
            'warehouse_id' => 1,
            'label_image_url' => '',
        ]);
        $orderNotSufficiency->changeState(OutboundOrder::STATE_WAITING_FOR_SORT);
        factory(OrderItem::class)->create([
            'orderable_id' => $orderNotSufficiency['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 101,
        ]);

        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $bulkWarehouseStorage = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => BulkWarehouseStorage::TYPE_BOX,
            'user_id' => $this->user->id
        ]);
        $bulkStorageBox = factory(BulkStorageBox::class)->create([
            'container_id' => $bulkWarehouseStorage->id,
        ]);
        factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $bulkStorageBox->id,
            'mounted_count' => 100,
        ]);
        // 大宗库存充足的，但是标记为不足, 应当要检测出来
        $bulkOrderSufficiency = factory(BulkOutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'stock_sufficiency' => false,
        ]);
        $bulkOrderSufficiency->changeState(BulkOutboundOrder::STATE_WAITING_FOR_SORT);
        $delivery = \factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $bulkOrderSufficiency->id
        ]);
        \factory(BulkOutboundOrderDeliveryItem::class)->create([
            'delivery_id' => $delivery->id,
            'commodity_id' => $bulkCommodity->id,
            'count' => 1,
        ]);

        // 大宗库存确实不足的，应当不检测出来
        $bulkOrderNotSufficiency = factory(BulkOutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'stock_sufficiency' => false,
        ]);
        $bulkOrderNotSufficiency->changeState(BulkOutboundOrder::STATE_WAITING_FOR_SORT);
        $delivery = \factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $bulkOrderNotSufficiency->id
        ]);
        \factory(BulkOutboundOrderDeliveryItem::class)->create([
            'delivery_id' => $delivery->id,
            'commodity_id' => $bulkCommodity->id,
            'count' => 200,
        ]);

        // 第一次检测到，不处理
        $this->artisan('ones:statistic-repeat-lock-stock-commodities')->assertSuccessful();
        $this->assertEquals(false, $orderSufficiency->refresh()->stock_sufficiency);
        $this->assertEquals(false, $bulkOrderSufficiency->refresh()->stock_sufficiency);

        // 第二次检测到，会进行修复
        $this->artisan('ones:statistic-repeat-lock-stock-commodities')->assertSuccessful();
        $this->assertEquals(true, $orderSufficiency->refresh()->stock_sufficiency);
        $this->assertEquals(true, $bulkOrderSufficiency->refresh()->stock_sufficiency);
    }

    /**
     * 订单标记库存充足，但item标记为不足，应当能检测出来
     **/
    public function testCheckOrderBackLogWhenOrderSuffiencyButItemNotSuffiency()
    {
        \Queue::fake();
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);

        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'stock_sufficiency' => true,
            'warehouse_id' => 1,
            'label_image_url' => '',
        ]);
        $order->changeState(OutboundOrder::STATE_WAITING_FOR_SORT);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
            'lock_status' => OrderItem::SKU_INSUFFINCIENCY,
        ]);

        $command = new StatisticRepeatLockStockCommoditiesCommand();
        $command->checkOrderBackLog();

        $logPath = storage_path('logs/statistic-repeat-lock-stock-commodities.log');
        $this->assertFileExists($logPath);
        $this->assertStringContainsString($order->id, file_get_contents($logPath));
        \Queue::assertPushedOn(BusinessEventsInventory::getQueue($commodity->user_id), OrderBacklogLockJob::class);
    }

    /**
     * item 标记超过最大容量，但发货数量小于流通区最大容量，应当能检测出来
     */
    public function testCheckOrderBackLogWhenContainerInsuffiency()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'stock_sufficiency' => true,
            'warehouse_id' => 1,
            'label_image_url' => '',
        ]);
        $order->changeState(OutboundOrder::STATE_WAITING_FOR_SORT);
        $item = factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
            'lock_status' => OrderItem::SKU_CONTAINER_INSUFFINCIENCY,
        ]);
        factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $order->warehouse->id,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            // 最大容量为1k
        ]);
        $command = new StatisticRepeatLockStockCommoditiesCommand();
        $command->checkOrderBackLog();

        $logPath = storage_path('logs/statistic-repeat-lock-stock-commodities.log');
        $this->assertFileExists($logPath);
        $this->assertStringContainsString($order->id, file_get_contents($logPath));
    }

    /**
     * 等待补货，但实际库存不足，应当能检测出来
     */
    public function testCheckOrderBackLogWhenWaitSupply()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'stock_sufficiency' => true,
            'warehouse_id' => 1,
            'label_image_url' => '',
        ]);
        $order->changeState(OutboundOrder::STATE_WAITING_FOR_SORT);
        $item = factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
            'lock_status' => OrderItem::SKU_WAIT_SUPPLY,
        ]);
        factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $order->warehouse->id,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            // 最大容量为1k
        ]);
        $command = new StatisticRepeatLockStockCommoditiesCommand();
        $command->checkOrderBackLog();

        $logPath = storage_path('logs/statistic-repeat-lock-stock-commodities.log');
        $this->assertFileExists($logPath);
        $this->assertStringContainsString($order->id, file_get_contents($logPath));
    }

    /**
     * 锁定数量与订单数量不一致，应当能检测出来
     */
    public function testCheckOrderBackLogWhenLockCountNotEqaulOrderCount()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'stock_sufficiency' => true,
            'warehouse_id' => 1,
            'label_image_url' => '',
        ]);
        $order->changeState(OutboundOrder::STATE_WAITING_FOR_SORT);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
            'lock_status' => OrderItem::SKU_SUFFINCIENCY,
        ]);

        $container = factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $order->warehouse->id,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);

        factory(WarehousesStorageCommoditiesBacklog::class)->create([
            'source_id' => $order->id,
            'source' => WarehousesStorageCommoditiesBacklog::SOURCE_ORDER,
            'commodity_id' => $commodity->id,
            'warehouse_id' => $order->warehouse->id,
            'count' => 888,
            'container_id' => 1,
            'batch_id' => 1,
            'warehouses_storages_id' => $container->id,
            'is_location_last_storage' => false,
            'put_on_at' => now(),
            'serial_number' => 1,
        ]);
        $command = new StatisticRepeatLockStockCommoditiesCommand();
        $command->checkOrderBackLog();

        $logPath = storage_path('logs/statistic-repeat-lock-stock-commodities.log');
        $this->assertFileExists($logPath);
        $this->assertStringContainsString($order->id, file_get_contents($logPath));
    }
}
