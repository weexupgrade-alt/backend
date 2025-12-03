<?php

namespace Tests\Feature\Console\Commands\Ones\Release\Acl;

use App\AdminUser;
use App\Warehouse;
use Tests\FeatureTestCase;

// @codingStandardsIgnoreStart
class SyncAdminUserMenusFromAdminUserPermissionsTest extends FeatureTestCase
{
    /**
     * 测试命令是否正确同步管理员菜单
     */
    public function testSyncAdminUserMenusFromAdminUserPermissionsSuccess()
    {
        $warehouse = Warehouse::first();
        $adminUser = AdminUser::first();

        $this->artisan('one:release:acl:sync-admin-user-menus-from-admin-user-permissions');

        $this->assertDatabaseHas('admin_user_menus', [
            'admin_user_id' => $adminUser->id,
            'warehouse_id' => $warehouse->id,
        ]);
    }
}
// @codingStandardsIgnoreEnd
