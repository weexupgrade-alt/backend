<?php

namespace Tests\Commands\Manuals\Permissions;

use Database\Seeders\TestingSeeder;
use Tests\FeatureTestCase;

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
        // 给管理员添加权限 - 不保存数据
        $this->artisan('manuals:permissions:add-permissions-to-admin-user')->assertSuccessful();

        // 给管理员添加权限 - 保存数据
        $this->artisan('manuals:permissions:add-permissions-to-admin-user --save=1')->assertSuccessful();
    }
}
