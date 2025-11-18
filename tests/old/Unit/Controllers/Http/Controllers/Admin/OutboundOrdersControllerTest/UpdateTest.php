<?php

namespace OutboundOrdersControllerTest;

use App\OutboundOrder;
use Tests\old\Unit\UnitTestCase;

// @codingStandardsIgnoreStart
class UpdateTest extends UnitTestCase
{
    public function testUpdate()
    {
        $url = 'admin.outbound-orders.update';
        $response = $this->adminSignIn()->patch(route($url, [
            'outbound_order' => 'asd',
        ]));
        $response->assertStatus(400);
        $response->assertJson(['message' => 'id 必须是个整数']);

        $response = $this->adminSignIn()->patch(route($url, [
            'outbound_order' => -123,
        ]));
        $response->assertStatus(400);
        $response->assertJson(['message' => 'id 参数不合法。']);

        $order = factory(OutboundOrder::class)->create();
        $response = $this->adminSignIn()->patch(route($url, [
            'outbound_order' => $order->id,
        ], [
            'tray_count' => 2,
        ]));
        $response->assertOk();
    }
}
// @codingStandardsIgnoreEnd
