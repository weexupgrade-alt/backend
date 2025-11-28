<?php

namespace OutboundOrdersControllerTest;

use App\OutboundOrder;
use Tests\old\Unit\UnitTestCase;

class ChangeOrderShippingChannelTest extends UnitTestCase
{
    public function testChangeOrderShippingChannel()
    {
        $url = 'admin.outbound-orders.change-order-shipping-channel';

        $response = $this->adminSignIn()->patch(route($url, [
            'id' => 'asd'
        ]));
        $response->assertStatus(400);
        $response->assertJson(['message' => 'id 必须是个整数']);

        $response = $this->adminSignIn()->patch(route($url, [
            'id' => -123
        ]));
        $response->assertStatus(400);
        $response->assertJson(['message' => 'id 参数不合法。']);

        $response = $this->adminSignIn()->patch(route($url, [
            'id' => 1,
        ]));
        $response->assertStatus(400);
        $response->assertJson(['message' => '未查找到订单']);

        $order = factory(OutboundOrder::class)->create();
        $order->order_type = OutboundOrder::TYPE_CUSTOMER_LABEL;
        $order->save();

        $response = $this->adminSignIn()->patch(route($url, [
            'id' => $order->id,
        ]));
        $response->assertStatus(400);
        $response->assertJson(['message' => '该类型的订单不支持变更渠道customer_label']);

        $order = factory(OutboundOrder::class)->create();
        $response = $this->adminSignIn()->patch(route($url, [
            'id' => $order->id,
        ]));
        $response->assertStatus(400);
        $response->assertJson(['message' => 'new channel key 字段必须填写']);
    }
}
