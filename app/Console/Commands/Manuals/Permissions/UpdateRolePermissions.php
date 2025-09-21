<?php

namespace App\Console\Commands\Manuals\Permissions;

use App\Helper;
use App\UserEmployee;
use Illuminate\Console\Command;

// @codingStandardsIgnoreStart
class UpdateRolePermissions extends Command
{
    protected $signature = 'manuals:permissions:update-role-permissions';

    protected $description = '更新HOST菜单权限和CLIENT子账户权限';

    protected $confgDuplicates = [];

    /**
     * 此脚本只适用更新角色已有但权限不完整的情况，不适用新增权限
     * 更新逻辑：
     * 在 config 文件中，最外层 [key:...,name:...,children:...] 的数组为一个权限大类
     * 其中 children 下又会以 [name:...,values:...] 将多个路由组成一个权限组
     * 如：账号(accounts) 下的 管理员列表 中有两个路由：'admin.admin-users.index'和'admin.admin-users.user-manager'
     * 这时候如果管理员列表中的 values 新增路由如'admin.admin-users.new'，此脚本将判断角色权限是否包含 “管理员列表” 这个权限
     * 如果包含，则更新此权限，否则跳过
     * 例：
     *  [
     *   "accounts": [
     *      "admin.admin-users.index,admin.admin-users.user-manager",
     *       ...
     *  ],
     *  更新为：
     *  [
     *   "accounts": [
     *      "admin.admin-users.index,admin.admin-users.user-manager,admin.admin-users.new",
     *      ...
     *  ],
     */
    public function handle(): void
    {
        // 功能已失效 @wangdeer
        // $roles = AdminRole::all();
        // foreach ($roles as $role) {
        //     $roleCurrentPerm =  $role->permissions;
        //     Helper::writeLog('role_add_permission', "当前角色 {$role->id} 权限：" . json_encode($roleCurrentPerm));
        //     // 角色权限以仓库为单位
        //     foreach ($roleCurrentPerm as $warehouse => &$menu) {
        //         $this->iteratePermissions($menu, config('admin_permissions'));
        //     }
        //     $role->permissions = $roleCurrentPerm;
        //     $role->save();
        //     Helper::writeLog("role_add_permission", "角色 {$role->id} 更新权限为：" . json_encode($roleCurrentPerm));
        // }

        // 处理子账户权限
        $employees = UserEmployee::all();
        foreach ($employees as $employee) {
            $employeeCurrentPerm = $employee->permissions;
            Helper::writeLog('employees_add_permission', "当前子账户 {$employee->id} 权限：" . json_encode($employeeCurrentPerm));
            $this->iteratePermissions($employeeCurrentPerm, config('employee_permissions'));
            $employee->permissions = $employeeCurrentPerm;
            $employee->save();
            Helper::writeLog("employees_add_permission", "当前子账户 {$employee->id} 更新权限为：" . json_encode($employeeCurrentPerm));
        }
    }

    private function iteratePermissions(&$menu, $configPermission)
    {
        $configCollection = collect($configPermission);
        foreach ($menu as $permGroup => &$permItem) {
            $hadPermission = [];
            if (empty($permItem)) {
                // 此大类下的权限为空，跳过
                continue;
            }
            $configGroup = $configCollection->firstWhere('key', $permGroup);
            if (!is_array($configGroup)) {
                // 没有此大类，跳过
                continue;
            }
            $duplicateRoutesArray = $this->getDuplicateRoutes($permGroup, $configCollection);
            $configValues = $configGroup['children'];
            $existsPerm = $permItem;
            foreach ($existsPerm as $perm) {
                foreach ($configValues as $childKey => $childrenValue) {
                    $permExplode = explode(',', $perm);
                    foreach ($permExplode as $permString) {
                        if (in_array($permString, $duplicateRoutesArray) && count($permExplode) != 1) {
                            // 重复出现且不唯一的路由无法判断具体权限，跳过
                            continue;
                        }
                        foreach ($childrenValue['values'] as $childRouteString) {
                            if ($permString == $childRouteString) {
                                $hadPermission[] = join(',', $childrenValue['values']);
                                // 取出已匹配的权限，避免多余循环
                                unset($configValues[$childKey]);
                                // 成功匹配权限组，跳出
                                continue 3;
                            }
                        }
                    }
                }
            }
            // 将重复的权限过滤掉
            $permItem = collect($hadPermission)->unique()->toArray();
        }
    }
    /**
     * 权限配置中包含重复的路由，将重复的找出来，不作为判断权限的依据
     */
    private function getDuplicateRoutes($groupKey, $configCollection)
    {
        if (!isset($this->confgDuplicates[$groupKey])) {
            $children = $configCollection->map(function ($item) {
                return array_column($item['children'], 'values');
            });
            $this->confgDuplicates[$groupKey] = $children->flatten()->duplicates()->toArray();
        }
        return $this->confgDuplicates[$groupKey];
    }
}
// @codingStandardsIgnoreEnd
