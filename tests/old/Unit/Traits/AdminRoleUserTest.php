<?php

namespace Tests\old\Unit\Traits;

use App\AdminRole;
use App\AdminUser;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Support\Facades\DB;
use Lauthz\Facades\Enforcer;
use Tests\old\FeatureTestCase;

class AdminRoleUserTest extends FeatureTestCase
{
    protected $roleId;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);

        $user = factory(User::class)
            ->make([
                'balance' => \random_int(100, 10000),
                'credit' => \random_int(100, 10000),
                'confirmed_clause' =>  true,
                'email_verify' => 1
            ]);
        $this->mockUserPanel($user->getAttributes());
        $this->roleId = 'r_' . AdminRole::query()->find(2)->id;

        // 给管理员 2 添加角色、权限
        Enforcer::addRoleForUser('2', $this->roleId);
        Enforcer::addPermissionForUser('manager', '2', 'admin.users.index', 'r.admin_rule.password_verify == 1', 'allow');
    }

    /**
     * 超级管理员 1 不赋予任何权限访问接口-成功
     * @test
     * @group unit/traits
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
     * @group unit/traits
     */
    public function testUnSuperAdminFail()
    {
        $adminUser = \factory(AdminUser::class)->create([
            'default_warehouse' => 1,
            'role_id' => 2,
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
     * @group unit/traits
     */
    public function testHasPermissionToSetWarehouseSuccess()
    {
        // 给角色添加权限
        Enforcer::addPermissionForUser($this->roleId, '2', 'admin.warehouse-address.set-default', 'r.admin_rule.password_verify == 1', 'allow');
        Enforcer::addPermissionForUser($this->roleId, '1', 'admin.warehouse-address.set-default', 'r.admin_rule.password_verify == 1', 'allow');
        Enforcer::addPermissionForUser($this->roleId, '1', 'admin.users.index', 'r.admin_rule.password_verify == 1', 'allow');

        $response = $this->adminSignIn(AdminUser::query()->find(2))->get(
            route('admin.users.index', [
                'warehouseId'       => 1
            ])
        );

        $response->assertStatus(200);
    }

    /**
     * 验证是否拥有切换仓库的权限 - 否
     * @test
     * @group unit/traits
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
     * @group unit/traits
     */
    public function testHasDenyPermissionDeniedSuccess()
    {
        // 给管理员 2 添加一条拒绝访问的策略
        Enforcer::removePolicy($this->roleId, '2', 'admin.users.index', 'r.admin_rule.password_verify == 1', 'allow');
        Enforcer::addPermissionForUser('2', '2', 'admin.users.index', 'r.admin_rule.password_verify == 1', 'deny');
        Enforcer::addPermissionForUser($this->roleId, '2', 'admin.users.index', 'r.admin_rule.password_verify == 1', 'allow');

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
     * @group unit/traits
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
                ],
                'warehousesToUpdate' => [2],
            ]
        );

        DB::enableQueryLog();
        $response = $this->adminSignIn($adminUser)->get(
            route('admin.users.index')
        );
        $response->assertStatus(200);

        // 断言查询条件是否追加成功
        $found = false;
        foreach (DB::getQueryLog() as $log) {
            if (
                isset($log['query'])
                && 'select count(*) as aggregate from "users" where exists (select * from "warehouse_users" where "users"."id" = "warehouse_users"."user_id" and "warehouse_id" = ? and "warehouse_users"."deleted_at" is null) and "username" = ? and "state" = ? and "created_at" between ? and ? and "users"."deleted_at" is null' == $log['query']
            ) {
                $found = true;
                break;
            }
        }

        $this->assertTrue($found);
    }

    /**
     * Guest 请求 - 失败
     * @test
     * @group unit/traits
     */
    public function testGuestRequestFail()
    {
        $response = $this->get(
            route('admin.users.index')
        );

        $response->assertStatus(302);
    }
}
