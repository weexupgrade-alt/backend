<?php

namespace OutboundOrdersControllerTest;

use App\OutboundOrder;
use Tests\old\Unit\UnitTestCase;

// @codingStandardsIgnoreStart
class DestroyTest extends UnitTestCase
{
    public function testDestroy()
    {
        $url = 'admin.outbound-orders.destroy';
        $response = $this->adminSignIn()->delete(route($url, [
            'outbound_order' => 'asd'
        ]));
        $response->assertStatus(400);
        $response->assertJson(['message' => 'id 必须是个整数']);

        $response = $this->adminSignIn()->delete(route($url, [
            'outbound_order' => -123
        ]));
        $response->assertStatus(400);
        $response->assertJson(['message' => 'id 参数不合法。']);

        $order = factory(OutboundOrder::class)->create();
        $response = $this->adminSignIn()->delete(route($url, [
            'outbound_order' => $order->id
        ]));
        $response->assertOk();
    }
}
// @codingStandardsIgnoreEnd
