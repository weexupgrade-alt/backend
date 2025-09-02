<?php

namespace Tests\Commands\Ones;

use App\AdminRole;
use App\AdminRolePermission;
use App\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AddChargeOrdersPermissionsToAdminRole20250831Test extends TestCase
{
    use RefreshDatabase;

    public function testHandleWithSaveOption()
    {
        $role = factory(AdminRole::class)->create();
        $warehouse = factory(Warehouse::class)->create();
        factory(AdminRolePermission::class)->create([
            'role_id' => $role->id,
            'permission' => 'admin.user-statements.store',
            'warehouse_id' => $warehouse->id,
            'ismenu' => false
        ]);

        $this->artisan('ones:permissions:add-charge-orders-permissions-to-role-2025-08-31', [
            '--save' => 1
        ])
            ->expectsOutput('保存数据') // @codingStandardsIgnoreLine
            ->expectsOutput('开始处理角色：' . $role->id) // @codingStandardsIgnoreLine
            ->expectsOutput('仓库：' . $warehouse->id) // @codingStandardsIgnoreLine
            ->assertExitCode(0);

        $rolePermissions = DB::table('admin_role_permissions')
            ->where('role_id', $role->id)
            ->where('ismenu', false)
            ->get();

        // 原有1个权限 + 新增6个充值管理权限 = 7个权限
        $this->assertCount(7, $rolePermissions);

        // 验证一级权限组
        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'charge-orders',
            'warehouse_id' => $warehouse->id,
        ]);

        // 验证二级权限组
        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'charge-orders-index',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'charge-orders-show',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'charge-orders-approve',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'charge-orders-reject',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'charge-orders-invoice-approve',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'charge-orders-invoice-reject',
            'warehouse_id' => $warehouse->id,
        ]);

        // 验证三级权限（具体的路由权限）
        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.charge-orders.index',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.charge-orders.show',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.charge-orders.approve',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.charge-orders.reject',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.charge-orders.invoice-approve',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.charge-orders.invoice-reject',
            'warehouse_id' => $warehouse->id,
        ]);
    }

    public function testHandleWithoutSaveOption()
    {
        $role = factory(AdminRole::class)->create();
        $warehouse = factory(Warehouse::class)->create();
        factory(AdminRolePermission::class)->create([
            'role_id' => $role->id,
            'permission' => 'admin.user-statements.store',
            'warehouse_id' => $warehouse->id,
        ]);

        // 运行命令但不保存数据
        $this->artisan('ones:permissions:add-charge-orders-permissions-to-role-2025-08-31', [
            '--save' => 0
        ])
            ->expectsOutput('不保存数据') // @codingStandardsIgnoreLine
            ->assertExitCode(0);

        $rolePermissions = DB::table('admin_role_permissions')
            ->where('role_id', $role->id)
            ->get();

        // 只有原来的1个权限，没有新增
        $this->assertCount(1, $rolePermissions);

        // 确认原有权限仍然存在
        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.user-statements.store',
            'warehouse_id' => $warehouse->id,
        ]);

        // 确认充值管理权限未被添加
        $this->assertDatabaseMissing('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.charge-orders.index',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseMissing('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'charge-orders',
            'warehouse_id' => $warehouse->id,
        ]);
    }

    public function testHandleWithNoTargetPermissionRole()
    {
        // 创建一个没有目标权限的角色
        $role = factory(AdminRole::class)->create();
        $warehouse = factory(Warehouse::class)->create();
        factory(AdminRolePermission::class)->create([
            'role_id' => $role->id,
            'permission' => 'admin.users.index', // 不是目标权限
            'warehouse_id' => $warehouse->id,
        ]);

        $this->artisan('ones:permissions:add-charge-orders-permissions-to-role-2025-08-31', [
            '--save' => 1
        ])
            ->assertExitCode(0);

        $rolePermissions = DB::table('admin_role_permissions')
            ->where('role_id', $role->id)
            ->get();

        // 权限数量不变，仍然只有1个
        $this->assertCount(1, $rolePermissions);

        // 确认充值管理权限未被添加
        $this->assertDatabaseMissing('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.charge-orders.index',
            'warehouse_id' => $warehouse->id,
        ]);
    }

    public function testHandleWithMultipleWarehouses()
    {
        $role = factory(AdminRole::class)->create();
        $warehouse1 = factory(Warehouse::class)->create();
        $warehouse2 = factory(Warehouse::class)->create();

        // 在两个仓库中都有目标权限
        factory(AdminRolePermission::class)->create([
            'role_id' => $role->id,
            'permission' => 'admin.user-statements.store',
            'warehouse_id' => $warehouse1->id,
        ]);

        factory(AdminRolePermission::class)->create([
            'role_id' => $role->id,
            'permission' => 'admin.user-statements.store',
            'warehouse_id' => $warehouse2->id,
        ]);

        $this->artisan('ones:permissions:add-charge-orders-permissions-to-role-2025-08-31', [
            '--save' => 1
        ])
            ->assertExitCode(0);

        // 验证两个仓库都添加了充值管理权限
        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.charge-orders.index',
            'warehouse_id' => $warehouse1->id,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.charge-orders.index',
            'warehouse_id' => $warehouse2->id,
        ]);
    }
}
