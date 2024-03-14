<?php

namespace Http\Controllers\Admin\ScanOrderController;

use Tests\Unit\Services\GeneralParameterValidationParamsTest;
use Tests\Unit\UnitTestCase;

class UnchargedOrdersTest extends UnitTestCase
{
    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testUnchargedOrders()
    {
        $this->adminSignIn();
        $baseUrl = 'admin.scan-order.uncharged';

        foreach (GeneralParameterValidationParamsTest::validateWarehouseIdError() as $value => $message) {
            $response = $this->get(route($baseUrl, [
                'warehouseId' => $value
            ]));
            $response->assertStatus(400);
            $content = json_decode($response->content(), true);
            $this->assertEquals($message, $content['message']);
        }

        foreach (GeneralParameterValidationParamsTest::validateQueryUserIdError() as $value => $message) {
            $response = $this->get(route($baseUrl, [
                'queryUserId' => $value
            ]));
            $response->assertStatus(400);
            $content = json_decode($response->content(), true);
            $this->assertEquals($message, $content['message']);
        }
    }
}
