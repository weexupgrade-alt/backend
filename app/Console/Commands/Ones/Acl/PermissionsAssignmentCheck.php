<?php

namespace App\Console\Commands\Ones\Acl;

use App\AdminRole;
use App\AdminRolePermission;
use App\Helper;
use App\Warehouse;
use Illuminate\Console\Command;

class PermissionsAssignmentCheck extends Command
{
    protected $signature = 'ones:permissions:assignment-check
        {--csv= : CSV path}';

    protected $description = 'permissions assignment check';

    public function handle()
    {
        $csvPath = $this->option('csv') ?? app_path('Console/Commands/Ones/Acl/datas/permissionAssignment.csv');

        $this->handelMsg("start check");
        $this->handelMsg("csv path: {$csvPath}");
        $this->handelMsg("read csv file");
        $csvData = $this->parseCsv($csvPath);
        $this->handelMsg("read csv file done");

        $configPermissions = config('admin_permissions');

        // 缺失的权限
        $missing = [];

        // 多余的权限
        $excess = [];

        foreach ($csvData as $row) {
            // $row 示例
            // [
            //     'group' => '账号',
            //     'permission' => '管理员列表',
            //     'roleWarehouse' => 'ADMIN:SC1',
            //     'assign' => 'Y'
            // ]

            // 解析角色和仓库
            [$role, $warehouse] = explode(':', $row['roleWarehouse']);
            $roleId = $row['roleId'];
            $warehouseId = $row['warehouseId'];

            // 匹配配置中的权限项
            $permission = $this->findPermission($configPermissions, $row['group'], $row['permission']);

            $this->handelMsg("{$role}:{$warehouse} check permission: {$row['group']} -> {$row['permission']}");

            if (!$permission) {
                $missing[] = [
                    'type' => 'permission not found',
                    'role' => $role,
                    'roleId' => $roleId,
                    'warehouse' => $warehouse,
                    'warehouseId' => $warehouseId,
                    'key' => "{$row['group']} -> {$row['permission']}",
                    'name' => $row['permission'],
                ];
                continue;
            }

            // 如果 assign 为 Y 检查权限是否被分配
            if ($row['assign'] === 'Y') {
                if (!$this->permissionExists($roleId, $warehouseId, $permission['key'])) {
                    $missing[] = [
                        'type' => 'missing permission',
                        'role' => $role,
                        'roleId' => $roleId,
                        'warehouse' => $warehouse,
                        'warehouseId' => $warehouseId,
                        'key' => $permission['key'],
                        'name' => $permission['name'],
                    ];
                }

                // 检查依赖权限
                if (!empty($permission['depend_permissions'])) {
                    foreach ($permission['depend_permissions'] as $depend) {
                        if (!$this->permissionExists($roleId, $warehouseId, $depend)) {
                            $missing[] = [
                                'type' => 'missing depend permission',
                                'role' => $role,
                                'roleId' => $roleId,
                                'warehouse' => $warehouse,
                                'warehouseId' => $warehouseId,
                                'key' => $depend,
                                'name' => $depend,
                            ];
                        }
                    }
                }
            } else {
                // 如果 assign 为 N 检查权限是否未被分配
                if ($this->permissionExists($roleId, $warehouseId, $permission['key'])) {
                    $excess[] = [
                        'type' => 'excess permission',
                        'role' => $role,
                        'roleId' => $roleId,
                        'warehouse' => $warehouse,
                        'warehouseId' => $warehouseId,
                        'key' => $permission['key'],
                        'name' => $permission['name'],
                    ];
                }
            }
        }

        $filenameExcess = 'permission_check_excess_' . date('Ymd_His') . '.csv';
        $filenameMissing = 'permission_check_missing_' . date('Ymd_His') . '.csv';
        $pathExcess = storage_path("logs/permission-checks/{$filenameExcess}");
        $pathMissing = storage_path("logs/permission-checks/{$filenameMissing}");

        if (!file_exists(dirname($pathExcess))) {
            mkdir(dirname($pathExcess), 0755, true);
        }

        if (!file_exists(dirname($pathMissing))) {
            mkdir(dirname($pathMissing), 0755, true);
        }

        $fileExcess = fopen($pathExcess, 'w');
        $fileMissing = fopen($pathMissing, 'w');

        // 修改表头为英文
        fputcsv($fileExcess, ['type', 'role', 'roleId', 'warehouse', 'warehouseId', 'permissionKey', 'permissionName']);
        fputcsv($fileMissing, ['type', 'role', 'roleId', 'warehouse', 'warehouseId', 'permissionKey', 'permissionName']);

        // 移除编码转换，直接使用UTF-8
        foreach ($missing as $fileMissingItem) {
            fputcsv($fileMissing, [
                $fileMissingItem['type'],
                $fileMissingItem['role'],
                $fileMissingItem['roleId'],
                $fileMissingItem['warehouse'],
                $fileMissingItem['warehouseId'],
                $fileMissingItem['key'],
                $fileMissingItem['name'],
            ]);
        }

        foreach ($excess as $fileExcessItem) {
            fputcsv($fileExcess, [
                $fileExcessItem['type'],
                $fileExcessItem['role'],
                $fileExcessItem['roleId'],
                $fileExcessItem['warehouse'],
                $fileExcessItem['warehouseId'],
                $fileExcessItem['key'],
                $fileExcessItem['name'],
            ]);
        }

        fclose($fileExcess);
        fclose($fileMissing);

        $this->handelMsg("check result missing generate：{$pathMissing}");
        $this->handelMsg("check result excess generate：{$pathExcess}");
    }

