<?php

namespace Http\Controllers\Admin\AdminRolesControllerTest;

use App\AdminRole;
use Tests\old\Unit\UnitTestCase;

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
        $baseUrl = 'admin.admin-roles.show';

        $response = $this->get(route($baseUrl, [
            'admin_role' => 'asd',
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 必须是个整数', $content['message']);

        $response = $this->get(route($baseUrl, [
            'admin_role' => 0,
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 的最小长度为 1 位', $content['message']);

        $response = $this->get(route($baseUrl, [
            'admin_role' => 999999,
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('对应权限规则不存在', $content['message']);

        $this->get(route($baseUrl, [
            'admin_role' => AdminRole::query()->get()->pluck('id')->toArray()[0],
        ]))->assertOk();
    }
}
