<?php

namespace Http\Controllers\Admin\AdminUserControllerTest;

use Illuminate\Support\Facades\DB;
use Tests\Unit\UnitTestCase;

class AssignedUsersTest extends UnitTestCase
{
    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testAssignedUsers()
    {
        $this->adminSignIn();
        $baseUrl = 'admin.admin-users.assigned-users';

        $response = $this->get(route($baseUrl, [
            'id' => 1
        ]));
        $response->assertOk();

        $response = $this->get(route($baseUrl, [
            'id' => 'asd'
        ]));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 必须是个整数', $content['message']);
    }
}
