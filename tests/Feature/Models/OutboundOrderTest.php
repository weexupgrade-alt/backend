<?php

namespace Tests\Feature\Models;

use App\Commodity;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\User;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

class OutboundOrderTest extends FeatureTestCase
{
    use DatabaseTransactions;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $user = User::query()->first();
        $this->user = $user;
    }

    /**
     * 测试 appendShowAttribute 方法
     * @group 111v
     */
    public function testOutboundOrderAppendShowAttribute()
    {
        $this->mockUserPanel([]);
        $order = factory(OutboundOrder::class)->create();
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order->id
        ]);

        $order = OutboundOrder::query()->find($order->id);
        $order->appendShowAttribute();

        // 断言此时 $order 中对应这些值
        $orderArr = $order->toArray();
        $this->assertArrayHasKey('isUserDefinedChannelOrder', $orderArr);
        $this->assertArrayHasKey('label', $orderArr);
        $this->assertArrayHasKey('trackUrl', $orderArr);
        $this->assertArrayHasKey('shipping_channel_detail', $orderArr);
        $this->assertArrayHasKey('items', $orderArr);
        $this->assertArrayNotHasKey('price_table', $orderArr);
        $this->assertArrayHasKey('totalCountByWarehouse', $orderArr['items'][0]['commodity']);
        $this->assertArrayHasKey('otherSortingCount', $orderArr['items'][0]);

        // 测试不同情况下，label 属性的赋值
        $order->label_image_url = "/label-of-pdfs/hello";
        $order->appendShowAttribute();
        $this->assertEquals($order->label, $order->getLabelImageUrlAttribute());

        // 测试不同情况下，label 属性的赋值
        $order->label_image_url = "abc";
        $order->appendShowAttribute();
        $this->assertEquals($order->label, route('images-to-pdf', ['image-urls' => $order->printLabelImages()]));

        $response = $this->json('GET', route('images-to-pdf'), ['image-urls' => ['https://zipto-stage.oss-cn-hongkong.aliyuncs.com//commodities/2023/11/5f2baa62-0a03-41ed-a7fe-893d536e5ae1']]);
        $response->assertStatus(302);
    }


    /**
     * @return void
     * 当 stock_sufficiency 为 false 时, 应当能标记出 库存不足的 sku
     */
    public function testGetSortDetailWhileNotStockSufficiency()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'ZIPTO_EXP', // 该渠道是走的 osm
            'warehouse_id' => 1,
            'stock_sufficiency' => false,
        ]);
        $order->changeState(OutboundOrder::STATE_WAITING_FOR_SORT);
        $orderItem1 = factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => factory(Commodity::class)->create([
                'user_id' => $this->user->id,
            ]),
            'count' => 11,
        ]);
        $orderItem2 = factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => factory(Commodity::class)->create([
                'user_id' => $this->user->id,
            ]),
            'count' => 1,
        ]);
        // 库存100，sortingCount 100 ，则该 item 应当标记为缺货
        $this->prepareStorage($orderItem1->commodity, $order->warehouse_id, 100);
        // 库存100，sortingCount 90 ，则该 item 应当标记为有货
        $this->prepareStorage($orderItem2->commodity, $order->warehouse_id, 90);
        $order->getSortDetail();

        foreach ($order->items as $item) {
            if ($item->id == $orderItem1->id) {
                $this->assertEquals(OrderItem::SKU_INSUFFINCIENCY, $item->status);
            } else {
                $this->assertEquals(OrderItem::SKU_SUFFINCIENCY, $item->status);
            }
        }
    }

    /**
     * @param $commodity
     * @param mixed $order
     * @return void
     */
    public function prepareStorage($commodity, $warehouseId, $sortingCount): void
    {
        $container = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $warehouseId,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $batch = factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $commodity->user_id,
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'warehouse_id' => $warehouseId,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $container->take_batch_id = $batch->id;
        $container->take_batch_time = $batch->put_on_at;
        $container->save();
        $commodity->warehouses()->updateOrCreate([
            'warehouse_id' => $warehouseId,
        ], [
            'sorting_count' => $sortingCount
        ]);
    }


    /**
     * @return void
     * 测试更新产品实重的方法
     */
    public function testCalCommodityWeight()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'weight' => 100,
        ]);
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'ZIPTO_EXP', // 该渠道是走的 osm
            'warehouse_id' => 1,
            'label_image_url' => ''
        ]);
        $order->changeState(OutboundOrder::STATE_WAITING_FOR_SORT);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 3,
        ]);

        // 1. 没有 actual_weight 的情况下，商品的重量不会更新
        $order->calCommodityWeight();
        $this->assertEquals(100, $commodity->refresh()->weight);

        // 2. 有实重，但浮动超过 30% 的情况下，商品的重量不会更新
        $order->actual_weight = 1000;
        $order->save();
        $order->calCommodityWeight();
        $this->assertEquals(100, $commodity->refresh()->weight);

        // 3. 有实重，但实重比原先的重量小的情况下，商品的重量不会更新
        $order->actual_weight = 270;
        $order->save();
        $order->calCommodityWeight();
        $this->assertEquals(100, $commodity->refresh()->weight);

        // 4. 有实重，浮动在 30% 以内，且实重比原先的重量大的情况下，商品的重量会更新
        $order->actual_weight = 330;
        $order->save();
        $order->calCommodityWeight();
        $this->assertEquals(round(330 / 3, 2), $commodity->refresh()->weight);
    }

    /**
     * 测试有效的订单号格式
     */
    public function testValidOrderIdSuccess()
    {
        $orderIds = [
            'O123456789012345',
            'B123456789012345',
            'O1234567890123456',
            'B1234567890123456',
            'O000000000000001',
            'B000000000000001',
            'O9999999999999999',
            'B9999999999999999',
        ];

        foreach ($orderIds as $orderId) {
            $this->assertEquals(1, OutboundOrder::validOrderId($orderId));
        }
    }

    /**
     * 测试无效的订单号格式
     */
    public function testInvalidOrderIdSuccess()
    {
        $orderIds = [
            '',                    // 空字符串
            '123456789012345',     // 缺少O前缀
            'o123456789012345',    // 小写o前缀
            'O12345678901234',     // 只有14位数字
            'O12345678901234567',  // 17位数字
            'O12345678901234A',    // 包含非数字字符
            'OX23456789012345',    // 包含非数字字符
            ' O123456789012345',   // 前导空格
            'O123456789012345 ',   // 尾随空格
            123456789012345,       // 数字类型
            'O12345',              // 太短
            'ORDER1234567890',     // 前缀太长
        ];

        foreach ($orderIds as $orderId) {
            $this->assertEquals(0, OutboundOrder::validOrderId($orderId));
        }
    }
}
