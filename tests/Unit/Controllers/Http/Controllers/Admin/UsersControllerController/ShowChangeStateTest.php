<?php

namespace Http\Controllers\Admin\UsersControllerController;

use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\Traits\SignIn;
use Tests\Unit\UnitTestCase;

class ShowChangeStateTest extends UnitTestCase
{
    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testShowChangeStateTest()
    {
        $this->adminSignIn();
        $baseUrl = 'admin.users.show-change-state';

        $url = route($baseUrl, [
            'id' => 'asd',
        ]);
        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 必须是个整数', $content['message']);

        $url = route($baseUrl, [
            'id' => '1',
        ]);
        $response = $this->get($url);
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 的最小长度为 80000 位', $content['message']);
    }
}
