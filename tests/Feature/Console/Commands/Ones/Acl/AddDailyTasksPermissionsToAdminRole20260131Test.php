<?php

namespace Tests\Feature\Console\Commands\Ones\Acl;

use App\AdminRole;
use App\AdminRolePermission;
use App\Warehouse;
use Illuminate\Support\Facades\DB;
use Tests\FeatureTestCase;

class AddDailyTasksPermissionsToAdminRole20260131Test extends FeatureTestCase
{
    public function testHandleWithSaveOption()
    {
        $role = AdminRole::find(1);
        if (!$role) {
            $role = factory(AdminRole::class)->create(['id' => 1]);
        }
        $warehouse = factory(Warehouse::class)->create(['active' => true]);

        $this->artisan('ones:add-daily-tasks-permissions-to-role', [
            '--save' => 1
        ])
            ->expectsOutput('保存数据')
            ->expectsOutput('角色：' . $role->id)
            ->expectsOutput('仓库：' . $warehouse->id)
            ->assertExitCode(0);

        // 验证添加的权限总数（5个权限）
        $rolePermissions = DB::table('admin_role_permissions')
            ->where('role_id', $role->id)
            ->where('warehouse_id', $warehouse->id)
            ->get();

        $this->assertCount(5, $rolePermissions);

        // 验证添加了新权限 - 一级权限组
        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'daily-tasks',
            'warehouse_id' => $warehouse->id,
            'ismenu' => true,
        ]);

        // 验证添加了新权限 - 二级菜单：每日任务列表
        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'daily-tasks-index',
            'warehouse_id' => $warehouse->id,
            'ismenu' => true,
        ]);

        // 验证添加了新权限 - 三级路由：每日任务列表
        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.daily-tasks.index',
            'warehouse_id' => $warehouse->id,
            'ismenu' => false,
        ]);

        // 验证添加了新权限 - 二级菜单：每日任务自动出库
        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'daily-task-auto-outbound',
            'warehouse_id' => $warehouse->id,
            'ismenu' => true,
        ]);

        // 验证添加了新权限 - 三级路由：每日任务自动出库
        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.daily-tasks.auto-outbound',
            'warehouse_id' => $warehouse->id,
            'ismenu' => false,
        ]);
    }

    public function testHandleWithoutSaveOption()
    {
        $role = AdminRole::find(1);
        if (!$role) {
            $role = factory(AdminRole::class)->create(['id' => 1]);
        }
        $warehouse = factory(Warehouse::class)->create(['active' => true]);

        $this->artisan('ones:add-daily-tasks-permissions-to-role', [
            '--save' => 0
        ])
            ->expectsOutput('不保存数据')
            ->expectsOutput('角色：' . $role->id)
            ->expectsOutput('仓库：' . $warehouse->id)
            ->assertExitCode(0);

        // 验证没有添加任何权限
        $rolePermissions = DB::table('admin_role_permissions')
            ->where('role_id', $role->id)
            ->where('warehouse_id', $warehouse->id)
            ->get();

        $this->assertCount(0, $rolePermissions);

        // 验证没有添加新权限
        $this->assertDatabaseMissing('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'daily-tasks',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseMissing('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'daily-tasks-index',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseMissing('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.daily-tasks.index',
            'warehouse_id' => $warehouse->id,
        ]);
    }

    public function testHandleWithExistingPermissionGroup()
    {
        $role = AdminRole::find(1);
        if (!$role) {
            $role = factory(AdminRole::class)->create(['id' => 1]);
        }
        $warehouse = factory(Warehouse::class)->create(['active' => true]);

        // 创建已有的一级权限组（模拟角色已经有 daily-tasks 权限组）
        factory(AdminRolePermission::class)->create([
            'role_id' => $role->id,
            'permission' => 'daily-tasks',
            'warehouse_id' => $warehouse->id,
            'ismenu' => true
        ]);

        $this->artisan('ones:add-daily-tasks-permissions-to-role', [
            '--save' => 1
        ])
            ->expectsOutput('保存数据')
            ->expectsOutput('角色：' . $role->id)
            ->expectsOutput('仓库：' . $warehouse->id)
            ->assertExitCode(0);

        // 验证添加的权限总数（至少5个，包括一级权限组）
        $rolePermissions = DB::table('admin_role_permissions')
            ->where('role_id', $role->id)
            ->where('warehouse_id', $warehouse->id)
            ->get();

        $this->assertGreaterThanOrEqual(5, $rolePermissions->count());

        // 验证一级权限组仍然存在
        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'daily-tasks',
            'warehouse_id' => $warehouse->id,
            'ismenu' => true,
        ]);

        // 验证所有二级和三级权限都被添加
        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'daily-tasks-index',
            'warehouse_id' => $warehouse->id,
            'ismenu' => true,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.daily-tasks.index',
            'warehouse_id' => $warehouse->id,
            'ismenu' => false,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'daily-task-auto-outbound',
            'warehouse_id' => $warehouse->id,
            'ismenu' => true,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.daily-tasks.auto-outbound',
            'warehouse_id' => $warehouse->id,
            'ismenu' => false,
        ]);
    }

    public function testHandleWithMultipleWarehouses()
    {
        $role = AdminRole::find(1);
        if (!$role) {
            $role = factory(AdminRole::class)->create(['id' => 1]);
        }
        $warehouse1 = factory(Warehouse::class)->create(['active' => true]);
        $warehouse2 = factory(Warehouse::class)->create(['active' => true]);

        $this->artisan('ones:add-daily-tasks-permissions-to-role', [
            '--save' => 1
        ])
            ->expectsOutput('保存数据')
            ->expectsOutput('角色：' . $role->id)
            ->expectsOutput('仓库：' . $warehouse1->id)
            ->expectsOutput('仓库：' . $warehouse2->id)
            ->assertExitCode(0);

        // 验证为每个仓库都添加了权限
        $warehouse1Permissions = DB::table('admin_role_permissions')
            ->where('role_id', $role->id)
            ->where('warehouse_id', $warehouse1->id)
            ->get();

        $this->assertCount(5, $warehouse1Permissions);

        $warehouse2Permissions = DB::table('admin_role_permissions')
            ->where('role_id', $role->id)
            ->where('warehouse_id', $warehouse2->id)
            ->get();

        $this->assertCount(5, $warehouse2Permissions);

        // 验证仓库1的权限
        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'daily-tasks',
            'warehouse_id' => $warehouse1->id,
            'ismenu' => true,
        ]);

        // 验证仓库2的权限
        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'daily-tasks',
            'warehouse_id' => $warehouse2->id,
            'ismenu' => true,
        ]);
    }
}
