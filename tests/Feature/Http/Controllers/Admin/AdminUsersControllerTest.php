<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\AdminRole;
use App\AdminUser;
use App\AdminUserPermission;
use App\User;
use App\Warehouse;
use Illuminate\Foundation\Testing\WithFaker;
use Lauthz\Models\Rule;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;

class AdminUsersControllerTest extends FeatureTestCase
{
    use SignIn;
    use WithFaker;

    private $formData;
    private $permissions;

    public function setUp(): void
    {
        parent::setUp();

        $this->formData = [
            'username' => 'testadmin8',
            'name' => '测试管理员8',
            'password' => 'Test!234',
            'default_warehouse' => 2,
            'role_id' => AdminRole::query()->orderByDesc('id')->value('id')
        ];

        $this->permissions = [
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
        ];
    }

    /**
     * 管理员 - 创建 - 成功
     * @test
     * @group feature/admin
     */
    public function testStoreSuccess()
    {
        $response = $this->adminSignIn()->postJson(route('admin.admin-users.store'), $this->formData);
        $response->assertStatus(200);

        // 角色关系是否创建成功
        $this->assertEquals(1, Rule::query()
        ->where([
            'ptype' => 'g',
            'v0'    => AdminUser::query()->orderByDesc('id')->value('id'),
            'v1'    => 'r_' . $this->formData['role_id'],
        ])
        ->count());
    }

    /**
     * 管理员角色 - 编辑页面（详情） - 成功
     * @test
     * @group feature/admin
     */
    public function testEditSuccess()
    {
        $this->adminSignIn()->patchJson(
            route(
                'admin.admin-users.sync-permissions',
                AdminUser::query()->orderByDesc('id')->value('id')
            ),
            [
                'permissions' => $this->permissions
            ]
        );

        Warehouse::query()
            ->where('id', 1)
            ->update([
                'active' => false
            ]);
        Warehouse::cacheDisabledWarehouse();

        $response = $this->adminSignIn()->get(
            route(
                'admin.admin-users.edit',
                AdminUser::query()->orderByDesc('id')->value('id')
            )
        );
        $response->assertStatus(200);

        $adminUserPermissions = \json_decode($response->getContent(), true)['data']['admin_user_permissions'];
        $this->assertArrayNotHasKey('1', $adminUserPermissions);
    }

    /**
     * 管理员 - 更新 - 成功
     * @test
     * @group feature/admin
     */
    public function testUpdateSuccess()
    {
        $this->adminSignIn()->postJson(route('admin.admin-users.store'), $this->formData);
        $oldRoleId = $this->formData['role_id'];
        $this->formData['role_id'] = 1;

        $response = $this->adminSignIn()->patchJson(
            route(
                'admin.admin-users.update',
                AdminUser::query()->orderByDesc('id')->value('id')
            ),
            $this->formData
        );
        $response->assertStatus(200);

        // 新角色关系是否创建成功
        $this->assertEquals(1, Rule::query()
        ->where([
            'ptype' => 'g',
            'v0'    => AdminUser::query()->orderByDesc('id')->value('id'),
            'v1'    => 'r_' . $this->formData['role_id'],
        ])
        ->count());

        // 旧的角色关系是否删除成功
        $this->assertEquals(0, Rule::query()
        ->where([
            'ptype' => 'g',
            'v0'    => AdminUser::query()->orderByDesc('id')->value('id'),
            'v1'    => 'r_' . $oldRoleId,
        ])
        ->count());
    }

