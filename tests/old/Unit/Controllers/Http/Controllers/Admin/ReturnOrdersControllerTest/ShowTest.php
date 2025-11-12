<?php

namespace Http\Controllers\Admin\ReturnOrdersControllerTest;

use App\OrderAddress;
use App\ReturnOrder;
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

        $baseUrl = 'admin.return-orders.show';
        $url = route($baseUrl, [
            'return_order' => 'zxc'
        ]);
        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 必须是个整数', $content['message']);// @codingStandardsIgnoreLine

        $order = factory(ReturnOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => ReturnOrder::class
        ]);
        $url = route($baseUrl, [
            'return_order' => $order->id
        ]);
        $response = $this->get($url);
        $response->assertOk();
    }
}
