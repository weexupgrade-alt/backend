<?php

namespace Http\Controllers\Admin\ReturnOrdersControllerTest;

use Tests\old\Unit\UnitTestCase;

class PutAwayTest extends UnitTestCase
{
    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testPutAway()
    {
        $this->adminSignIn();

        $baseUrl = 'admin.return-orders.put-away';
        $url = route($baseUrl);
        $response = $this->get($url);
        $response->assertStatus(400);
    }
}
