<?php

namespace OutboundOrdersControllerTest;

use App\OutboundOrder;
use Tests\old\Unit\UnitTestCase;

// @codingStandardsIgnoreStart
class ChangeStateTest extends UnitTestCase
{
    public function testChangeState()
    {
        $url = 'admin.outbound-orders.change-state';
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

        $order = factory(OutboundOrder::class)->create();
        $order->state = OutboundOrder::STATE_WAITING_FOR_SUB_BOX;
        $order->save();
        $response = $this->adminSignIn()->patch(route($url, [
            'id' => $order->id
        ]));
        $response->assertStatus(200);
    }
}
// @codingStandardsIgnoreEnd
