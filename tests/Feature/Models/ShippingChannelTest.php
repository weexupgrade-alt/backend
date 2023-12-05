<?php

namespace Tests\Feature\Models;

use App\Commodity;
use App\OrderItem;
use App\OutboundOrder;
use App\User;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

class ShippingChannelTest extends FeatureTestCase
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
     * 测试 overLongWeight 方法
     */
    public function testShippingChannelOverLongWeight()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'length' => 244,
        ]);
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'UPS_GRD',
            'warehouse_id' => 1,
            'label_image_url' => ''
        ]);

        // 创建记录商品数据的表的信息
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);
        $channel = $order->getShippingChannel();
        $overLongWeight = $channel->overLongWeight($order, 'g');
        // 此时商品的长度为244，所以应返回 over_long_weight 为 40500g
        $this->assertEquals(40500, $overLongWeight);
    }


    /**
     * 测试 available 方法
     */
    public function testAvailable()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'weight' => 23600, //这个重量应当收取超重附加费
            'length' => 100,
            'width' => 1,
            'height' => 1,
        ]);

        // 用 ZIPTO_EXP_PLUS 这个渠道来测试 available 函数
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'ZIPTO_EXP_PLUS',
            'warehouse_id' => factory(Warehouse::class)->create([
                'currency' => "USD"
            ]),
            'label_image_url' => ''
        ]);
        // 创建记录商品数据的表的信息
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);
        $channel = $order->getShippingChannel();
        $error = $channel->available($order->weight, $order->length, $order->width, $order->height);
        // 重量和最长边限制都应当通不过
        $this->assertEquals(count($error), 2);
        $this->assertEquals($error[0]['attribute'], '重量限制');
        $this->assertEquals($error[1]['attribute'], '最长边限制');
    }
}
