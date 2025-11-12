<?php

namespace Tests\Commands\Manuals\Permissions;

use App\AdminRole;
use Database\Seeders\TestingSeeder;
use Tests\old\FeatureTestCase;

class CopyAllRolesOneWarehousePermissionsToAnotherOneTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');
        $this->seed(TestingSeeder::class);
    }

    /**
     * 给管理员添加权限 - 成功
     * @test
     * @group feature/commands
     */
    public function testCopyAllRolesOneWarehousePermissionsToAnotherOneSuccess()
    {
        $updateFormdata = [
            'name'        => '测试管理员角色3',
            'role_permissions' => [
                '1' => [
                    [
                        'deleted' => true,
                        'group' => 'tools',
                        'permission' => 'tools',
                        'admin_attributes' => null,
                        'attributes' => null,
                        'ismenu' => true,
                        'children' => [
                            [
                                'group' => 'tools',
                                'permission' => 'warehouse-address-set-default',
                                'admin_attributes' => null,
                                'attributes' => null,
                                'ismenu' => true,
                                'children' => [
                                    [
                                        'group' => 'tools',
                                        'permission' => 'admin.warehouse-address.set-default',
                                        'admin_attributes' => 'r.admin_rule.password_verify == 1',
                                        'attributes' => null,
                                        'ismenu' => false,
                                    ]
                                ]
                            ]
                        ]
                    ],
                    [
                        'group' => 'users',
                        'permission' => 'users',
                        'admin_attributes' => null,
                        'attributes' => null,
                        'ismenu' => true,
                        'children' => [
                            [
                                'group' => 'users',
                                'permission' => 'users-index',
                                'admin_attributes' => null,
                                'attributes' => null,
                                'ismenu' => true,
                                'children' => [
                                    [
                                        'group' => 'users',
                                        'permission' => 'admin.users.index',
                                        'admin_attributes' => 'r.admin_rule.password_verify == 1',
                                        'attributes' => null,
                                        'ismenu' => false,
                                    ],
                                    [
                                        'group' => 'users',
                                        'permission' => 'admin.users.show',
                                        'admin_attributes' => 'r.admin_rule.password_verify == 1',
                                        'attributes' => null,
                                        'ismenu' => false,
                                    ]
                                ]
                            ]
                        ]
                    ]
                ]
            ]
        ];

        $roles = AdminRole::all();
        foreach ($roles as $role) {
            $roleId = $role->id;

            $updateFormdata['name'] = '测试管理员' . $roleId;

            $response = $this->adminSignIn()->patchJson(
                route(
                    'admin.admin-roles.update',
                    $roleId
                ),
                $updateFormdata
            );
            $response->assertStatus(200);

            $role->refresh();
            // 仓库 2 权限为空
            $this->assertTrue(!isset($role->role_permissions[2]));
        }

        // 复制仓库 1 的权限到仓库 2
        $this->artisan('manuals:permissions:copy-all-roles-one-warehouse-permissions-to-another-one --fromWarehouse=1 --toWarehouse=2')->assertSuccessful();

        // 给管理员添加权限 - 保存数据
        $this->artisan('manuals:permissions:copy-all-roles-one-warehouse-permissions-to-another-one --fromWarehouse=1 --toWarehouse=2 --save=1')->assertSuccessful();

        // 断言所有角色仓库 2 权限复制成功
        foreach ($roles as $role) {
            $role->refresh();
            $rolePermissions = json_decode(json_encode($role->role_permissions), true);
            $this->assertTrue(isset($rolePermissions[2]));
            $this->assertSame($rolePermissions[1], $rolePermissions[2]);
        }
    }
}
