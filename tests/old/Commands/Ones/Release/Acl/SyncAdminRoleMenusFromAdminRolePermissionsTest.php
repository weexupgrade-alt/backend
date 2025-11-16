<?php

namespace Tests\Commands\Ones\Release\Acl;

use App\AdminRole;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Tests\TestCase;
use Illuminate\Foundation\Testing\RefreshDatabase;

// @codingStandardsIgnoreStart
class SyncAdminRoleMenusFromAdminRolePermissionsTest extends TestCase
{
    use RefreshDatabase;

    /**
     * 测试前准备：备份原配置并创建测试配置
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
    }

    /**
     * 测试命令是否正确同步角色菜单
     */
    public function testCommandImportsMenusCorrectly()
    {
        $warehouse = Warehouse::first();
        $adminRole = AdminRole::first();

        $this->artisan('one:release:acl:sync-admin-role-menus-from-admin-role-permissions');

        $this->assertDatabaseHas('admin_role_menus', [
            'admin_role_id' => $adminRole->id,
            'warehouse_id' => $warehouse->id,
        ]);
    }
}
// @codingStandardsIgnoreEnd
