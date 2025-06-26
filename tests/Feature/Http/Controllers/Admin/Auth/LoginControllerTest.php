<?php

namespace Tests\Feature\Http\Controllers\Admin\Auth;

use App\AdminUser;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/Auth/LoginController.php
 */
class LoginControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;


    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    public function testAdminLogin()
    {
        $name = 'testAdmin';
        $pass = $this->faker->word();
        factory(AdminUser::class)->create([
            'username' => $name,
            'password' => bcrypt($pass),
            'name' => $this->faker->name,
            'role_id' => 1
        ]);

        // 登录失败
        $this->postJson(
            route('admin.login'),
            ['username' => $name,'password' => '123'],
        )->assertStatus(401);

        // APP 登录
        $resp = $this->postJson(
            route('admin.login'),
            ['username' => $name,'password' => $pass],
            ['Zipto-Source' => 'PDA']
        )->assertOk()->json();
        $this->assertLessThanOrEqual(now()->addMinutes(30)->timestamp, $resp['expires_in']);
    }

    public function testLoginAsUser()
    {
        $bodyList = array(
            0 =>
                array(),
        );
        $this->mockUserPanel([
            'id' => 80000,
            'username' => 'test_user',
            'name' => 'test_user',
            'email' => 'test_user@gmail.com',
            'balance' => 0,
            'credit' => 0,
        ]);
        foreach ($bodyList as $body) {
            /**
             * url = /admin/users/82837/login
             * method = GET
             * body = [[]]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/users/80000/login', $body);
            $response->assertStatus(200);
        }
    }

    public function testMe()
    {
        $bodyList = array(
            0 =>
                array(),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/me
             * method = GET
             * body = [[]]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/me', $body);
            $response->assertStatus(200);
        }
    }

    public function testLoginAsOtherAdmin()
    {
        $adminUser = AdminUser::query()->find(2);
        $response = $this->adminSignIn()->json('GET', route('admin.admin-users.login', 2));
        $response->assertStatus(200);

        // 非超级管理员被拒绝
        $response = $this->adminSignIn($adminUser)->json('GET', route('admin.admin-users.login', 1));
        $response->assertStatus(422);

        // 不存在的管理员
        $response = $this->adminSignIn()->json('GET', route('admin.admin-users.login', 1000000));
        $response->assertExactJson([
            // @codingStandardsIgnoreLine
            'message' => '管理员不存在',
            'code' => 400
        ]);
    }
}
