<?php

namespace OutboundOrdersControllerTest;

use App\BulkOutboundOrder;
use App\OutboundOrder;
use Tests\Unit\UnitTestCase;

class GetLabelTest extends UnitTestCase
{
    public function testGetLabel()
    {
        $url = 'admin.outbound-orders.get-label';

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

        $order = factory(BulkOutboundOrder::class)->create();
        $response = $this->adminSignIn()->post(route($url, [
            'id' => $order->id
        ]));
        $response->assertStatus(200);
    }
}
