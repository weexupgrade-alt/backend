<?php

namespace Http\Controllers\Admin\AdminUserControllerTest;

use Tests\old\Unit\UnitTestCase;

class EditTest extends UnitTestCase
{
    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testEdit()
    {
        $this->adminSignIn();
        $baseUrl = 'admin.admin-users.edit';

        $response = $this->get(route($baseUrl, [
            'admin_user' => 'asd',
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 必须是个整数', $content['message']);

        $response = $this->get(route($baseUrl, [
            'admin_user' => 0,
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 的最小长度为 1 位', $content['message']);

        $response = $this->get(route($baseUrl, [
            'admin_user' => 100,
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('对应管理员不存在', $content['message']);

        $this->get(route($baseUrl, [
            'admin_user' => 1,
        ]))->assertOk();
    }
}
