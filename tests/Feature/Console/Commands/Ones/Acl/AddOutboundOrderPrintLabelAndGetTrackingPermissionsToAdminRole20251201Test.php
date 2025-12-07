<?php

namespace Tests\Feature\Console\Commands\Ones\Acl;

use App\AdminRole;
use App\AdminRolePermission;
use App\Warehouse;
use Tests\FeatureTestCase;

class AddOutboundOrderPrintLabelAndGetTrackingPermissionsToAdminRole20251201Test extends FeatureTestCase
{
    public function testHandleWithSaveOption()
    {
        $role = factory(AdminRole::class)->create();
        $warehouse = factory(Warehouse::class)->create();
        factory(AdminRolePermission::class)->create([
            'role_id' => $role->id,
            'permission' => 'admin.outbound-orders.get-labels',
            'warehouse_id' => $warehouse->id,
        ]);

        factory(AdminRolePermission::class)->create([
            'role_id' => $role->id,
            'permission' => 'admin.outbound-orders.get-label',
            'warehouse_id' => $warehouse->id,
        ]);

        // Step 3: Run the Artisan command to add permissions with --save=0
        $this->artisan('ones:permissions:outbound-order-print-label-and-get-tracking-permissions-to-admin-Role-2025-12-01', [
            '--save' => 1
        ])
            ->expectsOutput('保存数据')
            ->assertExitCode(0);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.outbound-orders.get-labels',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.outbound-orders.get-label',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.outbound-order-delivery-boxes.get-label',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'outbound-orders-print-outbound-label',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'outbound-orders-edit-tracking',
            'warehouse_id' => $warehouse->id,
        ]);
    }


    public function testHandleWithoutSaveOption()
    {
        $role = factory(AdminRole::class)->create();
        $warehouse = factory(Warehouse::class)->create();
        factory(AdminRolePermission::class)->create([
            'role_id' => $role->id,
            'permission' => 'admin.outbound-orders.get-labels',
            'warehouse_id' => $warehouse->id,
        ]);

        factory(AdminRolePermission::class)->create([
            'role_id' => $role->id,
            'permission' => 'admin.outbound-orders.get-label',
            'warehouse_id' => $warehouse->id,
        ]);

        // Step 3: Run the Artisan command to add permissions with --save=0
        $this->artisan('ones:permissions:outbound-order-print-label-and-get-tracking-permissions-to-admin-Role-2025-12-01', [
            '--save' => 0
        ])
            ->expectsOutput('不保存数据')
            ->assertExitCode(0);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.outbound-orders.get-labels',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseHas('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'admin.outbound-orders.get-label',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseMissing('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'outbound-orders-print-outbound-label',
            'warehouse_id' => $warehouse->id,
        ]);

        $this->assertDatabaseMissing('admin_role_permissions', [
            'role_id' => $role->id,
            'permission' => 'outbound-orders-edit-tracking',
            'warehouse_id' => $warehouse->id,
        ]);
    }
}
