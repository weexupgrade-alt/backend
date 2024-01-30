<?php

namespace Feature\Models;

use App\Commodity;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\User;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

class ShippingOrderTest extends FeatureTestCase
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

    public function testCalcVolume()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'weight' => 23600, //这个重量应当收取超重附加费
            'length' => 100,
            'width' => 1,
            'height' => 1,
        ]);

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

        $this->assertEquals(
            $order->calcVolume(),
            $order->length * $order->width * $order->height
        );
    }
    public function testGetTotalVolume()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'weight' => 10,
            'length' => 10,
            'width' => 10,
            'height' => 10,
        ]);

        $order = factory(OutboundOrder::class)->create([
            'user_id' => $this->user->id,
            'state' => 'draft',
            'shipping_channel_key' => 'ZIPTO_EXP',
            'warehouse_id' => 1,
            'label_image_url' => ''
        ]);
        // 创建记录商品数据的表的信息
        $item = factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 10,
        ]);
        $totalVolume = $commodity->length * $commodity->width * $commodity->height * $item->count;

        $this->assertEquals($totalVolume, $order->total_volume);
    }
}