    /**
     * 管理员 - 自定义权限 - 成功
     * @test
     * @group feature/admin
     */
    public function testSyncPermissionsSuccess()
    {
        $this->adminSignIn()->postJson(route('admin.admin-users.store'), $this->formData);
        $adminUserId = AdminUser::query()->orderByDesc('id')->value('id');

        $response = $this->adminSignIn()->patchJson(
            route(
                'admin.admin-users.sync-permissions',
                $adminUserId
            ),
            [
                'permissions' => $this->permissions
            ]
        );
        $response->assertStatus(200);


        foreach ($this->permissions as $warehouseId => $goups) {
            if ('2' == $warehouseId) {
                $this->assertEquals(2, AdminUserPermission::query()
                ->where([
                    'admin_user_id' => $adminUserId,
                    'warehouse_id' => $warehouseId,
                    'group' => 'tools',
                    'ismenu' => false,
                ])
                ->count());

                $this->assertEquals(2, Rule::query()
                ->where([
                    'ptype' => 'p',
                    'v0'    => $adminUserId,
                    'v1'    => $warehouseId,
                ])
                ->count());

                $this->assertEquals(3, AdminUserPermission::query()
                ->where([
                    'admin_user_id' => $adminUserId,
                    'warehouse_id' => $warehouseId,
                    'group' => 'tools',
                    'ismenu' => true,
                ])
                ->count());
            }

            if ('1' == $warehouseId) {
                $this->assertEquals(1, AdminUserPermission::query()
                ->where([
                    'admin_user_id' => $adminUserId,
                    'warehouse_id' => $warehouseId,
                    'group' => 'tools',
                    'ismenu' => false,
                ])
                ->count());

                $this->assertEquals(1, Rule::query()
                ->where([
                    'ptype' => 'p',
                    'v0'    => $adminUserId,
                    'v1'    => $warehouseId,
                ])
                ->count());

                $this->assertEquals(2, AdminUserPermission::query()
                ->where([
                    'admin_user_id' => $adminUserId,
                    'warehouse_id' => $warehouseId,
                    'group' => 'tools',
                    'ismenu' => true,
                ])
                ->count());
            }
        }

        // 第二次更新
        $updatePermissions = [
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
        ];

        $response = $this->adminSignIn()->patchJson(
            route(
                'admin.admin-users.sync-permissions',
                $adminUserId
            ),
            [
                'permissions' => $updatePermissions,
            ]
        );
        $response->assertStatus(200);

        foreach ($this->permissions as $warehouseId => $goups) {
            if (1 == $warehouseId) {
                // 验证实际权限数量
                $this->assertEquals(0, AdminUserPermission::query()
                ->where([
                    'admin_user_id' => $adminUserId,
                    'warehouse_id' => $warehouseId,
                    'group' => 'tools',
                    'ismenu' => false,
                ])
                ->count());

                // 验证策略数量
                $this->assertEquals(2, Rule::query()
                ->where([
                    'ptype' => 'p',
                    'v0'    => $adminUserId,
                    'v1'    => $warehouseId,
                ])
                ->count());

                // 验证父级节点数量
                $this->assertEquals(2, AdminUserPermission::query()
                ->where([
                    'admin_user_id' => $adminUserId,
                    'warehouse_id' => $warehouseId,
                    'group' => 'users',
                    'ismenu' => true,
                ])
                ->count());
            }

            if (2 == $warehouseId) {
                // 验证实际权限数量
                $this->assertEquals(5, AdminUserPermission::query()
                ->where([
                    'admin_user_id' => $adminUserId,
                    'warehouse_id' => $warehouseId,
                    'group' => 'tools',
                    'ismenu' => false,
                ])
                ->count());

                // 验证策略数量
                $this->assertEquals(5, Rule::query()
                ->where([
                    'ptype' => 'p',
                    'v0'    => $adminUserId,
                    'v1'    => $warehouseId,
                ])
                ->count());

                // 验证父级节点数量
                $this->assertEquals(3, AdminUserPermission::query()
                ->where([
                    'admin_user_id' => $adminUserId,
                    'warehouse_id' => $warehouseId,
                    'group' => 'tools',
                    'ismenu' => true,
                ])
                ->count());
            }
        }
    }

