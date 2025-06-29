<?php

namespace App\Console\Commands\Ones\Acl;

use App\AdminRolePermission;
use App\Helper;
use Illuminate\Console\Command;
use Lauthz\Models\Rule;

class RemoveAdminRolePermissionWhichExcess extends Command
{
    protected $signature = 'ones:permissions:remove-admin-role-which-excess
        {csv : CSV path} {--save=0}';

    protected $description = 'remove admin role permission which excess';

    public function handle()
    {
        $save = (int)$this->option('save');
        $csvPath = base_path($this->argument('csv'));

        $this->handelMsg("start remove");
        $this->handelMsg("csv path: {$csvPath}");
        $this->handelMsg("read csv file");
        $csvData = $this->parseCsv($csvPath);

        $this->handelMsg("read csv file done");

        $configPermissions = config('admin_permissions');

        foreach ($csvData as $row) {
            // $row 示例
            // [
            // "type" => "excess permission"
            // "role" => "OPERATION_MANAGER"
            // "roleId" => "12"
            // "warehouse" => "WA1"
            // "warehouseId" => "421128421612064768"
            // "permissionKey" => "users-full-access"
            // "permissionName" => "完整数据访问"
            // ]

            $roleId = $row['roleId'];
            $role = $row['role'];
            $warehouseId = $row['warehouseId'];
            $warehouse = $row['warehouse'];

            // 匹配配置中的权限项
            $permission = $this->findPermission($configPermissions, $row['permissionKey']);

            $this->handelMsg("{$role}:{$warehouse} remove permission: {$row['permissionKey']}");

            if (!$permission) {
                $this->handelMsg("permission not found: {$row['permissionKey']}");
                continue;
            }

            // 删除权限层级结构
            $adminRolePermissionMenuQuery = AdminRolePermission::query()->where([
                'group' => $permission['group'],
                'role_id' => $roleId,
                'warehouse_id' => $warehouseId,
                'permission' => $permission['key'],
            ]);

            // 删除实际权限
            $adminRolePermissionQuery = AdminRolePermission::query()->where([
                'group' => $permission['group'],
                'role_id' => $roleId,
                'warehouse_id' => $warehouseId,
            ])
            ->whereIn('permission', $permission['values']);

            // 删除权限策略
            $adminRuleQuery = Rule::query()
                ->where('v0', 'r_' . $roleId) // 角色
                ->where('v1', $warehouseId) // 仓库
                ->whereIn('v2', $permission['values']) // 权限路由
            ->where('ptype', 'p');

            if (1 == $save) {
                // 删除权限层级结构
                $adminRolePermissionMenuQuery->delete();

                // 删除实际权限
                $adminRolePermissionQuery->delete();

                // 删除权限策略
                $adminRuleQuery->delete();
            }

            // 验证
            $adminRolePermissionMenuQueryCount = $adminRolePermissionMenuQuery->count();
            $adminRolePermissionQueryCount = $adminRolePermissionQuery->count();
            $adminRuleQueryCount = $adminRuleQuery->count();

            if (0 == $adminRolePermissionMenuQueryCount && 0 == $adminRolePermissionQueryCount && 0 == $adminRuleQueryCount) {
                $values = implode(',', $permission['values']);
                $this->handelMsg("{$role}:{$warehouse} removed permission: {$permission['group']} -> {$row['permissionKey']} -> {$values}");
            }
        }
    }

    private function parseCsv($path)
    {
        //读取数据
        $data = [];
        $file = fopen($path, 'r');
        $headers = fgetcsv($file);

        while ($row = fgetcsv($file)) {
            $data[] = array_combine($headers, $row);
        }
        fclose($file);
        return $data;
    }

    private function findPermission($config, $key)
    {
        // 在配置文件中匹配权限项
        foreach ($config as $groupConfig) {
            foreach ($groupConfig['children'] as $permission) {
                if ($permission['key'] == $key) {
                    $permission['group'] = $groupConfig['key'];
                    return $permission;
                }
            }
        }
        return null;
    }

    private function handelMsg(string $msg, string $type = 'info')
    {
        if ('info' == $type) {
            $this->info($msg);
        } else {
            $this->error($msg);
        }

        Helper::WriteLog('add-permissions-tmp', $msg);
    }
}
