<?php

namespace App\Console\Commands\Ones\Acl;

use App\AdminRole;
use App\Helper;
use App\UserEmployee;
use Illuminate\Console\Command;

class UpdateUserEmployeePermission20250306 extends Command
{
    protected $signature = 'ones:permissions:update-user-employee-permissions-20250306';

    protected $description = '更新CLIENT子账户权限';

    protected $confgDuplicates = [];

    public function handle(): void
    {
        // 处理子账户权限
        $employees = UserEmployee::all();
        foreach ($employees as $employee) {
            $employeeCurrentPerm = $employee->permissions;
            Helper::writeLog('update-user-employee-permissions-20250306', "当前子账户 {$employee->id} 权限：" . json_encode($employeeCurrentPerm));
            $this->iteratePermissions($employeeCurrentPerm, config('employee_permissions'));
            $employee->permissions = $employeeCurrentPerm;
            $employee->save();
            Helper::writeLog("update-user-employee-permissions-20250306", "当前子账户 {$employee->id} 更新权限为：" . json_encode($employeeCurrentPerm));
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
