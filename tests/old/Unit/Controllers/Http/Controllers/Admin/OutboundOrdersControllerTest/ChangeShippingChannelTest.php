<?php

namespace Http\Controllers\Admin\OutboundOrdersControllerTest;

use Tests\old\Unit\UnitTestCase;

class ChangeShippingChannelTest extends UnitTestCase
{
    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testChangeShippingChannel()
    {
        $this->adminSignIn();

        $baseUrl = 'admin.outbound-orders.change-shipping-channel';
        $url = route($baseUrl);
        $response = $this->get($url);
        $response->assertStatus(200);
    }
}
