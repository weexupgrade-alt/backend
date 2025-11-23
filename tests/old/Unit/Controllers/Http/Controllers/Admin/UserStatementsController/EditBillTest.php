<?php

namespace Http\Controllers\Admin\UserStatementsController;

use Tests\old\Unit\UnitTestCase;

class EditBillTest extends UnitTestCase
{
    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testEditBill()
    {
        $this->adminSignIn();
        $baseUrl = 'admin.user-statements.bill-edit';

        $response = $this->get(route($baseUrl, [
            'id' => 'asd'
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 必须是个整数', $content['message']);
    }
}
