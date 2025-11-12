<?php

namespace Tests\Commands\Manuals\Permissions;

use App\AdminUser;
use Database\Seeders\TestingSeeder;
use Tests\old\FeatureTestCase;

class AddPermissionsToAdminUserNewTest extends FeatureTestCase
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
    public function testAddPermissionsToRoleNewSuccess()
    {
        // 管理员自定义权限
        $this->adminSignIn()->patchJson(
            route(
                'admin.admin-users.sync-permissions',
                AdminUser::query()->orderByDesc('id')->value('id')
            ),
            [
                'permissions' => [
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
                                    'permission' => '0',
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
                                    'permission' => '1',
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
                                    'permission' => '2',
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
                                    'permission' => '3',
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
                                    'permission' => '4',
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
                                ],
                                [
                                    'group' => 'users',
                                    'permission' => '5',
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
                                    'permission' => '6',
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
                                    'permission' => '0',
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
                                    'permission' => '1',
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
                                    'permission' => '2',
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
                                    'permission' => '3',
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
                                    'permission' => '4',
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
                                ],
                                [
                                    'group' => 'users',
                                    'permission' => '5',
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
                                    'permission' => '6',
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

        // 给管理员添加权限 - 不保存数据
        $this->artisan('manuals:permissions:add-permissions-to-admin-user')->assertSuccessful();

        // 给管理员添加权限 - 保存数据
        $this->artisan('manuals:permissions:add-permissions-to-admin-user --save=1')->assertSuccessful();
    }
}
