<?php

namespace OutboundOrdersControllerTest;

use App\OutboundOrder;
use Tests\old\Unit\UnitTestCase;

// @codingStandardsIgnoreStart
class GetLabelsTest extends UnitTestCase
{
    public function testGetLabels()
    {
        $url = 'admin.outbound-orders.get-labels';
        $response = $this->adminSignIn()->get(route($url, [
            'id' => 'asd'
        ]));
        $response->assertStatus(400);
        $this->assertEquals("id 必须是个整数", $response->json('message'));

        $response = $this->adminSignIn()->get(route($url, [
            'id' => -1
        ]));
        $response->assertStatus(400);
        $this->assertEquals('id 参数不合法。', $response->json('message'));

        $order = factory(OutboundOrder::class)->create([
            'order_type' => $this->faker->randomElement([OutboundOrder::TYPE_BILL_TO_THIRD, OutboundOrder::TYPE_CUSTOMER_LABEL])
        ]);

        $response = $this->adminSignIn()->get(route($url, [
            'id' => $order->id
        ]));
        $response->assertStatus(422);
        $this->assertEquals('no labels found', $response->json('message'));
    }
}
// @codingStandardsIgnoreEnd
