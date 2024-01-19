<?php

namespace App\Console\Commands\Ones\Temp\Permissions;

use App\AdminRole;
use App\Helper;
use App\UserEmployee;
use Illuminate\Console\Command;

class AddAdminPermissions1222 extends Command
{
    protected $signature = 'ones:temp:permissions:add-admin-permissions1222';

    protected $description = '临时处理Admin菜单权限和子账户权限';

    public function handle(): void
    {
        // 拿取所有角色，查看如果角色之前有查看大宗单详情权限的话，默认给这个加上
        $roles = AdminRole::all();

        foreach ($roles as $role) {
            $current_permission = $role->permissions;
            Helper::writeLog('role_add_permission', "当前角色 {$role->id} 权限：" . json_encode($current_permission));
            foreach ($current_permission as $warehouse => &$menu) {
                // 所有仓库都要过滤一遍
                if (isset($menu['bulk-outbound-orders'])) {
                    if (in_array('admin.bulk-outbound-orders.show', $menu['bulk-outbound-orders'])) {
                        // 有大宗单详情权限，那么删除此权限，给完整权限加上
                        // 删除原本权限
                        $key = array_search('admin.bulk-outbound-orders.show', $menu['bulk-outbound-orders']);
                        unset($menu['bulk-outbound-orders'][$key]);

                        // 完整权限加上
                        $menu['bulk-outbound-orders'][] = 'admin.bulk-outbound-orders.show,admin.bulk-outbound-orders.get-box-page-data';
                    }
                }
            }
            $role->permissions = $current_permission;
            $role->save();
            Helper::writeLog("role_add_permission", "角色 {$role->id} 更新权限为：" . json_encode($current_permission));


            // 处理子账户权限
            // 子账户这里需要处理两个权限， 1. 查看，2.修改，这两处都用到了 show这个权限，所以这两个地方都加上更合适
            $employees = UserEmployee::all();

            foreach ($employees as $employee) {
                // 每个子账户都要过滤一遍
                $current_permission = $employee->permissions;
                Helper::writeLog('employees_add_permission', "当前子账户 {$employee->id} 权限：" . json_encode($current_permission));
                foreach ($current_permission as $menu2 => $permissionItem) {
                    if ($menu2 == 'bulk-outbound-orders') {
                        if (in_array('bulk.outbound-orders.show', $permissionItem)) {
                            // 有大宗单详情权限，那么删除此权限，给完整权限加上
                            // 删除原本权限
                            $key = array_search('bulk.outbound-orders.show', $permissionItem);
                            unset($permissionItem[$key]);

                            // 完整权限加上
                            $permissionItem[] = 'bulk.outbound-orders.show,bulk.outbound-orders.get-box-page-data';
                            $current_permission[$menu2] = array_values($permissionItem);
                        }
                        $updatePermission = 'bulk.commodities.index,bulk.amazon-warehouses,bulk.outbound-orders.show,';
                        $updatePermission .= 'bulk.outbound-orders.update,bulk.outbound-orders.destroy,bulk.outbound-orders.edit';
                        if (in_array($updatePermission, $permissionItem)) {
                            // 删除原本权限
                            $key = array_search($updatePermission, $permissionItem);
                            unset($permissionItem[$key]);

                            // 完整权限加上
                            $newUpdatePermission = $updatePermission . ',bulk.outbound-orders.get-box-page-data';
                            $permissionItem[] = $newUpdatePermission;
                            $current_permission[$menu2] = array_values($permissionItem);
                        }
                    }
                }
                $employee->permissions = $current_permission;
                $employee->save();
                Helper::writeLog("employees_add_permission", "当前子账户 {$employee->id} 更新权限为：" . json_encode($current_permission));
            }
        }
    }
}
