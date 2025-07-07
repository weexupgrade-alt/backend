<?php

namespace OutboundOrdersControllerTest;

use App\BulkOutboundOrder;
use App\OrderAddress;
use App\OutboundOrder;
use Tests\Unit\UnitTestCase;

// @codingStandardsIgnoreStart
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

        $order = factory(BulkOutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL,
        ]);

        factory(OrderAddress::class)->create([
            'orderable_id' =>  $order->id,
            'orderable_type' => OutboundOrder::class
        ]);

        $response = $this->adminSignIn()->post(route($url, [
            'id' => $order->id
        ]));
        $response->assertStatus(422);
        $this->assertEquals('服务不可用，请联系物流渠道', $response->json('message'));
    }
}

// @codingStandardsIgnoreEnd