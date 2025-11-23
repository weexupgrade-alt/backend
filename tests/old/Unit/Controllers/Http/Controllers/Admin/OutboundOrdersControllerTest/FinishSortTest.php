<?php

namespace OutboundOrdersControllerTest;

use App\OutboundOrder;
use Tests\old\Unit\UnitTestCase;

// @codingStandardsIgnoreStart
class FinishSortTest extends UnitTestCase
{
    public function testFinishSort()
    {
        $url = 'admin.outbound-orders.finishSort';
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

        $order = factory(OutboundOrder::class)->create();
        $order->order_type = 'customer_label';
        $order->state = 'sorting';
        $order->save();

        $response = $this->adminSignIn()->patch(route($url, [
            'id' => $order->id,
        ]));
        $response->assertOk();
    }
}
// @codingStandardsIgnoreEnd
