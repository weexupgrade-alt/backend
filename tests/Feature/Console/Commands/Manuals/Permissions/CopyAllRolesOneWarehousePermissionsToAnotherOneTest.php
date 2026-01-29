<?php

namespace Tests\Feature\Console\Commands\Manuals\Permissions;

use App\AdminRole;
use Tests\FeatureTestCase;

class CopyAllRolesOneWarehousePermissionsToAnotherOneTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
    }

    /**
     * 给管理员添加权限 - 成功
     * @test
     * @group feature/commands
     */
    public function testHandleWhenCopyAllRolesOneWarehousePermissionsToAnotherOneSuccess()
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
        $firstRoleId = $roles[0]->id;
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
        $this->artisan('manuals:permissions:copy-one-warehouse-permissions-to-another-one --fromWarehouse=1 --toWarehouse=2 --adminRoleId=' . $firstRoleId)->assertSuccessful();

        // 指定角色 - 保存数据
        $this->artisan('manuals:permissions:copy-one-warehouse-permissions-to-another-one --fromWarehouse=1 --toWarehouse=2 --adminRoleId=' . $firstRoleId . ' --save=1')->assertSuccessful();

        // 断言指定角色仓库 2 权限复制成功
        foreach ($roles as $role) {
            $role->refresh();
            if ($firstRoleId == $role->id) {
                $rolePermissions = json_decode(json_encode($role->role_permissions), true);
                $this->assertTrue(isset($rolePermissions[2]));
                $this->assertSame($rolePermissions[1], $rolePermissions[2]);
            } else {
                $this->assertTrue(!isset($role->role_permissions[2]));
            }
        }

        // 所有角色 - 保存数据
        $this->artisan('manuals:permissions:copy-one-warehouse-permissions-to-another-one --fromWarehouse=1 --toWarehouse=2 --save=1')->assertSuccessful();

        // 断言所有角色仓库 2 权限复制成功
        foreach ($roles as $role) {
            $role->refresh();
            $rolePermissions = json_decode(json_encode($role->role_permissions), true);
            $this->assertTrue(isset($rolePermissions[2]));
            $this->assertSame($rolePermissions[1], $rolePermissions[2]);
        }
    }
}
