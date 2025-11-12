<?php

namespace Http\Controllers\Admin\BulkOutboundOrdersControllerTest;

use Tests\old\Unit\Services\GeneralParameterValidationParamsTest;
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
        $baseUrl = 'admin.outbound-orders.index';

        foreach (GeneralParameterValidationParamsTest::validateIntegerArrayError() as $value => $message) {
            $response = $this->get(route($baseUrl, [
                'ids' => $value
            ]));
            $response->assertStatus(400);
            $content = json_decode($response->content(), true);
            $this->assertEquals('ids' . $message, $content['message']);
        }

        foreach (GeneralParameterValidationParamsTest::validateIntegerArraySuccess() as $validateIntegerArraySuccess) {
            $response = $this->get(route($baseUrl, [
                'ids' => $validateIntegerArraySuccess
            ]));
            $response->assertStatus(200);
        }

        foreach (GeneralParameterValidationParamsTest::validateRangeDateErrorCondition() as $value => $message) {
            $response = $this->get(route($baseUrl, [
                'queryDateRange' => $value
            ]));
            $response->assertStatus(400);
            $content = json_decode($response->content(), true);
            $this->assertEquals($message, $content['message']);
        }

        $response = $this->get(route($baseUrl, [
            'exportExcel' => 'asd'
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('选定的 export excel 是无效的', $content['message']);

        $response = $this->get(route($baseUrl, [
            'is_printed' => 'asd'
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('选定的 is printed 是无效的', $content['message']);

        foreach (GeneralParameterValidationParamsTest::validateWarehouseIdError() as $value => $message) {
            $response = $this->get(route($baseUrl, [
                'warehouseId' => $value
            ]));
            $response->assertStatus(400);
            $content = json_decode($response->content(), true);
            $this->assertEquals($message, $content['message']);
        }
    }
}
