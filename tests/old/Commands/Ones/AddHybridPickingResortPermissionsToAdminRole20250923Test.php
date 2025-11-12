<?php

namespace Tests\Commands\Ones;

use App\AdminRole;
use App\AdminRolePermission;
use App\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\old\TestCase;

class AddHybridPickingResortPermissionsToAdminRole20250923Test extends TestCase
{
    use RefreshDatabase;

    public function testHandleWithSaveOption()
    {
        $role = factory(AdminRole::class)->create();
        $warehouse = factory(Warehouse::class)->create();
        factory(AdminRolePermission::class)->create([
            'role_id' => $role->id,
            'permission' => 'admin.hybrid-picking.order-job-result',
            'warehouse_id' => $warehouse->id,
            'ismenu' => false
        ]);

        $this->artisan('ones:permissions:add-hybrid-picking-resort-permissions-to-role-2025-09-23', [
            '--save' => 1
        ])
            ->expectsOutput('start handle role:' . $role->id)
            ->expectsOutput('warehouse:' . $warehouse->id)
            ->assertExitCode(0);

        $rolePermissions = DB::table('admin_role_permissions')
            ->where('role_id', $role->id)
            ->where('ismenu', false)
            ->get();

        $this->assertCount(5, $rolePermissions);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.hybrid-picking.order-job-result',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.hybrid-picking.resort-status',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.hybrid-picking.resort-get',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.hybrid-picking.resort-query',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.hybrid-picking.resort-finish',
            'warehouse_id' => $warehouse->id,
        ]);
    }

    public function testHandleWithoutSaveOption()
    {
        $role = factory(AdminRole::class)->create();
        $warehouse = factory(Warehouse::class)->create();
        factory(AdminRolePermission::class)->create([
            'role_id' => $role->id,
            'permission' => 'admin.hybrid-picking.order-job-result',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->artisan('ones:permissions:add-hybrid-picking-resort-permissions-to-role-2025-09-23', [
            '--save' => 0
        ])
            ->expectsOutput('not save data')
            ->assertExitCode(0);

        $rolePermissions = DB::table('admin_role_permissions')
            ->where('role_id', $role->id)
            ->get();

        $this->assertCount(1, $rolePermissions);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.hybrid-picking.order-job-result',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseMissing('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.hybrid-picking.resort-status',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseMissing('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.hybrid-picking.resort-get',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseMissing('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.hybrid-picking.resort-query',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseMissing('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.hybrid-picking.resort-finish',
            'warehouse_id' => $warehouse->id,
        ]);
    }
}
