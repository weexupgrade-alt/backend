<?php

namespace OutboundOrdersControllerTest;

use App\BulkOutboundOrder;
use Tests\Unit\UnitTestCase;

class SubBoxTest extends UnitTestCase
{
    public function testSubBox()
    {
        $url = 'admin.outbound-orders.subBox';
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
        $order->state = BulkOutboundOrder::STATE_WAITING_FOR_SUB_BOX;
        $order->save();

        $response = $this->adminSignIn()->post(route($url, [
            'id' => $order->id
        ]));
        $response->assertStatus(422);
        $this->assertEquals("库存不足，订单锁定库存失败", $response->json('message'));
    }
}
