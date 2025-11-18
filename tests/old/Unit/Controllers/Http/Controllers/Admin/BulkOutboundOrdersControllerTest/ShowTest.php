<?php

namespace Http\Controllers\Admin\BulkOutboundOrdersControllerTest;

use Tests\old\Unit\Services\GeneralParameterValidationParamsTest;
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

        foreach (GeneralParameterValidationParamsTest::validateSnowflakeIdError() as $value => $message) {
            $response = $this->get(route($baseUrl, [
                'outbound_order' => $value
            ]));
            $response->assertStatus(400);
            $content = json_decode($response->content(), true);
            $this->assertEquals('id' . $message, $content['message']);
        }

        $response = $this->get(route($baseUrl, [
            'outbound_order' => '1'
        ]));
        $response->assertStatus(422);

        $content = json_decode($response->content(), true);
        $this->assertEquals('未找到订单记录', $content['message']);
    }
}
