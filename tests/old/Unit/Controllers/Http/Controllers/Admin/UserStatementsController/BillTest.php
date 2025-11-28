<?php

namespace Http\Controllers\Admin\UserStatementsController;

use Tests\old\Unit\Services\GeneralParameterValidationParamsTest;
use Tests\old\Unit\UnitTestCase;

class BillTest extends UnitTestCase
{
    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testBill()
    {
        $this->adminSignIn();
        $baseUrl = 'admin.user-statements.bill';

        foreach (GeneralParameterValidationParamsTest::validateQueryUserIdError() as $value => $message) {
            $response = $this->get(route($baseUrl, [
                'user_id' => $value
            ]));
            $response->assertStatus(400);
            $content = json_decode($response->content(), true);
            $this->assertEquals($message, $content['message']);
        }

        foreach (GeneralParameterValidationParamsTest::validateRangeDateErrorCondition() as $value => $message) {
            $response = $this->get(route($baseUrl, [
                'queryDateRange' => $value
            ]));
            $response->assertStatus(400);
            $content = json_decode($response->content(), true);
            $this->assertEquals($message, $content['message']);
        }
    }
}
