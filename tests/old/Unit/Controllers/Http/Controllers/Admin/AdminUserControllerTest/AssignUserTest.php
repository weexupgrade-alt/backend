<?php

namespace Http\Controllers\Admin\AdminUserControllerTest;

use Tests\old\Unit\UnitTestCase;

class AssignUserTest extends UnitTestCase
{
    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testAssignUser()
    {
        $this->adminSignIn();
        $baseUrl = 'admin.admin-users.assign-user';

        $response = $this->put(route($baseUrl, [
            'id' => 'asd',
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 必须是个整数', $content['message']);

        $response = $this->put(route($baseUrl, [
            'id' => 0,
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 的最小长度为 1 位', $content['message']);

        $response = $this->put(route($baseUrl, [
            'id' => 100,
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('对应管理员不存在', $content['message']);

        $this->put(route($baseUrl, [
            'id' => 1,
        ]))->assertOk();
    }
}
