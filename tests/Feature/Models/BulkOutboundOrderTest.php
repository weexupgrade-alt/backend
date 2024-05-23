<?php

namespace Tests\Feature\Models;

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
use App\PackingMaterial;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

class BulkOutboundOrderTest extends FeatureTestCase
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

    /**
     * 测试自动分箱
     */
    public function testSubBoxes()
    {
        $commodity = factory(BulkCommodity::class)->create([
            'weight' => $this->faker->numberBetween(1, 100),
            'length' => $this->faker->numberBetween(1, 100),
            'width' => $this->faker->numberBetween(1, 100),
            'height' => $this->faker->numberBetween(1, 100),
            'user_id' => $this->user->id,
        ]);

        $order = factory(BulkOutboundOrder::class)->create([
            'type' => BulkOutboundOrder::TYPE_VC,
            'user_id' => $this->user->id,
        ]);

        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $order->id
        ]);

        $packageWeight = 88;

        //初始化2个包材, 设置包材的长宽高刚好比商品的长宽高大一点， 又略有差异
        factory(PackingMaterial::class)->create([
            'weight' => $packageWeight,
            'length' => $commodity->length + 1,
            'width' => $commodity->width + 2,
            'height' => $commodity->height + 3
        ]);
        factory(PackingMaterial::class)->create([
            'weight' => $packageWeight,
            'length' => $commodity->length + 4,
            'width' => $commodity->width + 5,
            'height' => $commodity->height + 6,
        ]);

        // 初始化订单商品
        factory(BulkOutboundOrderDeliveryItem::class)->create([
            'delivery_id' => $delivery->id,
            'commodity_id' => $commodity->id,
            'count' => 1,
        ]);

        $order->subBoxes();

        // 分箱之后的 box 的 weight字段，应当等于商品的 weight + 包材的 weight
        $box = BulkOutboundOrderDeliveryBox::latest()->first();
        if ($box->packing_material_id) {
            $this->assertEquals($commodity->weight + $packageWeight, $box->getAttributes()['weight']);
        } else {
            $this->assertEquals($commodity->weight, $box->getAttributes()['weight']);
        }
    }

    /**
     * 测试扣减库存
     */
    public function testDeduceInventorySuccess()
    {
        // 构造大宗数据
        $bulkCommodityWarehouse = \factory(BulkCommodityWarehouse::class)->create([
            'sorting_count' => 3,
            'total_mounted_count' => 100,
            'warehouse_id' => 1,
        ]);

        // 构造有货大宗订单
        /** @var BulkOutboundOrder $bulkOrder */
        $bulkOrder = factory(BulkOutboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => $bulkCommodityWarehouse->warehouse_id,
            'stock_sufficiency' => true,
        ]);
        $bulkOrder->changeState(BulkOutboundOrder::STATE_SORTED);

        $delivery = factory(BulkOutboundOrderDelivery::class)->create([
            'order_id' => $bulkOrder->id
        ]);

        factory(BulkOutboundOrderDeliveryBox::class)->create([
            'delivery_id' => $delivery->id,
        ]);

        $deliveryItem = factory(BulkOutboundOrderDeliveryItem::class)->create([
            'delivery_id' => $delivery->id,
            'commodity_id' => $bulkCommodityWarehouse->commodity_id,
            'count' => 2,
        ]);

        /** @var BulkCommodity $bulkCommodity */
        $bulkCommodity = $deliveryItem->commodity;

        factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => factory(BulkStorageBox::class)->create([
                'container_id' => factory(BulkWarehouseStorage::class)->create([
                    'warehouse_id' => 1,
                    'type' => BulkWarehouseStorage::TYPE_BOX,
                    'user_id' => $this->user->id
                ]),
            ]),
            'mounted_count' => 100,
        ]);
        $bulkOrder->deduceInventory();

        // 断言大宗库存
        $this->assertEquals(98, $bulkCommodityWarehouse->refresh()->total_mounted_count);

        // 断言出库日志
        $log = BulkWarehouseInventoryLog::query()
            ->where('commodity_id', $bulkCommodity->id)
            ->latest()
            ->first();
        $this->assertEquals(InventoryLog::CHANGE_METHOD_BULK_OUTBOUND_ORDER, $log->change_method);
        $this->assertEquals(InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE, $log->event);
        $this->assertEquals(2, $log->deduce_quantity);
        $this->assertEquals(100, $log->before_quantity);
        $this->assertEquals(98, $log->after_quantity);
        $this->assertEquals($bulkCommodity->user_id, $log->user_id);
        $this->assertEquals($bulkOrder->type, $log->order_type);
        $this->assertNotNull($log->order_id);
        $this->assertNotNull($log->meta['order_id']);
        $this->assertNotNull($log->order_no);
        $this->assertNotNull($log->meta['order_no']);
        $this->assertNotNull($log->meta['boxes']);
    }
}
