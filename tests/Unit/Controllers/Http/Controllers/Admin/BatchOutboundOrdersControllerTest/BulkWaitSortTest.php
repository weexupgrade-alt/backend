<?php

namespace Http\Controllers\Admin\BatchOutboundOrdersControllerTest;

use Tests\Unit\Services\GeneralParameterValidationParamsTest;
use Tests\Unit\UnitTestCase;

class BulkWaitSortTest extends UnitTestCase
{
    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testBulkSort()
    {
        $this->adminSignIn();
        $baseUrl = 'admin.batch-outbound-orders.wait-sort';

        $response = $this->get(route($baseUrl));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('type 字段必须填写', $content['message']);

        $response = $this->get(route($baseUrl, [
            'type' => 'zpc'
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('类型错误,请传入 customer_label 或 bill_to_third', $content['message']);

        $response = $this->get(route($baseUrl, [
            'type' => 'zpc'
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('类型错误,请传入 customer_label 或 bill_to_third', $content['message']);

        // 验证 QueryUserId
        foreach (GeneralParameterValidationParamsTest::validateQueryUserIdError() as $value => $message) {
            $response = $this->get(route($baseUrl, [
                'queryUserId' => $value
            ]));
            $response->assertStatus(400);
            $content = json_decode($response->content(), true);
            $this->assertEquals($message, $content['message']);
        }
        foreach (GeneralParameterValidationParamsTest::validateQueryUserIdSuccess() as $value) {
            $response = $this->get(route($baseUrl, [
                'queryUserId' => $value,
                'type' => 'customer_label'
            ]));
            $response->assertStatus(200);
        }

        // 验证 WarehouseId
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
                'warehouseId' => $value,
                'orderType' => 'customer_label'
            ]));
            $response->assertStatus(200);
        }
    }
}
