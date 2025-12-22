<?php

namespace App\Console\Commands\Ones\Release\Acl;

use Illuminate\Console\Command;
use App\Models\Acl\AdminPermission;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\DB;

class ImportAdminPermissionsToDatabase extends Command
{
    use ConfirmableTrait;

    protected $signature = 'one:release:acl:import-admin-permissions-to-database';
    protected $description = 'Import adminpermissions to database';

    public function handle()
    {
        try {
            DB::beginTransaction();
            $permissionConfig = require base_path('config/admin_permissions.php');
            AdminPermission::truncate();

            $this->importPermissionTree($permissionConfig, null);
            DB::commit();

            $this->info('Permissions imported successfully!');
        } catch (\Throwable $th) {
            DB::rollBack();
            $this->error('Failed to import permissions: ' . $th->getMessage());
        }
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
