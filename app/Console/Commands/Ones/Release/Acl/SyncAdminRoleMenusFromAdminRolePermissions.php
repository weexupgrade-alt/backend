<?php

namespace App\Console\Commands\Ones\Release\Acl;

use App\AdminRole;
use App\Warehouse;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;

class SyncAdminRoleMenusFromAdminRolePermissions extends Command
{
    use ConfirmableTrait;

    protected $signature = 'one:release:acl:sync-admin-role-menus-from-admin-role-permissions';
    protected $description = 'Sync admin role menus from admin role permissions';

    public function handle()
    {
        // 生产环境时会进行确认询问
        if (! $this->confirmToProceed()) {
            return;
        }

        $this->info('Sync admin role menus from admin role permissions...');
        $adminRoles = AdminRole::query()->get();
        $warehouseIds = Warehouse::query()->pluck('id')->toArray();

        /** @var AdminRole $adminRole */
        foreach ($adminRoles as $adminRole) {
            $this->info("Sync admin role menus from admin role permissions for role {$adminRole->id}...");
            foreach ($warehouseIds as $warehouseId) {
                $this->info("Sync admin role menus from admin role permissions for warehouse {$warehouseId}...");
                $adminRole->organizeAndSyncWarehouseMenuKeys($warehouseId);
                $this->info("Admin role menus synced for warehouse {$warehouseId}...");
            }
            $this->info("Admin role menus synced for role {$adminRole->id}...");
        }
        $this->info('Admin role menus synced for all roles...');
    }
}
