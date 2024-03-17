<?php

namespace Http\Controllers\Admin\OutboundOrdersControllerTest;

use App\OutboundOrder;
use Tests\Unit\UnitTestCase;

class EditTest extends UnitTestCase
{
    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testEdit()
    {
        $this->adminSignIn();

        $baseUrl = 'admin.outbound-orders.edit';
        $url = route($baseUrl, [
            'outbound_order' => 'zxc'
        ]);

        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 必须是个整数', $content['message']);

        $order = factory(OutboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        $url = route($baseUrl, [
            'outbound_order' => $order->id,
        ]);
        $this->get($url)->assertStatus(200);
    }
}
