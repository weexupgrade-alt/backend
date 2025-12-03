<?php

namespace Tests\old\Unit\Models;

use App\AdminRole;
use App\AdminUser;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Auth;
use Tests\old\FeatureTestCase;

class AdminUserTest extends FeatureTestCase
{
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    public function testOwnPermissionsSuccess()
    {
        $adminRole = AdminRole::query()->orderByDesc('id')->first();
        $this->adminSignIn()->postJson(route('admin.admin-users.store'), [
            'username' => 'testadmin8',
            'name' => '测试管理员8',
            'password' => 'Test!234',
            'default_warehouse' => 2,
            'role_id' => $adminRole->id
        ]);

        $adminUser = AdminUser::query()->orderByDesc('id')->first();

        $response = $this->adminSignIn()->patchJson(
            route(
                'admin.admin-users.sync-permissions',
                $adminUser->id
            ),
            [
                'permissions' => [
                    '1' => [
                        [
                            'group' => 'tools',
                            'permission' => 'tools',
                            'admin_attributes' => null,
                            'attributes' => null,
                            'ismenu' => true,
                            'children' => [
                                [
                                    'group' => 'tools',
                                    'permission' => '0',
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
                        ]
                    ],
                    '2' => [
                        [
                            'group' => 'tools',
                            'permission' => 'tools',
                            'admin_attributes' => null,
                            'attributes' => null,
                            'ismenu' => true,
                            'children' => [
                                [
                                    'group' => 'tools',
                                    'permission' => '0',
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
                                ],
                                [
                                    'group' => 'tools',
                                    'permission' => '1',
                                    'admin_attributes' => null,
                                    'attributes' => null,
                                    'ismenu' => true,
                                    'children' => [
                                        [
                                            'group' => 'tools',
                                            'permission' => 'admin.manifests.create',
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
            ]
        );
        $response->assertStatus(200);

        $response = $this->adminSignIn()->patchJson(
            route(
                'admin.admin-roles.update',
                $adminRole->id
            ),
            [
                'name'        => '测试管理员角色8',
                'role_permissions' => [
                    '2' => [
                        [
                            'group' => 'tools',
                            'permission' => 'tools',
                            'admin_attributes' => null,
                            'attributes' => null,
                            'ismenu' => true,
                            'children' => [
                                [
                                    'group' => 'tools',
                                    'permission' => '9',
                                    'admin_attributes' => null,
                                    'attributes' => null,
                                    'ismenu' => true,
                                    'children' => [
                                        [
                                            'group' => 'tools',
                                            'permission' => 'admin.packing-materials.destroy',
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
            ]
        );
        $response->assertStatus(200);

        // 登录管理员用户
        Auth::guard('admin')->login($adminUser);
        $warehouse = Warehouse::query()->find(2);
        $permissions = AdminUser::ownPermissions($warehouse);

        $this->assertTrue(in_array('admin.warehouse-address.set-default', $permissions));
        $this->assertTrue(in_array('admin.manifests.create', $permissions));
        $this->assertTrue(in_array('admin.packing-materials.destroy', $permissions));
    }
}
