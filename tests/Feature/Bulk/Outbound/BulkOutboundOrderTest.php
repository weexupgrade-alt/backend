<?php

namespace Tests\Feature\Bulk\Outbound;

use App\BulkCommodity;
use App\BulkCommodityWarehouse;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryBox;
use App\BulkOutboundOrderDeliveryItem;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehouseInventoryLog;
use App\BulkWarehouseStorage;
use App\InventoryLog;
use App\Jobs\Inventory\CheckingOrderInventoryJob;
use App\Jobs\Kafka\AdminBulkOutboundOrderMarkBarcodes;
use App\Jobs\Kafka\AdminBulkOutboundOrderMarkBarcodesTimeout;
use App\Jobs\Kafka\OutboundOrderLabelWatermark;
use App\Jobs\Kafka\OutboundOrderLabelWatermarkTimeout;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\Models\WarehouseStorageTask;
use App\OrderItem;
use App\StorageBox;
use App\User;
use App\Warehouse;
use App\WarehouseCommoditiesArea;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;
use Tests\Traits\MockData;
use Tests\Traits\SignIn;

/**
 * @whj-notice 因 大宗储位3.0 现在正在大家独立开发的阶段，各个模块还没有很好衔接
 * 具体到下架方案，其实有一些 "假设" 在里面
 * 这里基于这些 "假设" 做 必要/简单 的测试
 */
class BulkOutboundOrderTest extends FeatureTestCase
{
    use SignIn;
    use WithFaker;
    use MockData;

    private $user = null;
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $user = User::query()->first();
        $user->email_verify = 1;
        $user->confirmed_clause = true;
        $user->balance = 1000;
        $user->save();

        $this->user = $user;
        $this->mockUserPanel($user->getAttributes());
    }

    public function testTryLockItems()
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
        $container->take_batch_time = $item->put_on_at;
        $container->take_batch_id = $item->id;
        $container->save();

        $order = factory(BulkOutboundOrder::class)->create([
            'type' => 'customer_label',
            'state' => BulkOutboundOrder::STATE_WAITING_FOR_SORT,
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
        ]);

        $order->stock_sufficiency = true;
        $order->state = BulkOutboundOrder::STATE_WAITING_FOR_SORT;
        $order->save();

        factory(WarehouseCommoditiesArea::class)->create([
            'commodity_id' => $bulk->id,
            'warehouse_id' => $order->warehouse->id,
            'storage_area' => Warehouse::AREA_RACK,
        ]);

        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $order->id,
        ]);
        factory(BulkOutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $delivery->id,
            'label_image_url' => 'http://www.baidu.com',
        ]);
        factory(BulkOutboundOrderDeliveryItem::class)->create([
            'delivery_id' => $delivery->id,
            'commodity_id' => $bulk->id,
            'count' => 1,
        ]);

        \Queue::fake();
        $order->tryLockItems();

        \Queue::assertPushedOn('file-service', AdminBulkOutboundOrderMarkBarcodes::class);
        \Queue::assertPushed(AdminBulkOutboundOrderMarkBarcodesTimeout::class, function ($job) use ($order) {
            return $job->ids = $order->id;
        });

        // 应该能正常锁定到库存：
        $this->assertEquals($order->items->first()->lock_status, OrderItem::SKU_SUFFINCIENCY);
        // 应该有生成了下架方案
        $this->assertTrue(WarehousesStorageCommoditiesBacklog::where('source', WarehousesStorageCommoditiesBacklog::SOURCE_BULK_NON_TRANSPORT_ORDER)
            ->where('commodity_id', $bulk->id)
            ->where('warehouse_id', $order->warehouse_id)
            ->where('source_id', $order->id)
            ->where('storage_area', Warehouse::AREA_RACK)
            ->where('count', 1)
            ->exists());

        // 订单的发货区域，已经填充了
        $this->assertEquals($order->sort_area, 'rack');
    }


    /**
     * 完整的 测试大宗三方订单流程
     */
    public function testThirdOrder()
    {
        \Queue::fake();
        $bulk = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);

        factory(WarehouseCommoditiesArea::class)->create([
            'commodity_id' => $bulk->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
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
        $container->take_batch_time = $item->put_on_at;
        $container->take_batch_id = $item->id;
        $container->save();

        $commodityWarehouse = $bulk->commodityWarehouse(1);
        $commodityWarehouse->total_mounted_count = 100;
        $commodityWarehouse->save();
        $order = factory(BulkOutboundOrder::class)->create([
            'type' => 'customer_label',
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
        ]);
        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $order,
        ]);
        factory(BulkOutboundOrderDeliveryItem::class)->create([
            'delivery_id' => $delivery->id,
            'commodity_id' => $bulk->id,
            'count' => 1,
        ]);
        $order->confirm();

        // confirm 会触发到 to_lock_and_sort 方法，状态为： STATE_ACCOUNTING_INVENTORY
        $this->assertEquals($order->state, BulkOutboundOrder::STATE_ACCOUNTING_INVENTORY);
        \Queue::assertPushed(CheckingOrderInventoryJob::class);

        // 模拟 CheckingOrderInventoryJob 的执行, 进行库存锁定
        $order->runEvent('accounting_inventory');
        $this->assertEquals($order->state, BulkOutboundOrder::STATE_WAITING_FOR_SORT);

        // 库存充足，生成了下架方案
        $this->assertTrue($order->refresh()->stock_sufficiency);
        $this->assertTrue(WarehousesStorageCommoditiesBacklog::where('source', WarehousesStorageCommoditiesBacklog::SOURCE_BULK_NON_TRANSPORT_ORDER)
            ->where('commodity_id', $bulk->id)
            ->where('warehouse_id', $order->warehouse_id)
            ->where('source_id', $order->id)
            ->where('storage_area', Warehouse::AREA_RACK)
            ->where('count', 1)
            ->exists()
        );

        $order->changeState(BulkOutboundOrder::STATE_WAITING_FOR_SHIP);
        // 出库
        $order->runCharge();
        $this->assertEquals($order->state, BulkOutboundOrder::STATE_FINISHED);
        $this->assertEquals($item->refresh()->mounted_count, 99);
        $this->assertEquals($bulk->commodityWarehouse(1)->total_mounted_count, 99);
        // 断言有出入库日志
        $log = BulkWarehouseInventoryLog::query()
            ->where('commodity_id', $bulk->id)
            ->where('change_method', InventoryLog::CHANGE_METHOD_BULK_OUTBOUND_ORDER)
            ->latest()
            ->first();
        $this->assertEquals(InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE, $log->event);
        $this->assertEquals(1, $log->deduce_quantity);
        $this->assertEquals(100, $log->before_quantity);
        $this->assertEquals(99, $log->after_quantity);
        $this->assertEquals($bulk->user_id, $log->user_id);

        // @whj-notice 因出入库日志有较大改动，一下断言需要再度审视
//        $this->assertEquals($bulkOrder->type, $log->order_type);
//        $this->assertNotNull($log->order_id);
//        $this->assertNotNull($log->meta['order_id']);
//        $this->assertNotNull($log->order_no);
//        $this->assertNotNull($log->meta['order_no']);
//        $this->assertNotNull($log->meta['boxes']);
    }
}
