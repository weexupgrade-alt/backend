<?php

namespace Http\Controllers\Admin\ScatteredPutAwayController;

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
        $baseUrl = 'admin.scattered-put-away.index';

        foreach (GeneralParameterValidationParamsTest::validateWarehouseIdError() as $value => $message) {
            $response = $this->get(route($baseUrl, [
                'warehouseId' => $value
            ]));
            $response->assertStatus(400);
            $content = json_decode($response->content(), true);
            $this->assertEquals($message, $content['message']);
        }

        foreach (GeneralParameterValidationParamsTest::validateWarehouseIdSuccess() as $value) {
            $response = $this->get(route($baseUrl, [
                'warehouseId' => $value
            ]));
            $response->assertStatus(200);
        }
    }
}
