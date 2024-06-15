<?php

namespace Feature\Bulk\Outbound;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDelivery;
use App\BulkOutboundOrderDeliveryBox;
use App\BulkOutboundOrderDeliveryItem;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehouseStorage;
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
        $this->mockUserPanel($user->toArray());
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

        \Queue::assertPushedOn('file-service', OutboundOrderLabelWatermark::class);
        \Queue::assertPushed(OutboundOrderLabelWatermarkTimeout::class, function ($job) use ($order) {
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
}
