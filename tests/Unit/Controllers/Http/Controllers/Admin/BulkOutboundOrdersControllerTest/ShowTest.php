<?php

namespace Http\Controllers\Admin\BulkOutboundOrdersControllerTest;

use App\BulkOutboundOrder;
use Tests\Unit\Services\GeneralParameterValidationParamsTest;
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
        $this->assertEquals('Order not found.', $content['message']);
    }
}
