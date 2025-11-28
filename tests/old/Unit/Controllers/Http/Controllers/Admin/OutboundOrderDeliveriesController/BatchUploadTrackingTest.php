<?php

namespace OutboundOrderDeliveriesController;

use App\OutboundOrder;
use Tests\old\Unit\UnitTestCase;

// @codingStandardsIgnoreStart
class BatchUploadTrackingTest extends UnitTestCase
{
    public function testBatchUploadTracking()
    {
        $url = 'admin.outbound-order-deliveries.batch-upload-tracking';
        $order = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_TRANSFER,
        ]);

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

        $response = $this->adminSignIn()->patch(route($url, [
            'id' => 1,
        ]));
        $response->assertStatus(400);
        $this->assertEquals("找不到订单", $response->json('message'));

        $response = $this->adminSignIn()->patch(route($url, [
            'id' => $order->id,
        ]));
        $response->assertStatus(400);
        $this->assertEquals("Trackings不可留空", $response->json('message'));

        $response = $this->adminSignIn()->patch(route($url, [
            'id' => $order->id,
        ]), [
            'tracking_numbers' => '&*^*&@'
        ]);
        $response->assertStatus(400);
        $this->assertEquals("跟踪号只能是数字或字母的组合", $response->json('message'));

        $response = $this->adminSignIn()->patch(route($url, [
            'id' => $order->id,
        ]), [
            'tracking_numbers' => '123456'
        ]);
        $response->assertStatus(200);
    }
}
// @codingStandardsIgnoreEnd
