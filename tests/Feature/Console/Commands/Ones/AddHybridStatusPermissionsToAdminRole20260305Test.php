<?php

namespace Tests\Feature\Console\Commands\Ones;

use App\AdminRole;
use App\AdminRolePermission;
use App\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\FeatureTestCase;

class AddHybridStatusPermissionsToAdminRole20260305Test extends FeatureTestCase
{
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
        $this->artisan('ones:permissions:add-hybrid-status-permissions-to-role-2026-03-05', [
            '--save' => 1
        ])
            ->expectsOutput('start handle role:' . $role->id)
            ->expectsOutput('warehouse:' . $warehouse->id)
            ->assertExitCode(0);

        $rolePermissions = DB::table('admin_role_permissions')
            ->where('role_id', $role->id)
            ->where('ismenu', false)
            ->get();

        $this->assertCount(2, $rolePermissions);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.hybrid-picking.order-job-result',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.hybrid-picking.status',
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

        $this->artisan('ones:permissions:add-hybrid-status-permissions-to-role-2026-03-05', [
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
            'permission' => 'admin.hybrid-picking.status',
            'warehouse_id' => $warehouse->id,
        ]);

    }
}