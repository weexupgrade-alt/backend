<?php

namespace OutboundOrderDeliveriesController;

use App\OutboundOrder;
use Tests\old\Unit\UnitTestCase;

// @codingStandardsIgnoreStart
class AddressSaveTest extends UnitTestCase
{
    public function testAddressSave()
    {
        $url = 'admin.outbound-order-deliveries.address-save';
        $order = factory(OutboundOrder::class)->create();

        $response = $this->adminSignIn()->post(route($url, [
            'id' => 'asd'
        ]));
        $response->assertStatus(400);
        $this->assertEquals("id 必须是个整数", $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'id' => -1
        ]));
        $response->assertStatus(400);
        $this->assertEquals('id 参数不合法。', $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'id' => 1,
        ]));
        $response->assertStatus(400);
        $this->assertEquals("订单不存在", $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'id' => $order->id,
        ]));
        $response->assertStatus(400);
        $this->assertEquals("company name 字段必须填写", $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'id' => $order->id
        ]), [
            'company_name' => 'asd',
        ]);
        $response->assertStatus(400);
        $this->assertEquals("country 字段必须填写", $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'id' => $order->id,
        ]), [
            'company_name' => 'asd',
            'country' => 'US',
        ]);
        $response->assertStatus(400);
        $this->assertEquals("state 字段必须填写", $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'id' => $order->id,
        ]), [
            'company_name' => 'asd',
            'country' => 'US',
            'state' => 'CA',
        ]);
        $response->assertStatus(400);
        $this->assertEquals("city 字段必须填写", $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'id' => $order->id,
        ]), [
            'company_name' => 'asd',
            'country' => 'US',
            'state' => 'CA',
            'city' => 'San Francisco',
        ]);
        $response->assertStatus(400);
        $this->assertEquals("street1 字段必须填写", $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'id' => $order->id,
        ]), [
            'company_name' => 'asd',
            'country' => 'US',
            'state' => 'CA',
            'city' => 'San Francisco',
            'street1' => '123 Main St',
        ]);
        $response->assertStatus(400);
        $this->assertEquals("postal code 字段必须填写", $response->json('message'));

        $response = $this->adminSignIn()->post(route($url, [
            'id' => $order->id,
        ]), [
            'company_name' => 'asd',
            'country' => 'US',
            'state' => 'CA',
            'city' => 'San Francisco',
            'street1' => '123 Main St',
            'postal_code' => '94105',
        ]);
        $response->assertOk();
    }
}
// @codingStandardsIgnoreEnd
