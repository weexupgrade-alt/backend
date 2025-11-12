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

class PostCadTest extends FeatureTestCase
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
            'length' => 1,
            'width' => 1,
            'height' => 1,
        ]);

        // 先测试 POST_CAD
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'POST_CAD',
            'warehouse_id' => factory(Warehouse::class)->create([
                'currency' => "CAD"
            ]),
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
        $this->assertEquals(true, $extraPrice['over_weight']);
        $this->assertEquals($commodity['weight'], $extraPrice['meta']['calc_weight']);
        $this->assertEquals($commodity['length'], $extraPrice['meta']['length']);
        $this->assertEquals($commodity['height'], $extraPrice['meta']['height']);
        $this->assertEquals($commodity['width'], $extraPrice['meta']['width']);

        $extraPrice = $channel->getExtraPrice($order);
        $this->assertEquals(0, $extraPrice);
    }
}