    /**
     * 管理员- 自定义权限 - 菜单同步更新 - 成功
     * @test
     * @group feature/admin
     */
    public function testSyncPermissionsWithRelatedMenusSyncSuccess()
    {
        $adminUser = AdminUser::query()->find(1);
        $adminUserId = $adminUser->id;

        $updateFormdata = [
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
                                'permission' => 'daily-orders-index',
                                'admin_attributes' => null,
                                'attributes' => null,
                                'ismenu' => true,
                                'children' => [
                                    [
                                        'group' => 'tools',
                                        'permission' => 'admin.daily-orders.index',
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
                                'permission' => 'daily-orders-index',
                                'admin_attributes' => null,
                                'attributes' => null,
                                'ismenu' => true,
                                'children' => [
                                    [
                                        'group' => 'tools',
                                        'permission' => 'admin.daily-orders.index',
                                        'admin_attributes' => 'r.admin_rule.password_verify == 1',
                                        'attributes' => null,
                                        'ismenu' => false,
                                    ]
                                ]
                            ],
                            [
                                'group' => 'tools',
                                'permission' => 'packing-materials-index',
                                'admin_attributes' => null,
                                'attributes' => null,
                                'ismenu' => true,
                                'children' => [
                                    [
                                        'group' => 'tools',
                                        'permission' => 'admin.packing-materials.index',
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
                'admin.admin-users.sync-permissions',
                $adminUserId
            ),
            $updateFormdata
        );
        $response->assertStatus(200);

        $adminUser->refresh();
        $expectedMenus = [
            "customer-management" => [
                "customer-info-list"
            ],
            "logistics-management" => [
                "daily-review"
            ]
        ];

        // 测试仓库1的菜单
        $this->assertEquals($expectedMenus, $adminUser->getWarehouseMenuKeysByWarehouseId(1));

        // 测试仓库2的菜单
        $expectedMenus = [
            "logistics-management" => [
                "daily-review"
            ],
            "system-setting" => [
                "packing-materials-setting"
            ]
        ];

        $this->assertEquals($expectedMenus, $adminUser->getWarehouseMenuKeysByWarehouseId(2));
    }

    /**
     * 管理员 - 自定义权限 - 管理员不存在
     * @test
     * @group feature/admin
     */
    public function testSyncPermissionsWhenAdminNotFound()
    {
        $response = $this->adminSignIn()->patchJson(
            route(
                'admin.admin-users.sync-permissions',
                $this->faker()->numberBetween(100, 10000000)
            ),
            [
                'permissions' => $this->permissions,
                'warehousesToUpdate' => [1],
            ]
        );

        $response->assertStatus(422)
            ->assertJson([
                'message' => '管理员不存在'
            ]);
    }

    /**
     * 管理员 - 删除 - 成功
     * @test
     * @group feature/admin
     */
    public function testDestroySuccess()
    {
        $this->adminSignIn()->postJson(route('admin.admin-users.store'), $this->formData);

        $adminUserId = AdminUser::query()->orderByDesc('id')->value('id');

        $this->adminSignIn()->patchJson(
            route(
                'admin.admin-users.sync-permissions',
                $adminUserId
            ),
            [
                'permissions' => $this->permissions
            ]
        );

        $response = $this->adminSignIn()->delete(
            route(
                'admin.admin-users.destroy',
                $adminUserId
            )
        );
        $response->assertStatus(200);

        $this->assertEquals(0, AdminUserPermission::query()
        ->where([
            'admin_user_id' => AdminUser::query()->orderByDesc('id')->value('id'),
            'warehouse_id' => 1
        ])
        ->count());

        $this->assertEquals(0, Rule::query()
        ->where([
            'ptype' => 'p',
            'v0'    => AdminUser::query()->orderByDesc('id')->value('id'),
            'v1'    => 1,
        ])
        ->count());
    }

    /**
     * 管理员 - 客户管理 - 成功
     * @test
     * @group feature/admin
     */
    public function testUserManagerSuccess()
    {
        $response = $this->adminSignIn()->json('GET', route('admin.admin-users.user-manager'), []);
        $response->assertStatus(200);
    }

    /**
     * 管理员 - 分配客户归属 - 成功
     * @test
     * @group feature/admin
     */
    public function testAssignUserSuccess()
    {
        $bodyList = array(
            0 =>
                array(),
            1 =>
                array(
                    'batchAssign' => 'true',
                    'checkedIds' => '80000,80001',
                ),
            2 =>
                array(
                    'batchAssign' => 'true',
                    'checkedIds' => '80000',
                ),
        );

        factory(User::class)->create([
            'id' => 80001,
        ]);

        foreach ($bodyList as $body) {
            $response = $this->adminSignIn()->json('PUT', route('admin.admin-users.assign-user', 1), $body);
            $response->assertStatus(200);

            if (isset($body['checkedIds']) && $body['checkedIds'] == '80000,80001') {
                $this->assertDatabaseHas('users', [
                    'id' => 80000,
                    'admin_user_id' => 1,
                ]);
                $this->assertDatabaseHas('users', [
                    'id' => 80001,
                    'admin_user_id' => 1,
                ]);
            }
            if (isset($body['checkedIds']) && $body['checkedIds'] == '80000') {
                $this->assertDatabaseHas('users', [
                    'id' => 80000,
                    'admin_user_id' => 1,
                ]);
                $this->assertDatabaseHas('users', [
                    'id' => 80001,
                    'admin_user_id' => null,
                ]);
            }
        }
    }

    /**
     * 管理员 - 列表 - 成功
     * @test
     * @group feature/admin
     */
    public function testIndexSuccess()
    {
        $response = $this->adminSignIn()->json('GET', route('admin.admin-users.index'), [
            'g' => '1680443641810',
            'perPage' => '50',
            'page' => '1',
        ]);
        $response->assertStatus(200);
    }
}
