<?php

namespace App\Console\Commands\Ones\Acl;

use App\AdminRole;
use App\AdminRolePermission;
use App\Helper;
use Illuminate\Console\Command;
use Lauthz\Models\Rule;

class AddAdminRolePermissionWhichMissing extends Command
{
    protected $signature = 'ones:permissions:add-admin-role-permission-which-missing
        {csv : CSV path} {--save=0}';

    protected $description = 'add admin role permission which missing';

    public function handle()
    {
        $save = (int)$this->option('save');
        $csvPath = base_path($this->argument('csv'));

        $this->handelMsg("start add");
        $this->handelMsg("csv path: {$csvPath}");
        $this->handelMsg("read csv file");
        $csvData = $this->parseCsv($csvPath);

        $this->handelMsg("read csv file done");

        $configPermissions = config('admin_permissions');

        // 提前查询角色数据
        $adminRoles = AdminRole::query()->get();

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
            /** @var AdminRole $adminRole */
            $adminRole = $adminRoles->where('id', $roleId)->first();

            // 匹配配置中的权限项
            $permission = $this->findPermission($configPermissions, $row['permissionKey']);

            $this->handelMsg("{$role}:{$warehouse} add permission: {$row['permissionKey']}");

            if (!$permission) {
                $this->handelMsg("permission not found: {$row['permissionKey']}");
                continue;
            }

            // 构造权限数据结构
            $addPermissions = [];

            $addPermissions[$warehouseId] = [
                [
                    'group' => $permission['group'], // 表示 admin_permissions.php 中「一级权限组」的 key
                    'permission' => $permission['group'], // 这一层级的 permission 表示 admin_permissions.php 中「一级权限组」的 key
                    'admin_attributes' => null, // 保持结构的字段
                    'attributes' => null, // 保持结构的字段
                    'effect' => 'allow', // 保持结构的字段
                    'ismenu' => true, // 保持结构的字段
                    'children' => [ // 表示 admin_permissions.php 中「一级权限组」的的 children
                        [
                            'group' => $permission['group'],
                            'permission' => $permission['key'],
                            'admin_attributes' => null,
                            'attributes' => null,
                            'effect' => 'allow',
                            'ismenu' => true,
                            'children' => array_map(function ($value) use ($permission) {
                                return [
                                    'group' => $permission['group'],
                                    'permission' => $value,
                                    'admin_attributes' => 'r.admin_rule.password_verify == 1',
                                    'attributes' => null,
                                    'effect' => 'allow',
                                    'ismenu' => false,
                                    'children' => [],
                                ];
                            }, $permission['values']),
                        ]
                    ]
                ]
            ];

            if (1 == $save) {
                $adminRole->syncPermissions($addPermissions);
            }

            // 一级级权限层级结构
            $adminRolePermissionFirstMenuQuery = AdminRolePermission::query()->where([
                'group' => $permission['group'],
                'role_id' => $roleId,
                'warehouse_id' => $warehouseId,
                'permission' => $permission['group'],
            ]);

            // 二级权限层级结构
            $adminRolePermissionSecondMenuQuery = AdminRolePermission::query()->where([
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


            // 验证
            $adminRolePermissionFirstMenuCount = $adminRolePermissionFirstMenuQuery->count();
            $adminRolePermissionSecondMenuCount = $adminRolePermissionSecondMenuQuery->count();
            $adminRolePermissionCount = $adminRolePermissionQuery->count();
            $adminRuleQueryCount = $adminRuleQuery->count();

            if (
                0 != $adminRolePermissionFirstMenuCount
                && 0 != $adminRolePermissionSecondMenuCount
                && 0 != $adminRolePermissionCount
                && 0 != $adminRuleQueryCount
            ) {
                $values = implode(',', $permission['values']);
                $this->handelMsg("{$role}:{$warehouse} added permission: {$permission['group']} -> {$row['permissionKey']} -> {$values}");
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
