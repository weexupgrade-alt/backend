<?php

namespace OutboundOrdersControllerTest;

use App\OutboundOrder;
use Tests\old\Unit\UnitTestCase;

// @codingStandardsIgnoreStart
class StoreAddtionPriceTest extends UnitTestCase
{
    public function testStoreAddtionPrice()
    {
        $url = 'admin.outbound-orders.store-addtion-price';
        $order = factory(OutboundOrder::class)->create();
        $response = $this->adminSignIn()->patch(route($url, [
            'id' => 'asd'
        ]));
        $response->assertStatus(400);
        $this->assertEquals("id 必须是个整数", $response->json('message'));

        $response = $this->adminSignIn()->patch(route($url, [
            'id' => -1
        ]));
        $response->assertStatus(400);
        $this->assertEquals('id 参数不合法。', $response->json('message'));

        $response = $this->adminSignIn()->patch(route($url, [
            'id' => $order->id,
        ]));
        $response->assertStatus(400);
        $this->assertEquals("charge name 字段必须填写", $response->json('message'));

        $response = $this->adminSignIn()->patch(route($url, [
            'id' => $order->id,
        ]), [
            'charge_name' => 'asd'
        ]);
        $response->assertStatus(400);
        $this->assertEquals("不支持的保留费用asd, 请检查", $response->json('message'));

        $response = $this->adminSignIn()->patch(route($url, [
            'id' => $order->id,
        ]), [
            'charge_name' => '运费',
        ]);
        $response->assertStatus(400);
        $this->assertEquals("名称 字段必须填写", $response->json('message'));

        $response = $this->adminSignIn()->patch(route($url, [
            'id' => $order->id,
        ]), [
            'charge_name' => '运费',
            'name' => '运费',
        ]);
        $response->assertStatus(400);
        $this->assertEquals("保留费用名不能作为附加费用名, 请检查并修改", $response->json('message'));

        $response = $this->adminSignIn()->patch(route($url, [
            'id' => $order->id,
        ]), [
            'charge_name' => '运费',
            'name' => 'test',
        ]);
        $response->assertStatus(400);
        $this->assertEquals("price 字段必须填写", $response->json('message'));

        $response = $this->adminSignIn()->patch(route($url, [
            'id' => $order->id,
        ]), [
            'charge_name' => '运费',
            'name' => 'test',
            'price' => 'asd',
        ]);
        $response->assertStatus(400);
        $this->assertEquals("费用asd必须为数字, 请检查", $response->json('message'));

        $response = $this->adminSignIn()->patch(route($url, [
            'id' => $order->id,
        ]), [
            'charge_name' => '运费',
            'name' => 'test',
            'price' => -10,
        ]);
        $response->assertStatus(400);
        $this->assertEquals("费用不能为负数, 请检查", $response->json('message'));

        $response = $this->adminSignIn()->patch(route($url, [
            'id' => $order->id,
        ]), [
            'charge_name' => '运费',
            'name' => 'test',
            'price' => 10,
        ]);
        $response->assertStatus(200);
    }
}
// @codingStandardsIgnoreEnd
