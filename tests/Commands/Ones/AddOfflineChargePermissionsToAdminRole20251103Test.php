<?php

namespace Tests\Commands\Ones;

use App\AdminRole;
use App\AdminRolePermission;
use App\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AddOfflineChargePermissionsToAdminRole20251103Test extends TestCase
{
    use RefreshDatabase;

    public function testHandleWithSaveOption()
    {
        $role = factory(AdminRole::class)->create(['id' => 8]);
        $warehouse = factory(Warehouse::class)->create(['active' => true]);
        factory(AdminRolePermission::class)->create([
            'role_id' => $role->id,
            'permission' => 'charge-orders',
            'warehouse_id' => $warehouse->id,
            'ismenu' => true
        ]);

        $this->artisan('ones:add-offline-charge-permissions-to-role', [
            '--save' => 1
        ])
            ->assertExitCode(0);

        $rolePermissions = DB::table('admin_role_permissions')
            ->where('role_id', $role->id)
            ->where('warehouse_id', $warehouse->id)
            ->get();

        // 验证添加了新权限
        $this->assertGreaterThan(1, $rolePermissions->count());

        // 验证线下充值创建权限
        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'offline-charge-create',
            'warehouse_id' => $warehouse->id,
            'ismenu' => true,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.offline-charge.store',
            'warehouse_id' => $warehouse->id,
            'ismenu' => false,
        ]);

        // 验证线下充值更新权限
        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'offline-charge-update',
            'warehouse_id' => $warehouse->id,
            'ismenu' => true,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.offline-charge.update',
            'warehouse_id' => $warehouse->id,
            'ismenu' => false,
        ]);

        // 验证银行账户权限
        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'offline-charge-bank-accounts',
            'warehouse_id' => $warehouse->id,
            'ismenu' => true,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.offline-charge.bank-accounts',
            'warehouse_id' => $warehouse->id,
            'ismenu' => false,
        ]);

        // 验证确认权限
        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'offline-charge-confirm',
            'warehouse_id' => $warehouse->id,
            'ismenu' => true,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.offline-charge.confirm',
            'warehouse_id' => $warehouse->id,
            'ismenu' => false,
        ]);

        // 验证撤销权限
        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'offline-charge-revert',
            'warehouse_id' => $warehouse->id,
            'ismenu' => true,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.offline-charge.revert',
            'warehouse_id' => $warehouse->id,
            'ismenu' => false,
        ]);

        // 验证重新提交权限
        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'offline-charge-resubmit',
            'warehouse_id' => $warehouse->id,
            'ismenu' => true,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.offline-charge.resubmit',
            'warehouse_id' => $warehouse->id,
            'ismenu' => false,
        ]);
    }

    public function testHandleWithoutSaveOption()
    {
        $role = factory(AdminRole::class)->create(['id' => 8]);
        $warehouse = factory(Warehouse::class)->create(['active' => true]);
        factory(AdminRolePermission::class)->create([
            'role_id' => $role->id,
            'permission' => 'charge-orders',
            'warehouse_id' => $warehouse->id,
            'ismenu' => true
        ]);

        $this->artisan('ones:add-offline-charge-permissions-to-role', [
            '--save' => 0
        ])
            ->assertExitCode(0);

        $rolePermissions = DB::table('admin_role_permissions')
            ->where('role_id', $role->id)
            ->where('warehouse_id', $warehouse->id)
            ->get();

        // 只有初始创建的一个权限
        $this->assertCount(1, $rolePermissions);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'charge-orders',
            'warehouse_id' => $warehouse->id,
        ]);

        // 验证没有添加新权限
        $this->assertDatabaseMissing('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'offline-charge-create',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseMissing('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.offline-charge.store',
            'warehouse_id' => $warehouse->id,
        ]);
    }
}
