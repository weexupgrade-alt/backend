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
        $baseUrl = 'admin.bulk-outbound-orders.show';

        foreach (GeneralParameterValidationParamsTest::validateSnowflakeIdError() as $value => $message) {
            $response = $this->get(route($baseUrl, [
                'bulk_outbound_order' => $value
            ]));
            $response->assertStatus(400);
            $content = json_decode($response->content(), true);
            $this->assertEquals('id' . $message, $content['message']);
        }

        $response = $this->get(route($baseUrl, [
            'bulk_outbound_order' => '1'
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('对应订单不存在', $content['message']);
    }
}
