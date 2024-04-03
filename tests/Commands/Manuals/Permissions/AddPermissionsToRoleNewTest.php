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
