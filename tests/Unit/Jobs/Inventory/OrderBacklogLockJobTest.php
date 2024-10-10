<?php

namespace Tests\Unit\Jobs\Inventory;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryItem;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\CommodityWarehouse;
use App\Jobs\Inventory\OrderBacklogLockJob;
use App\OrderItem;
use App\OutboundOrder;
use App\StorageBox;
use App\User;
use App\Warehouse;
use App\WarehouseCommoditiesArea;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Database\Seeders\TestingSeeder;
use Tests\FeatureTestCase;

class OrderBacklogLockJobTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $user = User::query()->first();
        $this->user = $user;
    }

    /**
     * 小包库存充足时，触发该 job 的测试，应当生成 backlog
     */
    public function testHandleWhileStockSuffiencyOrder()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);

        $container = factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'data_type' => 'commodity',
            'type' => null,
        ]);
        $batch = factory(WarehousesStorageCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'box_id' => factory(StorageBox::class)->create([
                'container_id' => $container->id,
            ])->id,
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

        $orderSufficiency = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'ZIPTO_EXP', // 该渠道是走的 osm
            'warehouse_id' => 1,
            'label_image_url' => '',
            'stock_sufficiency' => true,
        ]);
        $orderSufficiency->changeState(OutboundOrder::STATE_WAITING_FOR_SORT);
        factory(OrderItem::class)->create([
            'orderable_id' => $orderSufficiency['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);

        $job = new OrderBacklogLockJob([$orderSufficiency->id]);
        $job->handle();
        $this->expectOutputString('');

        // 断言生成了backlog
        $this->assertDatabaseHas('warehouses_storage_commodities_backlogs', [
            'source_id' => $orderSufficiency->id,
            'batch_id' => $batch->id,
            'count' => 1,
        ]);
    }

    /**
     * 大宗库存充足时，触发该 job 的测试，应当生成 backlog
     */
    public function testHandleWhileStockSuffiencyBulkOrder()
    {
        $bulk = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $container = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => BulkWarehouseStorage::TYPE_BOX,
            'user_id' => $this->user->id,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $bulk->id,
            'container_id' => $this->faker->randomNumber(),
            'maxcount' => 1000,
        ]);

        $item = factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulk->id,
            'box_id' => factory(BulkStorageBox::class)->create([
                'container_id' => $container,
            ]),
            'mounted_count' => 100,
            'count' => 100,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => $container->container_id,
            'warehouse_id' => 1,
        ]);
        $container->take_batch_id = $item->id;
        $container->take_batch_time = $item->put_on_at;
        $container->save();

        factory(WarehouseCommoditiesArea::class)->create([
            'commodity_id' => $bulk->id,
            'warehouse_id' => $container->warehouse_id,
            'storage_area' => Warehouse::AREA_RACK,
        ]);

        $orderSufficiency = factory(BulkOutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'warehouse_id' => 1,
            'stock_sufficiency' => true,
        ]);
        $orderSufficiency->changeState(BulkOutboundOrder::STATE_WAITING_FOR_SORT);

        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $orderSufficiency->id,
        ]);

        factory(BulkOutboundOrderDeliveryItem::class)->create([
            'delivery_id' => $delivery->id,
            'commodity_id' => $bulk->id,
            'count' => 1
        ]);

        $job = new OrderBacklogLockJob([$orderSufficiency->id], BulkOutboundOrder::class);
        $job->handle();
        $this->expectOutputString('');

        // 断言生成了backlog
        $this->assertDatabaseHas('warehouses_storage_commodities_backlogs', [
            'source_id' => $orderSufficiency->id,
            'batch_id' => $item->id,
            'count' => 1,
        ]);
    }
}
