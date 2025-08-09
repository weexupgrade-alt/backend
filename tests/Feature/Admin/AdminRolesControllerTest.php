<?php

namespace Tests\Feature\Admin;

use App\AdminRole;
use App\AdminRolePermission;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Lauthz\Models\Rule;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;

// @codingStandardsIgnoreStart
class AdminRolesControllerTest extends FeatureTestCase
{
    use SignIn;
    use WithFaker;

    private $formData;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);

        $this->formData = [
            'name'        => '测试管理员角色3',
            'permissions' =>                 [
                'IL1' => [
                    'users' => [
                        'admin.users.full-access',
                        'admin.users.index,admin.users.show',
                        'admin.users.edit,admin.users.update',
                        'admin.users.change-state,admin.users.show-change-state',
                        'admin.users.showDiscounts,admin.users.saveDiscounts',
                        'admin.users.reviewDiscounts',
                        'admin.users.login'
                    ]
                ]
            ],
            'role_permissions' => [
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
        ];
    }

    /**
     * 管理员角色 - 创建 - 成功
     * @test
     * @group feature/admin
     */
    public function testAdminRoleStoreSuccess()
    {
        $response = $this->adminSignIn()->postJson(route('admin.admin-roles.store'), $this->formData);

        $response->assertStatus(200);

        $roleId = AdminRole::query()->orderByDesc('id')->value('id');

        foreach ($this->formData['role_permissions'] as $warehouseId => $groups) {
            if ('2' == $warehouseId) {
                // 验证实际权限数量
                $this->assertEquals(2, AdminRolePermission::query()
                ->where([
                    'role_id' => $roleId,
                    'warehouse_id' => $warehouseId,
                    'group' => 'tools',
                    'ismenu' => false,
                ])
                ->count());

                // 验证策略数量
                $this->assertEquals(2, Rule::query()
                ->where([
                    'ptype' => 'p',
                    'v0'    => 'r_' . $roleId,
                    'v1'    => $warehouseId,
                ])
                ->count());

                // 验证父级节点数量
                $this->assertEquals(3, AdminRolePermission::query()
                ->where([
                    'role_id' => $roleId,
                    'warehouse_id' => $warehouseId,
                    'group' => 'tools',
                    'ismenu' => true,
                ])
                ->count());
            }

            if ('1' == $warehouseId) {
                // 验证实际权限数量
                $this->assertEquals(1, AdminRolePermission::query()
                ->where([
                    'role_id' => $roleId,
                    'warehouse_id' => $warehouseId,
                    'group' => 'tools',
                    'ismenu' => false,
                ])
                ->count());

                // 验证策略数量
                $this->assertEquals(1, Rule::query()
                ->where([
                    'ptype' => 'p',
                    'v0'    => 'r_' . $roleId,
                    'v1'    => $warehouseId,
                ])
                ->count());

                // 验证父级节点数量
                $this->assertEquals(2, AdminRolePermission::query()
                ->where([
                    'role_id' => $roleId,
                    'warehouse_id' => $warehouseId,
                    'group' => 'tools',
                    'ismenu' => true,
                ])
                ->count());
            }
        }
    }

    /**
     * 管理员角色 - 详情 - 成功
     * @test
     * @group feature/admin
     */
    public function testAdminRoleShowSuccess()
    {
        $this->adminSignIn()->postJson(route('admin.admin-roles.store'), $this->formData);

        Warehouse::query()
            ->where('id', 1)
            ->update([
                'active' => false
            ]);
        Warehouse::cacheDisabledWarehouse();

        $response = $this->adminSignIn()->get(
            route(
                'admin.admin-roles.show',
                AdminRole::query()->orderByDesc('id')->value('id')
            )
        );
        $response->assertStatus(200);
        $rolePermissions = \json_decode($response->getContent(), true)['data']['role_permissions'];
        $this->assertArrayNotHasKey('1', $rolePermissions);
    }

    /**
     * 管理员角色 - 更新 - 成功
     * @test
     * @group feature/admin
     */
    public function testAdminRoleUpdateSuccess()
    {
        $this->adminSignIn()->postJson(route('admin.admin-roles.store'), $this->formData);

        $roleId = AdminRole::query()->orderByDesc('id')->value('id');

        $updateFormdata = [
            'name'        => '测试管理员角色3',
            'permissions' =>                 [
                'IL1' => [
                    'users' => [
                        'admin.users.full-access',
                        'admin.users.index,admin.users.show',
                        'admin.users.edit,admin.users.update',
                        'admin.users.change-state,admin.users.show-change-state',
                        'admin.users.showDiscounts,admin.users.saveDiscounts',
                        'admin.users.reviewDiscounts',
                        'admin.users.login'
                    ]
                ]
            ],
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
                                'permission' => '0',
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
                                'deleted' => true,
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
                                    ],
                                    [
                                        'group' => 'tools',
                                        'permission' => 'admin.manifests.store',
                                        'admin_attributes' => 'r.admin_rule.password_verify == 1',
                                        'attributes' => null,
                                        'ismenu' => false,
                                    ],
                                    [
                                        'group' => 'tools',
                                        'permission' => 'admin.manifests.edit',
                                        'admin_attributes' => 'r.admin_rule.password_verify == 1',
                                        'attributes' => null,
                                        'ismenu' => false,
                                    ],
                                    [
                                        'group' => 'tools',
                                        'permission' => 'admin.manifests.update',
                                        'admin_attributes' => 'r.admin_rule.password_verify == 1',
                                        'attributes' => null,
                                        'ismenu' => false,
                                    ]
                                ]
                            ],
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
        ];

        $response = $this->adminSignIn()->patchJson(
            route(
                'admin.admin-roles.update',
                $roleId
            ),
            $updateFormdata
        );
        $response->assertStatus(200);

        foreach ($this->formData['role_permissions'] as $warehouseId => $groups) {
            if (1 == $warehouseId) {
                // 验证实际权限数量
                $this->assertEquals(0, AdminRolePermission::query()
                ->where([
                    'role_id' => $roleId,
                    'warehouse_id' => $warehouseId,
                    'group' => 'tools',
                    'ismenu' => false,
                ])
                ->count());

                // 验证策略数量
                $this->assertEquals(2, Rule::query()
                ->where([
                    'ptype' => 'p',
                    'v0'    => 'r_' . $roleId,
                    'v1'    => $warehouseId,
                ])
                ->count());

                // 验证父级节点数量
                $this->assertEquals(2, AdminRolePermission::query()
                ->where([
                    'role_id' => $roleId,
                    'warehouse_id' => $warehouseId,
                    'group' => 'users',
                    'ismenu' => true,
                ])
                ->count());
            }

            if (2 == $warehouseId) {
                // 验证实际权限数量
                $this->assertEquals(5, AdminRolePermission::query()
                ->where([
                    'role_id' => $roleId,
                    'warehouse_id' => $warehouseId,
                    'group' => 'tools',
                    'ismenu' => false,
                ])
                ->count());

                // 验证策略数量
                $this->assertEquals(5, Rule::query()
                ->where([
                    'ptype' => 'p',
                    'v0'    => 'r_' . $roleId,
                    'v1'    => $warehouseId,
                ])
                ->count());

                // 验证父级节点数量
                $this->assertEquals(3, AdminRolePermission::query()
                ->where([
                    'role_id' => $roleId,
                    'warehouse_id' => $warehouseId,
                    'group' => 'tools',
                    'ismenu' => true,
                ])
                ->count());
            }
        }
    }

    /**
     * 管理员角色 - 删除 - 成功
     * @test
     * @group feature/admin
     */
    public function testAdminRoleDeleteSuccess()
    {
        $this->adminSignIn()->postJson(route('admin.admin-roles.store'), $this->formData);

        $this->adminSignIn()->postJson(route('admin.admin-users.store'), [
            'username' => 'testadmin8',
            'name' => '测试管理员8',
            'password' => 'Test!234',
            'default_warehouse' => 2,
            'role_id' => AdminRole::query()->orderByDesc('id')->value('id')
        ]);

        $response = $this->adminSignIn()->delete(
            route(
                'admin.admin-roles.destroy',
                AdminRole::query()->orderByDesc('id')->value('id')
            )
        );
        $response->assertStatus(200);

        $this->assertEquals(0, AdminRolePermission::query()
        ->where([
            'role_id' => AdminRole::query()->orderByDesc('id')->value('id'),
            'warehouse_id' => 1
        ])
        ->count());

        $this->assertEquals(0, Rule::query()
        ->where([
            'ptype' => 'p',
            'v0'    => 'r_' . AdminRole::query()->orderByDesc('id')->value('id'),
            'v1'    => 1,
        ])
        ->count());
    }

    /**
     * 管理员角色 -创建页面
     * @test
     * @group feature/admin
     */
    public function testAdminRoleCreateuccess()
    {
        $response = $this->adminSignIn()->get(route('admin.admin-roles.create'), $this->formData);
        $response->assertStatus(200);

        $response->assertSeeText('admin-users-index');
    }
}
// @codingStandardsIgnoreEnd
