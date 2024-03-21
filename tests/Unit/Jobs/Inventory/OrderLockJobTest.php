<?php

namespace Tests\Unit\Jobs\Inventory;

use App\BulkOutboundOrder;
use App\Commodity;
use App\CommodityWarehouse;
use App\Jobs\Inventory\AvaiInventoryIncreaseJob;
use App\Jobs\Inventory\OrderBacklogLockJob;
use App\Jobs\Inventory\OrderLockJob;
use App\Jobs\Kafka\OutboundOrderLabelImageToPdf;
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
use Tests\FeatureTestCase;

class OrderLockJobTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $user = User::query()->first();
        $this->user = $user;
    }

    public function testHandleWhileStockSuffiency()
    {
        list($commodity, $batch, $orderUnsufficiency) = $this->prepareData();

        $job = new OrderLockJob([$orderUnsufficiency->id], $commodity, OutboundOrder::class);
        $job->handle();
        $this->expectOutputString('');

        $this->assertEquals(true, $orderUnsufficiency->refresh()->stock_sufficiency);

        // 断言生成了 backlog
        $this->assertDatabaseHas('warehouses_storage_commodities_backlogs', [
            'source_id' => $orderUnsufficiency->id,
            'batch_id' => $batch->id,
            'count' => 1,
        ]);
    }

    /**
     * 测试异常情况下
     */
    public function testHandleWhileException()
    {
        list($commodity, $batch, $orderUnsufficiency) = $this->prepareData();
        Commodity::banByCommodityId($commodity->id);

        $job = new OrderLockJob([$orderUnsufficiency->id], $commodity, OutboundOrder::class);
        $job->handle();
        $this->expectOutputString('');

        $log = storage_path('logs/item_lock.log');
        $this->assertFileExists($log);
        $logContent = file_get_contents($log);
        $this->assertStringContainsString("正在被操作库存，请稍后重试", $logContent);

        $this->assertEquals(true, $orderUnsufficiency->refresh()->stock_sufficiency);
        $this->assertEquals(OutboundOrder::STATE_WAITING_FOR_SORT, $orderUnsufficiency->state);
    }


    /**
     * 测试某个订单已经被锁定的情况
     */
    public function testHandleWhileAlreadyLocked()
    {
        list($commodity, $batch, $orderUnsufficiency) = $this->prepareData();
        $job = new OrderLockJob([$orderUnsufficiency->id], $commodity, OutboundOrder::class);
        // 此时假设该订单 已经被锁定了
        $orderUnsufficiency->stock_sufficiency = true;
        $orderUnsufficiency->save();
        $job->handle();
        // 断言没有异常
        $this->expectOutputString('');
    }

    /**
     * @return array
     */
    public function prepareData(): array
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);

        $container = factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $batch = factory(WarehousesStorageCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $container->take_batch_id = $batch->id;
        $container->take_batch_time = $batch->put_on_at;
        $container->save();
        factory(CommodityWarehouse::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'sorting_count' => 0
        ]);
        factory(WarehouseCommoditiesArea::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $container->warehouse_id,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        // 这个订单为缺货，应当分发到 OrderLockJob
        $orderUnsufficiency = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'ZIPTO_EXP', // 该渠道是走的 osm
            'warehouse_id' => 1,
            'label_image_url' => '',
            'stock_sufficiency' => false,
        ]);
        $orderUnsufficiency->changeState(OutboundOrder::STATE_WAITING_FOR_SORT);
        factory(OrderItem::class)->create([
            'orderable_id' => $orderUnsufficiency['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);
        return array($commodity, $batch, $orderUnsufficiency);
    }
}
