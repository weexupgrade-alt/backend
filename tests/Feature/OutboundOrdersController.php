<?php

namespace Tests\Feature;

use App\OutboundOrder;
use Tests\TestCase;
use Illuminate\Foundation\Testing\WithoutMiddleware;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use App\Commodity;
use App\User;

class OutboundOrdersController extends TestCase
{
    use DatabaseMigrations;

    public function createOutboundOrder($user, $params=[]) {
        $faker = resolve(\Faker\Generator::class);

        $commodity = factory(Commodity::class)->create([
            'user_id' => $user->id
        ]);

        $address = [
            'contact_name' => $faker->name,
            'street1' => '1119 Calhoun St',
            'city' => 'Little Rock',
            'postal_code' => 72202,
            'state' => 'AR',
        ];

        $orderData = [
            'shipping_channel_key' => isset($params['shipping_channel_key']) ? $params['shipping_channel_key'] : 'USPS_PM',
            'ref_no' => '123456',
        ];

        $items = [
            [
                'key' => $commodity->id,
                'count' => 10
            ]
        ];

        $requestData = [
            'consigneeAddress' => $address,
            'shipping_channel_key' => $orderData['shipping_channel_key'],
            'ref_no' => $orderData['ref_no'],
            'package_type' => 'package',
            'items' => $items,
        ];

        $response = $this->actingAs($user)
            ->json('POST', '/home/outbound-orders', $requestData);

        $response->assertStatus(200);

        $this->assertEquals(1, OutboundOrder::count());

        $order = OutboundOrder::first();

        $this->assertEquals(OutboundOrder::STATE_DRAFT, $order->state);

        return $order;
    }

    public function testCreateOutboundOrder()
    {
        $user = factory(User::class)->create();
        $order = $this->createOutboundOrder($user);

        //确认订单
        $response = $this->actingAs($user)->patch(route('home.outbound-orders.confirm', $order));
        $response->assertSessionHas('message', '操作成功');
        $order = OutboundOrder::find($order->id);
        $this->assertEquals(OutboundOrder::STATE_WAITING_FOR_SORT, $order->state);

        $this->assertTrue(array_key_exists('fule_charge', $order->priceTable['items']));
    }

    public function testUpsChannel()
    {
        $user = factory(User::class)->create();
        $order = $this->createOutboundOrder($user, [
            'shipping_channel_key' => 'UPS_Grd'
        ]);

        //确认订单
        $response = $this->actingAs($user)->patch(route('home.outbound-orders.confirm', $order));
        $response->assertSessionHas('message', '操作成功');
        $order = OutboundOrder::find($order->id);
        $this->assertEquals(OutboundOrder::STATE_WAITING_FOR_SORT, $order->state);
        $this->assertNotNull($order->label_image_url);
    }

    public function testChannelFule() {
        $user = factory(User::class)->create();

        $order = $this->createOutboundOrder($user, [
            'shipping_channel_key' => 'USPS_PM_FR_Env'
        ]);

        //确认订单
        $response = $this->actingAs($user)->patch(route('home.outbound-orders.confirm', $order));
        $response->assertSessionHas('message', '操作成功');
        $order = OutboundOrder::find($order->id);
        $this->assertEquals(OutboundOrder::STATE_WAITING_FOR_SORT, $order->state);

        //USPS_PM_FR_ENV无燃油费
        $this->assertFalse(array_key_exists('fule_charge', $order->priceTable['items']));
    }
}
