<?php

namespace Tests\Commands\Manuals\Permissions;

use App\AdminRole;
use Database\Seeders\TestingSeeder;
use Exception;
use Illuminate\Support\Facades\Schema;
use Tests\FeatureTestCase;

class AddPermissionsToRoleNewTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');
        $this->seed(TestingSeeder::class);
    }

    /**
     * 给角色添加权限 - 成功
     * @test
     * @group feature/commands
     */
    public function testAddPermissionsToRoleNewSuccess()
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
                    ],
                    'CA9' => [
                        'users' => [
                            'admin.users.full-access',
                            'admin.users.index,admin.users.show',
                            'admin.users.edit,admin.users.update',
                            'admin.users.change-state,admin.users.show-change-state',
                            'admin.users.showDiscounts,admin.users.saveDiscounts',
                            'admin.users.reviewDiscounts',
                            'admin.users.login'
                        ]
                    ],
                ]
        ]);

        // 转换为新版权限
        $this->artisan('ones:convert-host-permissions-to-new-type')->assertSuccessful();

        // 给角色添加权限 - 不保存数据
        $this->artisan('manuals:permissions:add-permissions-to-role')->assertSuccessful();

        // 给角色添加权限 - 保存数据
        $this->artisan('manuals:permissions:add-permissions-to-role --save=1')->assertSuccessful();
    }

    /**
     * 给角色添加权限 - 失败
     * @test
     * @group feature/commands
     */
    public function testAddPermissionsToRoleFail()
    {
        Schema::dropIfExists('admin_roles');
        $this->expectException(Exception::class);
        $this->artisan('manuals:permissions:add-permissions-to-role');
    }
}
