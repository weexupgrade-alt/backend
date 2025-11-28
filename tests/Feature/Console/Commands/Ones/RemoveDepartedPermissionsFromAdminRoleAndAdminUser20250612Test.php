<?php

namespace Tests\Feature\Console\Commands\Ones;

use App\AdminRolePermission;
use App\AdminUserPermission;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Lauthz\Models\Rule;
use Tests\FeatureTestCase;

class RemoveDepartedPermissionsFromAdminRoleAndAdminUser20250612Test extends FeatureTestCase
{
    public function mockData()
    {
        $departedPermissions = [
            [
                'permission' => 'admin.warehouse-entries.users-access',
                'key' => 'warehouse-entries-users-access',
            ],
            [
                'permission' => 'admin.warehouse-entries.commodities-access',
                'key' => 'warehouse-entries-commodities-access',
            ],
            [
                'permission' => 'admin.outbound-orders.users-access',
                'key' => 'outbound-orders-users-access',
            ],
            [
                'permission' => 'admin.outbound-orders.commodities-access',
                'key' => 'outbound-orders-commodities-access',
            ],
            [
                'permission' => 'admin.return-orders.users-access',
                'key' => 'return-orders-users-access',
            ],
            [
                'permission' => 'admin.return-orders.commodities-access',
                'key' => 'return-orders-commodities-access',
            ],
            [
                'permission' => 'admin.return-plan-entries.users-access',
                'key' => 'return-plan-entries-users-access',
            ],
            [
                'permission' => 'admin.return-plan-entries.commodities-access',
                'key' => 'return-plan-entries-commodities-access',
            ],
        ];

        foreach ($departedPermissions as $departedPermission) {
            factory(AdminRolePermission::class)->create([
                'role_id' => 1,
                'permission' => $departedPermission['permission'],
                'ismenu' => false,
            ]);

            factory(AdminRolePermission::class)->create([
                'role_id' => 1,
                'permission' => $departedPermission['key'],
                'ismenu' => true,
            ]);

            factory(AdminUserPermission::class)->create([
                'admin_user_id' => 1,
                'permission' => $departedPermission['permission'],
                'ismenu' => false,
            ]);

            factory(AdminUserPermission::class)->create([
                'admin_user_id' => 1,
                'permission' => $departedPermission['key'],
                'ismenu' => true,
            ]);

            factory(Rule::class)->create([
                'ptype' => 'p',
                'v2' => $departedPermission['permission'],
            ]);
        }

        return $departedPermissions;
    }

    public function testHandleWithSaveOption()
    {
        $departedPermissions = $this->mockData();
        $this->artisan('ones:remove-departed-permissions-from-admin-role-and-admin-user-2025-06-12', [
            '--save' => 1
        ])->assertExitCode(0);

        foreach ($departedPermissions as $departedPermission) {
            $this->assertFalse(AdminRolePermission::query()
                ->where('permission', $departedPermission['permission'])
                ->whereNull('deleted_at')
                ->where('role_id', 1)
                ->exists());

            $this->assertFalse(AdminRolePermission::query()
                ->where('permission', $departedPermission['key'])
                ->whereNull('deleted_at')
                ->where('role_id', 1)
                ->exists());

            $this->assertFalse(AdminUserPermission::query()
                ->where('permission', $departedPermission['permission'])
                ->whereNull('deleted_at')
                ->where('admin_user_id', 1)
                ->exists());

            $this->assertFalse(AdminUserPermission::query()
                ->where('permission', $departedPermission['key'])
                ->whereNull('deleted_at')
                ->where('admin_user_id', 1)
                ->exists());

            $this->assertDatabaseMissing('rules', [
                'v2' => $departedPermission['permission'],
            ]);
        }
    }


    public function testHandleWithoutSaveOption()
    {
        $departedPermissions = $this->mockData();
        $this->artisan('ones:remove-departed-permissions-from-admin-role-and-admin-user-2025-06-12')->assertExitCode(0);

        foreach ($departedPermissions as $departedPermission) {
            $this->assertDatabaseHas('admin_role_permissions', [
                'role_id' => 1,
                'permission' => $departedPermission['permission'],
            ]);

            $this->assertDatabaseHas('admin_role_permissions', [
                'role_id' => 1,
                'permission' => $departedPermission['key'],
            ]);

            $this->assertDatabaseHas('admin_user_permissions', [
                'admin_user_id' => 1,
                'permission' => $departedPermission['permission'],
            ]);

            $this->assertDatabaseHas('admin_user_permissions', [
                'admin_user_id' => 1,
                'permission' => $departedPermission['key'],
            ]);

            $this->assertDatabaseHas('rules', [
                'v2' => $departedPermission['permission'],
            ]);
        }
    }
}
