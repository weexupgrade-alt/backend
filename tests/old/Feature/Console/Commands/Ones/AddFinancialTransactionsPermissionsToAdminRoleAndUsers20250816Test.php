<?php

namespace Tests\old\Feature\Console\Commands\Ones;

use App\AdminRole;
use App\AdminRolePermission;
use App\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\old\TestCase;

class AddFinancialTransactionsPermissionsToAdminRoleAndUsers20250816Test extends TestCase
{
    use RefreshDatabase;

    public function testHandleWithSaveOption()
    {
        $role = factory(AdminRole::class)->create(['id' => 6]); // Use ROOT role ID from command
        $warehouse = factory(Warehouse::class)->create();
        factory(AdminRolePermission::class)->create([
            'role_id' => $role->id,
            'permission' => 'admin.outbound-orders.search',
            'warehouse_id' => $warehouse->id,
            'ismenu' => false
        ]);

        $this->artisan('ones:add-financial-transactions-permissions-to-role', [
            '--save' => 1
        ])
            ->expectsOutput('保存数据') // @codingStandardsIgnoreLine
            ->expectsOutput('角色：' . $role->id) // @codingStandardsIgnoreLine
            ->expectsOutput('仓库：' . $warehouse->id) // @codingStandardsIgnoreLine
            ->assertExitCode(0);

        $rolePermissions = DB::table('admin_role_permissions')
            ->where('role_id', $role->id)
            ->where('ismenu', false)
            ->get();

        // Original permissions + new financial transaction permissions
        $this->assertGreaterThan(1, $rolePermissions->count());

        // Verify financial transaction permissions are added successfully
        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.financial-transactions.index',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.financial-transactions.show',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.financial-transactions.approve',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.financial-transactions.reject',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.financial-transactions.virtual-recharges',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.financial-transactions.submit',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.financial-transactions.reviewer',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.financial-transactions.duplicate',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.financial-transactions.revert',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.financial-transactions.edit',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.financial-transactions.update',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.financial-transactions.delete',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.financial-transactions.refunds',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.financial-transactions.refunds.batch',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.financial-transactions.surcharges',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.financial-transactions.surcharges.batch',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.financial-transactions.charge-items',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.financial-transactions.confirm',
            'warehouse_id' => $warehouse->id,
        ]);
    }

    public function testHandleWithoutSaveOption()
    {
        $role = factory(AdminRole::class)->create();
        $warehouse = factory(Warehouse::class)->create();
        factory(AdminRolePermission::class)->create([
            'role_id' => $role->id,
            'permission' => 'admin.outbound-orders.search',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->artisan('ones:add-financial-transactions-permissions-to-role', [
            '--save' => 0
        ])
            ->expectsOutput('不保存数据') // @codingStandardsIgnoreLine
            ->assertExitCode(0);

        $rolePermissions = DB::table('admin_role_permissions')
            ->where('role_id', $role->id)
            ->get();

        $this->assertCount(1, $rolePermissions);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.outbound-orders.search',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseMissing('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.financial-transactions.index',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseMissing('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.financial-transactions.approve',
            'warehouse_id' => $warehouse->id,
        ]);
    }
}
