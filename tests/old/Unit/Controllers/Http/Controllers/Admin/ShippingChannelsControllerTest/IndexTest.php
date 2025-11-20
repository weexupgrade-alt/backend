<?php

namespace Http\Controllers\Admin\ShippingChannelsControllerTest;

use Tests\old\Unit\UnitTestCase;

class IndexTest extends UnitTestCase
{
    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testIndex()
    {
        $this->adminSignIn();
        $baseUrl = 'admin.shipping-channels.all';

        $response = $this->get(route($baseUrl, [
            'warehouse_id' => 'zxczxczx'
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('warehouse id 必须是个整数', $content['message']);

        $response = $this->get(route($baseUrl));
        $response->assertStatus(200);
    }
}
