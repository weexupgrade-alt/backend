<?php

namespace Http\Controllers\Admin\DirectOrdersControllerTest;

use Tests\Unit\UnitTestCase;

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
        $baseUrl = 'admin.direct-orders.show';
        $url = route($baseUrl, [
            'direct_order' => 'zxc'
        ]);
        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 必须是个整数', $content['message']);

        $url = route($baseUrl, [
            'direct_order' => 1,
        ]);
        $this->get($url)->assertStatus(200);
    }
}
