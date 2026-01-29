<?php

namespace Http\Controllers\Admin\OutboundOrdersControllerTest;

use App\OrderAddress;
use App\OutboundOrder;
use Tests\old\Unit\UnitTestCase;

class ShowTest extends UnitTestCase
{
    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testShow()
    {
        $this->adminSignIn();

        $baseUrl = 'admin.outbound-orders.show';
        $url = route($baseUrl, [
            'outbound_order' => 'zxc'
        ]);

        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 必须是个整数', $content['message']); // @codingStandardsIgnoreLine

        $order = factory(OutboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id,
        ]);
        $url = route($baseUrl, [
            'outbound_order' => $order->id,
        ]);
        $this->get($url)->assertStatus(200);
    }
}
