<?php

namespace App\Console\Commands\Ones\Release\Acl;

use Illuminate\Console\Command;
use App\Models\Acl\AdminPermission;
use Illuminate\Console\ConfirmableTrait;

class ImportAdminPermissionsToDatabase extends Command
{
    use ConfirmableTrait;

    protected $signature = 'one:release:acl:import-admin-permissions-to-database';
    protected $description = 'Import adminpermissions to database';

    public function handle()
    {
        // 生产环境时会进行确认询问
        if (! $this->confirmToProceed()) {
            return;
        }

        $permissionConfig = require base_path('config/admin_permissions.php');
        AdminPermission::truncate();

        $this->importPermissionTree($permissionConfig, null);
        $this->info('Permissions imported successfully!');
    }

    private function importPermissionTree(array $permissions, AdminPermission|null $parent)
    {
        foreach ($permissions as $item) {
            $permission = new AdminPermission();
            $permission->key = $item['key'];
            $permission->name = $item['name'];
            $permission->name_en = $item['name_en'];
            $permission->values = $item['values'] ?? [];
            $permission->depend_permissions = $item['depend_permissions'] ?? [];
            $permission->related_menus = $item['related_menus'] ?? [];

            if ($parent) {
                $permission->appendToNode($parent)->save();
            } else {
                $permission->save();
            }

            if (!empty($item['children'])) {
                $this->importPermissionTree($item['children'], $permission);
            }
        }
    }
}
