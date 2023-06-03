<?php

namespace Tests\Feature\Middleware;

use App\AdminRole;
use App\AdminUser;
use Database\Seeders\TestingSeeder;
use Lauthz\Facades\Enforcer;
use Tests\FeatureTestCase;

class AdminCasbinMiddlewareTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);

        // 给管理员 2 添加角色、权限
        Enforcer::addRoleForUser('2', 'manager');
        Enforcer::addPermissionForUser('manager', '2', 'admin.users.index', 'r.admin_rule.password_verify == 1', 'allow');
    }

    /**
     * 超级管理员 1 不赋予任何权限访问接口-成功
     * @test
     * @group feature/middleware
     */
    public function testSuperAdminSuccess()
    {
        $response = $this->adminSignIn(AdminUser::query()->find(1))->get(
            route('admin.users.index')
        );

        $response->assertStatus(200);
    }


    /**
     * 非超级管理员-不赋予任何权限访问接口-失败
     * @test
     * @group feature/middleware
     */
    public function testUnSuperAdminFail()
    {
        $adminUser = \factory(AdminUser::class)->create([
            'default_warehouse' => 1
        ]);

        $response = $this->adminSignIn($adminUser)->get(
            route('admin.users.index')
        );

        $response->assertStatus(422)->assertJson([
            'data' => [
                'redirect' => 'admin.dashboard',
                'err' => 'denied',
            ],
            'meta' => [],
            'message' => '无权限，操作被拒绝，请联系管理员。',
            'code' => 422
        ]);
    }

    /**
     * 验证是否拥有切换仓库的权限 - 是
     * @test
     * @group feature/middleware
     */
    public function testHasPermissionToSetWarehouseSuccess()
    {
        // 给角色添加权限
        Enforcer::addPermissionForUser('manager', '2', 'admin.warehouse-address.set-default', 'r.admin_rule.password_verify == 1', 'allow');

        $response = $this->adminSignIn(AdminUser::query()->find(2))->get(
            route('admin.users.index', [
                'warehouseId'       => 2
            ])
        );

        $response->assertStatus(200);
    }

    /**
     * 验证是否拥有切换仓库的权限 - 否
     * @test
     * @group feature/middleware
     */
    public function testHasPermissionToSetWarehouseFail()
    {
        $response = $this->adminSignIn(AdminUser::query()->find(2))->get(
            route('admin.users.index', [
                'warehouseId'       => 1
            ])
        );

        $response->assertStatus(422)->assertJson([
            'data' => [
                'redirect' => 'admin.dashboard',
                'err' => 'set-warehouse',
            ],
            'meta' => [],
            'message' => '无权限，操作被拒绝，请联系管理员。',
            'code' => 422
        ]);
    }

    /**
     * 同一个接口如果既有 allow 又有 deny 策略，则拒绝访问-成功
     * @test
     * @group feature/middleware
     */
    public function testHasDenyPermissionDeniedSuccess()
    {
        // 给管理员 2 添加一条拒绝访问的策略
        Enforcer::removePolicy('manager', '2', 'admin.users.index', 'r.admin_rule.password_verify == 1', 'allow');
        Enforcer::addPermissionForUser('2', '2', 'admin.users.index', 'r.admin_rule.password_verify == 1', 'deny');
        Enforcer::addPermissionForUser('manager', '2', 'admin.users.index', 'r.admin_rule.password_verify == 1', 'allow');

        $response = $this->adminSignIn(AdminUser::query()->find(2))->get(
            route('admin.users.index')
        );

        $response->assertStatus(422)->assertJson([
            'data' => [
                'redirect' => 'admin.dashboard',
                'err' => 'denied',
            ],
            'meta' => [],
            'message' => '无权限，操作被拒绝，请联系管理员。',
            'code' => 422
        ]);
    }

    /**
     * 根据权限配置的属性添加查询参数-成功
     * @test
     * @group feature/middleware
     */
    public function testAddQueryArrtibutesFromPermissionsSuccess()
    {
        $this->adminSignIn()->postJson(route('admin.admin-users.store'), [
            'username' => 'testadmin8',
            'name' => '测试管理员8',
            'password' => 'Test!234',
            'default_warehouse' => 2,
            'role_id' => AdminRole::query()->orderByDesc('id')->value('id')
        ]);

        $adminUser = AdminUser::query()->orderByDesc('id')->first();
        $this->adminSignIn()->patchJson(
            route(
                'admin.admin-users.sync-permissions',
                $adminUser->id
            ),
            [
                'permissions' => [
                    '2' => [
                        [
                            'group' => 'users',
                            'permission' => 'users',
                            'admin_attributes' => null,
                            'attributes' => null,
                            'ismenu' => true,
                            'children' => [
                                [
                                    'group' => 'users',
                                    'permission' => '1',
                                    'admin_attributes' => null,
                                    'attributes' => null,
                                    'ismenu' => true,
                                    'children' => [
                                        [
                                            'group' => 'users',
                                            'permission' => 'admin.users.index',
                                            'admin_attributes' => 'r.admin_rule.password_verify == 1',
                                            'attributes' => 'state=active&queryDateRange=2021-03-28 - 2023-06-10&username=test',
                                            'ismenu' => false
                                        ]
                                    ]
                                ]
                            ]
                        ]
                    ]
                ]
            ]
        );

        $response = $this->adminSignIn($adminUser)->get(
            route('admin.users.index')
        );
        $response->assertStatus(200);
    }

}
