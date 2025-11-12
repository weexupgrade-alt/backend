<?php

namespace Tests\Commands\Ones;

use App\AdminRole;
use App\AdminRolePermission;
use App\Warehouse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\old\TestCase;

class AddShippingChannelTransformPermissionsToAdminRole20250320Test extends TestCase
{
    use RefreshDatabase;

    public function testHandleWithSaveOption()
    {
        $role = factory(AdminRole::class)->create();
        $warehouse = factory(Warehouse::class)->create();
        factory(AdminRolePermission::class)->create([
            'role_id' => $role->id,
            'permission' => 'admin.outbound-orders.search',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->artisan('ones:permissions:add-shipping-channel-transform-permissions-to-role-2025-03-20', [
            '--save' => 1
        ])
            ->expectsOutput('开始处理角色：' . $role->id)
            ->expectsOutput('仓库：' . $warehouse->id)
            ->assertExitCode(0);

        $rolePermissions = DB::table('admin_role_permissions')
            ->where('role_id', $role->id)
            ->get();

        $this->assertCount(11, $rolePermissions);
        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'outbound-orders-scan',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.scan-order.shipping-channel-transform',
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
        $this->artisan('ones:permissions:add-shipping-channel-transform-permissions-to-role-2025-03-20', [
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
            'permission' => 'admin.outbound-orders.search',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseMissing('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.outbound-orders.shipping-channel-transform',
            'warehouse_id' => $warehouse->id,
        ]);
    }
}
