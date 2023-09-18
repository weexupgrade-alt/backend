<?php

namespace Tests\Feature\Service\Logistics;

use App\BulkCommodity;
use App\Commodity;
use App\OrderItem;
use App\OutboundOrder;
use App\User;
use App\WeightConverter;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

class FedexTest extends FeatureTestCase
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
     * 测试 fedex 渠道，重量单位应当是 kg, 长度单位应当是 cm
     */
    public function testPackageWeightUnit()
    {
        // 创建商品
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);

        // 创建订单
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'FedEx_GRD',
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
        $api = $order->getChannelApi();
        $packageWeight = $this->invokePrivateMethod($api, 'getPackageWeight');

        $this->assertEquals('kg', $packageWeight['units']);
        $weightInKg = (new WeightConverter($commodity->weight, 'g'))->getWeightInUnit('kg');
        $this->assertEquals($weightInKg, $packageWeight['value']);


        $packageDimensions = $this->invokePrivateMethod($api, 'getPackageDimensions');
        $this->assertEquals('cm', $packageDimensions['units']);
        $this->assertEquals($commodity->length, $packageDimensions['length']);
        $this->assertEquals($commodity->height, $packageDimensions['height']);
        $this->assertEquals($commodity->width, $packageDimensions['width']);
    }


    /**
     * @return void
     * 测试超重附加费，重量转为用 g 计算后，如果超过 25000 g，应当加上超重附加费
     */
    public function testExtraPrice()
    {

        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'weight' => 22600, //这个重量应当收取超重附加费
            'length' => 1,
            'width' => 1,
            'height' => 1,
        ]);

        // 创建订单
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'FedEx_GRD',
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
        $extraPrice = $channel->getExtraPrice($order, true);
        $this->assertEquals(true, $extraPrice['over_weight']);
        $this->assertEquals(20, $extraPrice['extra_price']); //超重附加费，收费为20，硬编码的
        $this->assertEquals($commodity['weight'], $extraPrice['meta']['calc_weight']);
    }

    /**
     * 渠道旺季附加费
     */
    public function testGetBusySeasonPrice()
    {
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'FedEx_GRD',
            'warehouse_id' => 1,
            'label_image_url' => ''
        ]);
        $channel = $order->getShippingChannel();
        $this->assertNull($channel->getBusySeasonPrice());
    }
}
