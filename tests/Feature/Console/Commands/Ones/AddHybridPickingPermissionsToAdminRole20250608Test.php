<?php

namespace Tests\Feature\Console\Commands\Ones;

use App\AdminRole;
use App\AdminRolePermission;
use App\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\FeatureTestCase;

class AddHybridPickingPermissionsToAdminRole20250608Test extends FeatureTestCase
{
    public function testHandleWithSaveOption()
    {
        $role = factory(AdminRole::class)->create();
        $warehouse = factory(Warehouse::class)->create();
        factory(AdminRolePermission::class)->create([
            'role_id' => $role->id,
            'permission' => 'admin.outbound-orders.search',
            'warehouse_id' => $warehouse->id,
            'ismenu' => false
        ]);

        $this->artisan('ones:permissions:add-hybrid-picking-permissions-to-role-2025-06-08', [
            '--save' => 1
        ])
            ->expectsOutput('start handle role:' . $role->id)
            ->expectsOutput('warehouse:' . $warehouse->id)
            ->assertExitCode(0);

        $rolePermissions = DB::table('admin_role_permissions')
            ->where('role_id', $role->id)
            ->where('ismenu', false)
            ->get();

        $this->assertCount(9, $rolePermissions);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'outbound-orders-scan',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.hybrid-picking.event-logs.index',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.batch-outbound-orders.cancel-hybrid-picking',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.hybrid-picking.order-job-status',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.hybrid-picking.get-order-job',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.hybrid-picking.scan-order',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.hybrid-picking.order-job-result',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.hybrid-picking.order-jobs.index',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.hybrid-picking.order-job-tasks',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.hybrid-picking.order-job-result',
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

        // Step 3: Run the Artisan command to add permissions with --save=0
        $this->artisan('ones:permissions:add-hybrid-picking-permissions-to-role-2025-06-08', [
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
            'permission' => 'admin.outbound-orders.search',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseMissing('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.hybrid-picking.event-logs.index',
            'warehouse_id' => $warehouse->id,
        ]);
    }
}
