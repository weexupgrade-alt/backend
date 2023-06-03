<?php

namespace Tests\Feature\Admin;

use App\AdminRole;
use Tests\Traits\SignIn;
use Tests\FeatureTestCase;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;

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
            'permissions' => [
                'CA1' => []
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
    }

    /**
     * 管理员角色 - 详情 - 成功
     * @test
     * @group feature/admin
     */
    public function testAdminRoleShowSuccess()
    {
        $this->adminSignIn()->postJson(route('admin.admin-roles.store'), $this->formData);

        $response = $this->adminSignIn()->get(
            route(
                'admin.admin-roles.show',
                AdminRole::query()->orderByDesc('id')->value('id')
            )
        );
        $response->assertStatus(200);
    }

    /**
     * 管理员角色 - 更新 - 成功
     * @test
     * @group feature/admin
     */
    public function testAdminRoleUpdateSuccess()
    {
        $this->adminSignIn()->postJson(route('admin.admin-roles.store'), $this->formData);

        $response = $this->adminSignIn()->patchJson(
            route(
                'admin.admin-roles.update',
                AdminRole::query()->orderByDesc('id')->value('id')
            ),
            $this->formData
        );
        $response->assertStatus(200);
    }

    /**
     * 管理员角色 - 删除 - 成功
     * @test
     * @group feature/admin
     */
    public function testAdminRoleDeleteSuccess()
    {
        $this->adminSignIn()->postJson(route('admin.admin-roles.store'), $this->formData);

        $response = $this->adminSignIn()->delete(
            route(
                'admin.admin-roles.destroy',
                AdminRole::query()->orderByDesc('id')->value('id')
            )
        );
        $response->assertStatus(200);
    }
}