    private function parseCsv($path)
    {
        // 提前查询角色数据
        $roles = AdminRole::query()->get()->pluck('id', 'name')->toArray();

        // 提前查询仓库
        $warehouses = Warehouse::query()->get()->pluck('id', 'code')->toArray();

        $data = [];
        $file = fopen($path, 'r');

        // 读取表头并跳过前两列（分组、权限名称）
        $headers = fgetcsv($file);
        $roleColumns = array_slice($headers, 2);

        while ($row = fgetcsv($file)) {
            $group = $row[0];
            $permission = $row[1];

            // 遍历角色仓库列（从第三列开始）
            foreach ($roleColumns as $index => $roleWarehouse) {
                [$role, $warehouse] = explode(':', $roleWarehouse);

                if (!isset($roles[$role])) {
                    $this->handelMsg("Role {$role} not found", 'error');
                    continue;
                }

                if (!isset($warehouses[$warehouse])) {
                    $this->handelMsg("Warehouse {$warehouse} not found", 'error');
                    continue;
                }

                $roleId = $roles[$role];
                $warehouseId = $warehouses[$warehouse];

                /** @psalm-suppress InvalidOperand */
                $value = $row[$index + 2] ?? 'N'; // 前两列是分组和权限名称

                $data[] = [
                    'group' => $group,
                    'permission' => $permission,
                    'roleId' => $roleId,
                    'warehouseId' => $warehouseId,
                    'roleWarehouse' => $roleWarehouse,
                    'assign' => $value
                ];
            }
        }

        fclose($file);
        return $data;
    }

    private function findPermission($config, $group, $name)
    {
        // 在配置文件中匹配权限项
        foreach ($config as $groupConfig) {
            if ($groupConfig['name'] == $group) {
                foreach ($groupConfig['children'] as $permission) {
                    if ($permission['name'] == $name) {
                        $permission['group'] = $groupConfig['key'];
                        return $permission;
                    }
                }
            }
        }
        return null;
    }

    private function permissionExists($roleId, $warehouseId, $key)
    {
        return AdminRolePermission::query()->where([
            'role_id' => $roleId,
            'warehouse_id' => $warehouseId,
            'permission' => $key
        ])->exists();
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
