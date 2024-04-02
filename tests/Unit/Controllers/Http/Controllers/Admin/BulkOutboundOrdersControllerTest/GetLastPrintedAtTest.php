<?php

namespace Http\Controllers\Admin\BulkOutboundOrdersControllerTest;

use Tests\Unit\Services\GeneralParameterValidationParamsTest;
use Tests\Unit\UnitTestCase;

class GetLastPrintedAtTest extends UnitTestCase
{
    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testGetLastPrintedAt()
    {
        $this->adminSignIn();
        $baseUrl = 'admin.bulk-outbound-orders.last-printed-at';

        foreach (GeneralParameterValidationParamsTest::validateIntegerArrayError() as $value => $message) {
            $response = $this->get(route($baseUrl, [
                'ids' => $value,
            ]));
            $response->assertStatus(400);
            $content = json_decode($response->content(), true);
            $this->assertEquals('ids' . $message, $content['message']);
        }

        foreach (GeneralParameterValidationParamsTest::validateIntegerArraySuccess() as $value) {
            $response = $this->get(route($baseUrl, [
                'ids' => $value,
            ]));
            $response->assertStatus(200);
        }
    }
}
