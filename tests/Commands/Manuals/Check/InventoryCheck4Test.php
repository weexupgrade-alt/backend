<?php

namespace Commands\Manuals\Check;

use App\BulkCommodity;
use App\BulkCommodityDiscard;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryItem;
use App\BulkWarehouseBox;
use App\BulkWarehouseEntry;
use App\BulkWarehouseEntryBox;
use App\BulkWarehouseEntryBoxItem;
use App\BulkWarehouseInventoryLog;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\InventoryLog;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\OrderItem;
use App\OutboundOrder;
use App\ReturnOrder;
use App\User;
use App\Warehouse;
use App\WarehouseEntriesStocktake;
use App\WarehouseEntriesStocktakeItem;
use App\WarehouseEntry;
use App\WarehouseEntryBox;
use App\WarehouseEntryBoxItem;
use App\WarehouseInventoryLog;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\App;
use Tests\FeatureTestCase;

class InventoryCheck4Test extends FeatureTestCase
{
    use DatabaseTransactions;
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $user = User::query()->first();
        $user->balance = 100;
        $user->credit = 100;
        $user->save();
        $this->user = $user;
        $this->mockUserPanel($user->getAttributes());
        $this->user = $user;
    }

    public function testOubountOrderWithoutItem()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'ZIPTO_EXP', // 该渠道是走的 osm
            'warehouse_id' => 1,
            'label_image_url' => ''
        ]);
        $order->changeState('finished');
        $this->artisan('inventory:check-4');
        $this->assertStringContainsString(
            "订单{$order->orderId}不包含商品",
            file_get_contents(storage_path('logs/inventory-check-4.log'))
        );
    }

    public function testOubountOrderWithoutBacklog()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'ZIPTO_EXP', // 该渠道是走的 osm
            'warehouse_id' => 1,
            'label_image_url' => ''
        ]);
        $order->changeState('finished');
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $item = factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);
        $this->artisan('inventory:check-4');
        $this->assertStringContainsString(
            "订单{$order->orderId} 商品{$item->commodity_id} 没有下架方案",
            file_get_contents(storage_path('logs/inventory-check-4.log'))
        );
    }

    /**
     * 曾有过下架方案，但是取消了的情况，也是异常情况
     */
    public function testOubountOrderWithBacklogCanceled()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'ZIPTO_EXP', // 该渠道是走的 osm
            'warehouse_id' => 1,
            'label_image_url' => ''
        ]);
        $order->changeState('finished');
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $item = factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);
        $backlog = factory(WarehousesStorageCommoditiesBacklog::class)->make([
            'id' => $this->faker->unique()->randomNumber(),
            'source_id' => $order->id,
            'source' => WarehousesStorageCommoditiesBacklog::SOURCE_ORDER,
            'commodity_id' => $commodity->id,
            'warehouse_id' => $order->warehouse_id,
            'count' => 1,
            'container_id' => 1,
            'batch_id' => 1,
            'warehouses_storages_id' => 1,
            'is_location_last_storage' => false,
            'put_on_at' => now(),
            'serial_number' => 1,
        ]);
        $backlog->saveQuietly();
        $this->artisan('inventory:check-4');
        $this->assertStringContainsString(
            "订单{$order->orderId} 商品{$item->commodity_id} 没有下架方案",
            file_get_contents(storage_path('logs/inventory-check-4.log'))
        );
    }

    public function testOubountOrderWithoutInventoryLog()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'ZIPTO_EXP', // 该渠道是走的 osm
            'warehouse_id' => 1,
            'label_image_url' => ''
        ]);
        $order->changeState('finished');
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $item = factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);
        $backlog = factory(WarehousesStorageCommoditiesBacklog::class)->make([
            'id' => $this->faker->unique()->randomNumber(),
            'source_id' => $order->id,
            'source' => WarehousesStorageCommoditiesBacklog::SOURCE_ORDER,
            'commodity_id' => $commodity->id,
            'warehouse_id' => $order->warehouse_id,
            'count' => 1,
            'container_id' => 1,
            'batch_id' => 1,
            'warehouses_storages_id' => 1,
            'is_location_last_storage' => false,
            'put_on_at' => now(),
            'serial_number' => 1,
        ]);
        $backlog->saveQuietly();
        $backlog->status = WarehousesStorageCommoditiesBacklog::STATUS_CONFIRM;
        $backlog->saveQuietly();
        $this->artisan('inventory:check-4');
        $this->assertStringContainsString(
            "订单{$order->orderId} 商品{$item->commodity_id} 的下架方案{$backlog->id} 没有对应的出库日志",
            file_get_contents(storage_path('logs/inventory-check-4.log'))
        );
    }

    public function testOubountOrderSuccess()
    {
        $order = factory(OutboundOrder::class)->make([
            'id' => $this->faker->unique()->randomNumber(),
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'ZIPTO_EXP', // 该渠道是走的 osm
            'warehouse_id' => 1,
            'label_image_url' => ''
        ]);
        $order->saveQuietly();
        $order->changeState('finished');
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);
        $backlog = factory(WarehousesStorageCommoditiesBacklog::class)->make([
            'id' => $this->faker->unique()->randomNumber(),
            'source_id' => $order->id,
            'source' => WarehousesStorageCommoditiesBacklog::SOURCE_ORDER,
            'commodity_id' => $commodity->id,
            'warehouse_id' => $order->warehouse_id,
            'count' => 1,
            'container_id' => 1,
            'batch_id' => 1,
            'warehouses_storages_id' => 1,
            'is_location_last_storage' => false,
            'put_on_at' => now(),
            'serial_number' => 1,
        ]);
        $backlog->saveQuietly();
        $backlog->status = WarehousesStorageCommoditiesBacklog::STATUS_CONFIRM;
        $backlog->saveQuietly();
        factory(WarehouseInventoryLog::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $order->warehouse_id,
            'change_method' => InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER,
            'deduce_quantity' => 1,
            'remark' => '出库单单号：' . $order->orderId
        ]);
        $this->artisan('inventory:check-4');
        // 数据都符合预期，应当没有记录
        $this->assertStringNotContainsString(
            "$order->orderId",
            file_get_contents(storage_path('logs/inventory-check-4.log'))
        );
    }

    public function testBulkOubountOrderWithoutItem()
    {
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create();
        $bulkOutboundOrder->changeState('finished');
        $this->artisan('inventory:check-4');
        $this->assertStringContainsString(
            "订单{$bulkOutboundOrder->orderId}不包含商品",
            file_get_contents(storage_path('logs/inventory-check-4.log'))
        );
    }

    public function testBulkOubountOrderWithoutInventoryLog()
    {
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create();
        $bulkOutboundOrder->changeState('finished');
        $commodity = factory(BulkCommodity::class)->create();
        factory(BulkOutboundOrderDeliveryItem::class)->create([
            'delivery_id' => factory(BulkOutboundOrderDelivery::class)->create([
                'order_id' => $bulkOutboundOrder->id,
            ])->id,
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);
        $backlog = factory(WarehousesStorageCommoditiesBacklog::class)->make([
            'id' => $this->faker->unique()->randomNumber(),
            'source_id' => $bulkOutboundOrder->id,
            'source' => WarehousesStorageCommoditiesBacklog::SOURCE_BULK_NON_TRANSPORT_ORDER,
            'commodity_id' => $commodity->id,
            'warehouse_id' => $bulkOutboundOrder->warehouse_id,
            'count' => 1,
            'container_id' => 1,
            'batch_id' => 1,
            'warehouses_storages_id' => 1,
            'is_location_last_storage' => false,
            'put_on_at' => now(),
            'serial_number' => 1,
        ]);
        $backlog->saveQuietly();
        $backlog->status = WarehousesStorageCommoditiesBacklog::STATUS_CONFIRM;
        $backlog->saveQuietly();

        $this->artisan('inventory:check-4');
        $this->assertStringContainsString(
            "订单{$bulkOutboundOrder->orderId} 商品{$commodity->id} 的下架方案{$backlog->id} 没有对应的出库日志",
            file_get_contents(storage_path('logs/inventory-check-4.log'))
        );
    }

    public function testBulkOubountOrderSuccess()
    {
        $bulkOutboundOrder = factory(BulkOutboundOrder::class)->create();
        $bulkOutboundOrder->changeState('finished');
        $commodity = factory(BulkCommodity::class)->create();
        factory(BulkOutboundOrderDeliveryItem::class)->create([
            'delivery_id' => factory(BulkOutboundOrderDelivery::class)->create([
                'order_id' => $bulkOutboundOrder->id,
            ])->id,
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);

        $backlog = factory(WarehousesStorageCommoditiesBacklog::class)->make([
            'id' => $this->faker->unique()->randomNumber(),
            'source_id' => $bulkOutboundOrder->id,
            'source' => WarehousesStorageCommoditiesBacklog::SOURCE_BULK_NON_TRANSPORT_ORDER,
            'commodity_id' => $commodity->id,
            'warehouse_id' => $bulkOutboundOrder->warehouse_id,
            'count' => 1,
            'container_id' => 1,
            'batch_id' => 1,
            'warehouses_storages_id' => 1,
            'is_location_last_storage' => false,
            'put_on_at' => now(),
            'serial_number' => 1,
        ]);
        $backlog->saveQuietly();
        $backlog->status = WarehousesStorageCommoditiesBacklog::STATUS_CONFIRM;
        $backlog->saveQuietly();

        factory(BulkWarehouseInventoryLog::class)->create([
            'event' => InventoryLog::EVENT_BULK_STORAGE_CHANGE,
            'warehouse_id' => $bulkOutboundOrder->warehouse_id,
            'change_method' => InventoryLog::CHANGE_METHOD_BULK_OUTBOUND_ORDER,
            'deduce_quantity' => 1,
            'commodity_id' => $commodity->id,
            'order_id' => $bulkOutboundOrder->id,
            'remark' => "出库单单号：{$bulkOutboundOrder->orderId}",
        ]);

        $this->artisan('inventory:check-4');
        $this->assertStringNotContainsString(
            "{$bulkOutboundOrder->orderId}",
            file_get_contents(storage_path('logs/inventory-check-4.log'))
        );
    }
}
