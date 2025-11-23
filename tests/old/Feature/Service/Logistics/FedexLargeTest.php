<?php

namespace Tests\Feature\Service\Logistics;

use App\Commodity;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\Services\Internal\Logistics\Carrier;
use App\ShippingChannel;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\FeatureTestCase;

class FedexLargeTest extends FeatureTestCase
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
     * 测试 FedEx_GRD_LARGE 渠道获取默认附加费
     */
    public function testGetParentExtraPrice()
    {
        $channel = ShippingChannel::get('FedEx_GRD_LARGE', $this->user->id, 1, true);
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'FedEx_GRD_LARGE',
            'warehouse_id' => 1,
            'label_image_url' => ''
        ]);
        // 创建地址信息
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
        ]);
        $api = $channel->getApiClassInstance($order);
        $extraPrice = $api->extraPrice([], true);
        $this->assertEquals(Carrier::getDefaultExtraPrice(), $extraPrice);
    }
    /**
     * @return void
     * 测试超重附加费，重量转为用 g 计算后，如果超过 25000 g，应当加上超重附加费
     */
    public function testExtraPriceOverWeight()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'weight' => 22600, //这个重量应当收取超重附加费
            'length' => 1,
            'width' => 1,
            'height' => 1,
        ]);

        $postalCodes = [
            '60632' => 8.5,
            '59203' => 9,
            '85601' => 9.5,
        ];

        foreach ($postalCodes as $postalCode => $price) {
            // 创建订单
            $order = factory(OutboundOrder::class)->create([
                'user_id' => $this->user->id,
                'state' => 'draft',
                'shipping_channel_key' => 'FedEx_GRD_LARGE',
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
            // 创建地址信息
            factory(OrderAddress::class)->create([
                'orderable_id' => $order['id'],
                'orderable_type' => OutboundOrder::class,
                'postal_code' => $postalCode,
            ]);
            $channel = $order->getShippingChannel();
            $extraPrice = $channel->getExtraPrice($order, true);
            $this->assertEquals(true, $extraPrice['over_weight']);
            $this->assertEquals($price, $extraPrice['extra_price']);
            $this->assertEquals($commodity['weight'], $extraPrice['meta']['calc_weight']);
        }
    }
    /**
     * 测试超大附加费，计算时应该根据区域不同获取不同的超大件附加费
     */
    public function testExtraPriceOverSize()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'weight' => 1,
            'length' => 121, // 超大件附加费
            'width' => 55,
            'height' => 55,
        ]);
        // 创建订单
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'shipping_channel_key' => 'FedEx_GRD_LARGE',
            'warehouse_id' => 1,
        ]);
        // 创建记录商品数据的表的信息
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);
        // 创建地址信息
        $address = factory(OrderAddress::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
        ]);
        // fedex 区域配置表 config/shipping/zone_tables/fedex_zone1.csv
        $postalCode = [
            '460' => ['zone' => 2, 'price' => 75],
            '470' => ['zone' => 3, 'price' => 75],
            '510' => ['zone' => 4, 'price' => 75],
            '582' => ['zone' => 5, 'price' => 85],
            '590' => ['zone' => 6, 'price' => 85],
            '835' => ['zone' => 7, 'price' => 90],
            '934' => ['zone' => 8, 'price' => 90],
        ];
        foreach ($postalCode as $code => $arr) {
            $address->postal_code = $code;
            $address->save();
            $channel = $order->getShippingChannel();
            $order->refresh(); // 刷新才能获得新地址
            $this->assertEquals($arr['zone'], $channel->getShippingZoneFromOrder($order));
            $extraPrice = $channel->getExtraPrice($order, true);
            $this->assertEquals(true, $extraPrice['over_large_price']);
            $this->assertEquals($arr['price'], $extraPrice['extra_price']); //超大件附加费
            $this->assertEquals(40500, $extraPrice['meta']['calc_weight']); //计费重量

            $extraPrice = $channel->getExtraPrice($order);
            $this->assertEquals($arr['price'], $extraPrice); //超大件附加费
        }
    }
    /**
     * 测试超大附加费异常
     */
    public function testExtraPriceOverSizeWithException()
    {
        // 创建订单
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'shipping_channel_key' => 'FedEx_GRD_LARGE',
            'warehouse_id' => 1,
        ]);
        // 创建地址信息
        factory(OrderAddress::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'postal_code' => 0, // 邮编不正确
        ]);
        $channel = $order->getShippingChannel();
        $this->expectExceptionMessage("缺少邮编分区参数");
        $channel->getExtraPrice($order, true);
    }

    /**
     * @return void
     * 测试超长附加费，重量转为用 g 计算后，如果超过 25000 g，应当加上超重附加费
     */
    public function testExtraPriceOverLong()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'weight' => 100,
            'length' => 125,
            'width' => 1,
            'height' => 1,
        ]);

        $postalCodes = [
            '60632' => 6,
            '59203' => 6.5,
            '85601' => 7,
        ];

        foreach ($postalCodes as $postalCode => $price) {
            // 创建订单
            $order = factory(OutboundOrder::class)->create([
                'user_id' => $this->user->id,
                'state' => 'draft',
                'shipping_channel_key' => 'FedEx_GRD_LARGE',
                'warehouse_id' => 1,
                'label_image_url' => ''
            ]);

            factory(OrderAddress::class)->create([
                'orderable_id' => $order->id,
                'postal_code' => $postalCode,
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
            $this->assertEquals(true, $extraPrice['over_long']);
            $this->assertEquals($price, $extraPrice['extra_price']);
            $this->assertEquals(18450, $extraPrice['meta']['calc_weight']);
            $this->assertEquals(18450, $extraPrice['over_long_weight']);
            $this->assertEquals($commodity['length'], $extraPrice['meta']['length']);
            $this->assertEquals($commodity['height'], $extraPrice['meta']['height']);
            $this->assertEquals($commodity['width'], $extraPrice['meta']['width']);

            $extraPrice = $channel->getExtraPrice($order);
            $this->assertEquals($price, $extraPrice);
        }
    }
}
