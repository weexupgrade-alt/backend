<?php

namespace Tests\Commands\Ones;

use App\AdminRole;
use App\AdminRolePermission;
use Database\Seeders\TestingSeeder;
use Exception;
use Illuminate\Support\Facades\Schema;
use Lauthz\Models\Rule;
use Tests\FeatureTestCase;

class ConvertHostPermissionsToNewTypeTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
    }

    /**
     * 转换角色权限到新的鉴权模式 - 成功
     * @test
     * @group feature/commands
     */
    public function testConvertHostPermissionsToNewTypeSuccess()
    {
        $adminRole = AdminRole::query()->find(2);
        $adminRole->update([
            'permissions' =>
                [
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
                ]
        ]);

        $this->artisan('ones:convert-host-permissions-to-new-type')->assertSuccessful();

        // 验证实际权限数量
        $this->assertEquals(11, AdminRolePermission::query()
        ->where([
            'role_id' => $adminRole->id,
            'warehouse_id' => 1,
            'group' => 'users',
            'ismenu' => false,
        ])
        ->count());

        // 验证策略数量
        $this->assertEquals(11, Rule::query()
        ->where([
            'ptype' => 'p',
            'v0'    => 'r_' . $adminRole->id,
            'v1'    => 1,
        ])
        ->count());

        // 验证父级节点数量
        $this->assertEquals(8, AdminRolePermission::query()
        ->where([
            'role_id' => $adminRole->id,
            'warehouse_id' => 1,
            'group' => 'users',
            'ismenu' => true,
        ])
        ->count());

        // 执行检查脚本
        $this->artisan('ones:convert-host-permissions-to-new-type-check')->assertSuccessful();
    }

    /**
     * 转换角色权限到新的鉴权模式 - 失败
     * @test
     * @group feature/commands
     */
    public function testConvertHostPermissionsToNewTypeFail()
    {
        Schema::dropIfExists('admin_roles');
        $this->expectException(Exception::class);
        $this->artisan('ones:convert-host-permissions-to-new-type');
    }
}
