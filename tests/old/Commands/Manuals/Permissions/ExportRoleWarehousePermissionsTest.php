<?php

namespace Tests\Commands\Manuals\Permissions;

use App\AdminRole;
use App\AdminUser;
use Database\Seeders\TestingSeeder;
use Tests\old\FeatureTestCase;

class ExportRoleWarehousePermissionsTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');
        $this->seed(TestingSeeder::class);
    }

    /**
     * 导出角色仓库权限 - 成功
     * @test
     * @group feature/commands
     */
    public function testExportRoleWarehousePermissionsTestSuccess()
    {
        $adminRole = AdminRole::query()->orderByDesc('id')->first();

        $this->adminSignIn()->patchJson(
            route(
                'admin.admin-roles.update',
                AdminUser::query()->orderByDesc('id')->value('id')
            ),
            [
                'name'              => '测试管理员角色8',
                'role_permissions'  => [
                    '1' => [
                        [
                            'group' => 'users',
                            'permission' => 'users',
                            'admin_attributes' => null,
                            'attributes' => null,
                            'ismenu' => true,
                            'children' => [
                                [
                                    'group' => 'users',
                                    'permission' => 'users-full-access',
                                    'admin_attributes' => null,
                                    'attributes' => null,
                                    'ismenu' => true,
                                    'children' => [
                                        [
                                            'group' => 'users',
                                            'permission' => 'admin.users.full-access',
                                            'admin_attributes' => 'r.admin_rule.password_verify == 1',
                                            'attributes' => null,
                                            'ismenu' => false,
                                        ]
                                    ]
                                ],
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
                                ],
                                [
                                    'group' => 'users',
                                    'permission' => 'users-edit',
                                    'admin_attributes' => null,
                                    'attributes' => null,
                                    'ismenu' => true,
                                    'children' => [
                                        [
                                            'group' => 'users',
                                            'permission' => 'admin.users.edit',
                                            'admin_attributes' => 'r.admin_rule.password_verify == 1',
                                            'attributes' => null,
                                            'ismenu' => false,
                                        ],
                                        [
                                            'group' => 'users',
                                            'permission' => 'admin.users.update',
                                            'admin_attributes' => 'r.admin_rule.password_verify == 1',
                                            'attributes' => null,
                                            'ismenu' => false,
                                        ]
                                    ]
                                ],
                                [
                                    'group' => 'users',
                                    'permission' => 'users-change-state',
                                    'admin_attributes' => null,
                                    'attributes' => null,
                                    'ismenu' => true,
                                    'children' => [
                                        [
                                            'group' => 'users',
                                            'permission' => 'admin.users.change-state',
                                            'admin_attributes' => 'r.admin_rule.password_verify == 1',
                                            'attributes' => null,
                                            'ismenu' => false,
                                        ],
                                        [
                                            'group' => 'users',
                                            'permission' => 'admin.users.show-change-state',
                                            'admin_attributes' => 'r.admin_rule.password_verify == 1',
                                            'attributes' => null,
                                            'ismenu' => false,
                                        ]
                                    ]
                                ],
                                [
                                    'group' => 'users',
                                    'permission' => 'users-showDiscounts',
                                    'admin_attributes' => null,
                                    'attributes' => null,
                                    'ismenu' => true,
                                    'children' => [
                                        [
                                            'group' => 'users',
                                            'permission' => 'admin.users.showDiscounts',
                                            'admin_attributes' => 'r.admin_rule.password_verify == 1',
                                            'attributes' => null,
                                            'ismenu' => false,
                                        ],
                                        [
                                            'group' => 'users',
                                            'permission' => 'admin.users.saveDiscounts',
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
                            'group' => 'users',
                            'permission' => 'users',
                            'admin_attributes' => null,
                            'attributes' => null,
                            'ismenu' => true,
                            'children' => [
                                [
                                    'group' => 'users',
                                    'permission' => 'users-reviewDiscounts',
                                    'admin_attributes' => null,
                                    'attributes' => null,
                                    'ismenu' => true,
                                    'children' => [
                                        [
                                            'group' => 'users',
                                            'permission' => 'dmin.users.reviewDiscounts',
                                            'admin_attributes' => 'r.admin_rule.password_verify == 1',
                                            'attributes' => null,
                                            'ismenu' => false,
                                        ]
                                    ]
                                ],
                                [
                                    'group' => 'users',
                                    'permission' => 'users-login',
                                    'admin_attributes' => null,
                                    'attributes' => null,
                                    'ismenu' => true,
                                    'children' => [
                                        [
                                            'group' => 'users',
                                            'permission' => 'admin.users.login',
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

        $this->artisan('manuals:exportrole-warehouse-permissions')->assertSuccessful();
    }
}
