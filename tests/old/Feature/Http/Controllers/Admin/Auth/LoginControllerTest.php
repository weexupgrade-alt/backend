<?php

namespace Tests\Feature\Http\Controllers\Admin\Auth;

use App\AdminUser;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\FeatureTestCase;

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
        $menuData = config('admin_menues');
        $menuKeys = [];

        foreach ($menuData as $key => $menu) {
            // 仅处理包含 children 的菜单项
            if (isset($menu['key'], $menu['children']) && is_array($menu['children'])) {
                $childKeys = array_column($menu['children'], 'key');
                $menuKeys[$menu['key']] = $childKeys;

                // 模拟 children 为空的情况
                if ('storage-management' == $menu['key']) {
                    $menuKeys[$menu['key']] = [];
                }
            }
        }

        $adminUser = AdminUser::find(1);
        $adminUser->role->menu_keys = $menuKeys;
        $adminUser->role->save();

        $response = $this->adminSignIn()->json('GET', 'admin/me');
        $response->assertStatus(200);
        $response->assertSee('menuData');
        $response->assertSee('truck-service');
        $response->assertSee('robot-management');
        $response->assertSee('new-sorting-outbound');
        $response->assertDontSee('storage-management');

        // 关闭仓库部分功能
        $warehouse = Warehouse::query()->find(1);
        $warehouse->has_hybrid_picking = false;
        $warehouse->has_robot_service = false;
        $warehouse->has_truck_service = false;
        $warehouse->save();

        // 切换英文
        app()->setLocale('en_US');
        $response = $this->adminSignIn()->json('GET', 'admin/me');
        $response->assertStatus(200);
        $response->assertSee('menuData');
        $response->assertDontSee('truck-service');
        $response->assertDontSee('robot-management');
        $response->assertDontSee('new-sorting-outbound');
        $response->assertDontSee('storage-management');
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
