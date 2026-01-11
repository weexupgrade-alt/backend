<?php

namespace Tests\Feature\Service\Logistics;

use App\Commodity;
use App\OrderItem;
use App\OutboundOrder;
use App\User;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\FeatureTestCase;

class UpsTest extends FeatureTestCase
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
     * @return void
     * 测试超重附加费，重量转为用 g 计算后，如果超过 25000 g，应当加上超重附加费
     */
    public function testExtraPrice()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'weight' => 23600, //这个重量应当收取超重附加费
            'length' => 70,
            'width' => 20,
            'height' => 50,
        ]);

        // 先测试 UPS_Mail_Innovations_Return
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'UPS_Mail_Innovations_Return',
            'warehouse_id' => 1,
            'label_image_url' => ''
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);
        $channel = $order->getShippingChannel();
        $extraPrice = $channel->getExtraPrice($order, true);
        $this->assertEquals(15, $extraPrice['extra_price']);
        $this->assertTrue($extraPrice['over_long']);
        $this->assertEquals(15, $extraPrice['over_long_price']);
        $this->assertEquals(0, $extraPrice['over_weight_price']);
        $this->assertEquals(0, $extraPrice['over_large_price']);
        $this->assertEquals($commodity['weight'], $extraPrice['meta']['weight']);
        $this->assertEquals($commodity['length'], $extraPrice['meta']['length']);
        $this->assertEquals($commodity['height'], $extraPrice['meta']['height']);
        $this->assertEquals($commodity['width'], $extraPrice['meta']['width']);

        $extraPrice = $channel->getExtraPrice($order);
        $this->assertEquals(15, $extraPrice);

        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'weight' => 23600, //这个重量应当收取超重附加费
            'length' => 50,
            'width' => 20,
            'height' => 50,
        ]);

        // 先测试 UPS_Mail_Innovations_Return
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'UPS_Mail_Innovations_Return',
            'warehouse_id' => 1,
            'label_image_url' => ''
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);
        $channel = $order->getShippingChannel();
        $extraPrice = $channel->getExtraPrice($order, true);
        $this->assertEquals(5, $extraPrice['extra_price']);
        $this->assertTrue($extraPrice['over_long']);
        $this->assertEquals(5, $extraPrice['over_long_price']);
        $this->assertEquals(0, $extraPrice['over_weight_price']);
        $this->assertEquals(0, $extraPrice['over_large_price']);
        $this->assertEquals($commodity['weight'], $extraPrice['meta']['weight']);
        $this->assertEquals($commodity['length'], $extraPrice['meta']['length']);
        $this->assertEquals($commodity['height'], $extraPrice['meta']['height']);
        $this->assertEquals($commodity['width'], $extraPrice['meta']['width']);

        $extraPrice = $channel->getExtraPrice($order);
        $this->assertEquals(5, $extraPrice);

        // 先测试 UPS_2_DAY_AIR 渠道已禁用
        // $order = factory(OutboundOrder::class)->create([
        //     'user_id' => $this->user->id,
        //     'state' => 'draft',
        //     'shipping_channel_key' => 'UPS_2_DAY_AIR',
        //     'warehouse_id' => 1,
        //     'label_image_url' => ''
        // ]);
        // factory(OrderItem::class)->create([
        //     'orderable_id' => $order['id'],
        //     'orderable_type' => OutboundOrder::class,
        //     'commodity_id' => $commodity['id'],
        //     'count' => 1,
        // ]);
        // $channel = $order->getShippingChannel();
        // $extraPrice = $channel->getExtraPrice($order, true);
        // $this->assertEquals(true, $extraPrice['over_weight']);
        // $this->assertGreaterThan(0, $extraPrice['extra_price']);
        // $this->assertEquals($commodity['weight'], $extraPrice['meta']['calc_weight']);
        // $this->assertEquals($commodity['length'], $extraPrice['meta']['length']);
        // $this->assertEquals($commodity['height'], $extraPrice['meta']['height']);
        // $this->assertEquals($commodity['width'], $extraPrice['meta']['width']);

        // $extraPrice = $channel->getExtraPrice($order);
        // $this->assertGreaterThan(0, $extraPrice);

        // 再测试 UPS_GRD
//        $order = factory(OutboundOrder::class)->create([
//            'user_id' => $this->user->id,
//            'state' => 'draft',
//            'shipping_channel_key' => 'UPS_GRD',
//            'warehouse_id' => 1,
//            'label_image_url' => ''
//        ]);
//        // 创建记录商品数据的表的信息
//        factory(OrderItem::class)->create([
//            'orderable_id' => $order['id'],
//            'orderable_type' => OutboundOrder::class,
//            'commodity_id' => $commodity['id'],
//            'count' => 1,
//        ]);
//        $channel = $order->getShippingChannel();
//        $extraPrice = $channel->getExtraPrice($order, true);
//        $this->assertEquals(true, $extraPrice['over_weight']);
//        $this->assertGreaterThan(0, $extraPrice['extra_price']);
//        $this->assertEquals($commodity['weight'], $extraPrice['meta']['calc_weight']);
//        $this->assertEquals($commodity['length'], $extraPrice['meta']['length']);
//        $this->assertEquals($commodity['height'], $extraPrice['meta']['height']);
//        $this->assertEquals($commodity['width'], $extraPrice['meta']['width']);
//
//        $extraPrice = $channel->getExtraPrice($order);
//        $this->assertGreaterThan(0, $extraPrice);

        // 再测试 UPS_CAD_GROUND
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'UPS_CAD_GRD',
            'warehouse_id' => factory(Warehouse::class)->create([
                'currency' => "CAD"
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
        $extraPrice = $channel->getExtraPrice($order, true);
        $this->assertEquals(true, $extraPrice['over_weight']);
        $this->assertGreaterThan(0, $extraPrice['extra_price']);
        $this->assertEquals($commodity['weight'], $extraPrice['meta']['calc_weight']);
        $this->assertEquals($commodity['length'], $extraPrice['meta']['length']);
        $this->assertEquals($commodity['height'], $extraPrice['meta']['height']);
        $this->assertEquals($commodity['width'], $extraPrice['meta']['width']);

        $extraPrice = $channel->getExtraPrice($order);
        $this->assertGreaterThan(0, $extraPrice);
    }


    public function testWeightLimitUnitIsG()
    {
        $orderData = [
            'warehouse_id' => 1,
            'label_image_url' => '',
            'user_id' => $this->user->id,
            'state' => 'draft',
        ];
        // 创建 UPS_Mail_Innovations_Return 渠道订单 ；
        // 该渠道重量限制为：'weight_limit' => '0-31751.465',
        $order = factory(OutboundOrder::class)->create(array_merge($orderData, [
            'shipping_channel_key' => 'UPS_Mail_Innovations_Return',
        ]));

        $order->actual_weight = 20000;
        $channel = $order->getShippingChannel();
        $result = $channel->weightAvailable($order->weight);
        $this->assertEquals('SUCCESS', $result['state']);

        $order->actual_weight = 40000;
        $channel = $order->getShippingChannel();
        $result = $channel->weightAvailable($order->weight);
        $this->assertEquals('ERROR', $result['state']);
    }
}
