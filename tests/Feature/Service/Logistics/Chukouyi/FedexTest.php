<?php

namespace Tests\Feature\Service\Logistics\Chukouyi;

use App\Commodity;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\Services\Logistics\Carrier;
use App\Services\Logistics\Chukouyi\FedEx;
use App\User;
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
     * 测试获取附加费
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
            'shipping_channel_key' => 'FedEx_GRD',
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
        ]);
        // 测试默认附加费
        $channel = new FedEx($order, []);
        $default = $channel->extraPrice([], true);
        $this->assertEquals(Carrier::getDefaultExtraPrice(), $default);
        // 获取 FedEx_GRD 的配置
        $apiParams = $order->getShippingChannel()->getAttribute('api_params');
        $extraPrice = $channel->extraPrice($apiParams, true);
        $this->assertEquals(true, $extraPrice['over_weight']);
        $this->assertEquals($commodity['weight'], $extraPrice['meta']['calc_weight']);
    }
}
