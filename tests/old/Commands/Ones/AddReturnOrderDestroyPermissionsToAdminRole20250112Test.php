<?php

namespace Tests\Commands\Ones;

use App\AdminRole;
use App\AdminRolePermission;
use App\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\old\TestCase;

class AddReturnOrderDestroyPermissionsToAdminRole20250112Test extends TestCase
{
    use RefreshDatabase;

    public function testHandleWithSaveOption()
    {
        $role = factory(AdminRole::class)->create();
        $warehouse = factory(Warehouse::class)->create();
        factory(AdminRolePermission::class)->create([
            'role_id' => $role->id,
            'permission' => 'admin.return-orders.index',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->artisan('ones:permissions:add-return-order-destroy-permissions-to-role-2025-01-11', [
            '--save' => 1
        ])
            ->expectsOutput('开始处理角色：' . $role->id)
            ->expectsOutput('仓库：' . $warehouse->id)
            ->assertExitCode(0);

        $rolePermissions = DB::table('admin_role_permissions')
            ->where('role_id', $role->id)
            ->get();

        $this->assertCount(4, $rolePermissions);
        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'return-orders',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'return-orders-destroy',
            'warehouse_id' => $warehouse->id,
        ]);
    }


    public function testHandleWithoutSaveOption()
    {
        $role = factory(AdminRole::class)->create();
        $warehouse = factory(Warehouse::class)->create();
        factory(AdminRolePermission::class)->create([
            'role_id' => $role->id,
            'permission' => 'admin.return-orders.index',
            'warehouse_id' => $warehouse->id,
        ]);

        // Step 3: Run the Artisan command to add permissions with --save=0
        $this->artisan('ones:permissions:add-return-order-destroy-permissions-to-role-2025-01-11', [
            '--save' => 0
        ])
            ->expectsOutput('不保存数据')
            ->assertExitCode(0);

        $rolePermissions = DB::table('admin_role_permissions')
            ->where('role_id', $role->id)
            ->get();

        $this->assertCount(1, $rolePermissions);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.return-orders.index',
            'warehouse_id' => $warehouse->id,
        ]);
    }
}
