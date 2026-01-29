<?php

namespace ShippingOrdersControllerTest;

use App\OutboundOrder;
use Tests\old\Unit\UnitTestCase;

class UpdateOrderManuallyTest extends UnitTestCase
{
    public function testUpdateOrderManually()
    {
        $url = 'admin.shipping-orders.update-order-manually';
        $response = $this->adminSignIn()->patch(route($url, [
            'id' => 'asd',
        ]));
        $response->assertStatus(400);
        $response->assertJson(['message' => 'id 必须是个整数']);

        $response = $this->adminSignIn()->patch(route($url, [
            'id' => -123,
        ]));
        $response->assertStatus(400);
        $response->assertJson(['message' => 'id 参数不合法。']);

        $response = $this->adminSignIn()->patch(route($url, [
            'id' => 123,
        ]));
        $response->assertStatus(400);
        $response->assertJson(['message' => 'update type 字段必须填写']);

        $order = factory(OutboundOrder::class)->create();
        $response = $this->adminSignIn()->patch(route($url, [
            'id' => $order->id,
        ]), [
            'updateType' => 'price',
            'orderType' => 'outbound',
        ]);
        $response->assertStatus(200);
    }
}
