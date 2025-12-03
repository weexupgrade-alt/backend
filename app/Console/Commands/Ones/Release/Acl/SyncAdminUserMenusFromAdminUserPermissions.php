<?php

namespace App\Console\Commands\Ones\Release\Acl;

use App\AdminUser;
use App\Warehouse;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;

class SyncAdminUserMenusFromAdminUserPermissions extends Command
{
    use ConfirmableTrait;

    protected $signature = 'one:release:acl:sync-admin-user-menus-from-admin-user-permissions';
    protected $description = 'Sync admin user menus from admin user permissions';

    public function handle()
    {
        // 生产环境时会进行确认询问
        if (! $this->confirmToProceed()) {
            return;
        }

        $this->info('Sync admin user menus from admin user permissions...');
        $adminUsers = AdminUser::query()->get();
        $warehouseIds = Warehouse::query()->pluck('id')->toArray();

        /** @var AdminUser $adminUser */
        foreach ($adminUsers as $adminUser) {
            $this->info("Sync admin user menus from admin user permissions for user {$adminUser->id}...");
            foreach ($warehouseIds as $warehouseId) {
                $this->info("Sync admin user menus from admin user permissions for warehouse {$warehouseId}...");
                $adminUser->organizeAndSyncWarehouseMenuKeys($warehouseId);
                $this->info("Admin user menus synced for warehouse {$warehouseId}...");
            }
            $this->info("Admin user menus synced for user {$adminUser->id}...");
        }
        $this->info('Admin user menus synced for all users...');
    }
}
