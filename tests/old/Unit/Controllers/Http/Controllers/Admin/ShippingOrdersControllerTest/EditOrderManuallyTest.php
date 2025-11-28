<?php

namespace Http\Controllers\Admin\ShippingOrdersControllerTest;

use Tests\old\Unit\UnitTestCase;

class EditOrderManuallyTest extends UnitTestCase
{
    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function editOrdermanuallyTest()
    {
        $this->adminSignIn();

        $baseUrl = 'admin.shipping-orders.edit-order-manually';
        $url = route($baseUrl, [
           'id' => 'asd',
        ]);
        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 必须是个整数', $content['message']);

        $url = route($baseUrl, [
            'id' => 1,
            'orderType' => 'zxc',
        ]);
        $response = $this->get($url);
        $response->assertStatus(200);
    }
}
