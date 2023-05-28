<?php

namespace App\Console\Commands\Manuals;

use App\AdminRole;
use App\Helper;
use Illuminate\Console\Command;

class AddPermissionToRole extends Command
{
    /**
     * 因为可能给多个角色，设置多个权限，所以我考虑传参放在代码中，即要调用时编辑下代码
     */
    protected $signature = "manuals:add-permission-to-role";

    protected $description = '给任意指定角色或所有角色添加指定权限的脚本';

    public function handle()
    {
        // rules: 不填表示读取所有角色
        $rule_ids = [];

        // permisions
        $add_permissions = [
            // 形式类似这样，把一级目录也写上，才能知道要加到哪一个一级目录里面去
            // "return-orders" => ["admin.checked.all"],
            "bulk-warehouse-storages" => ["admin.bulk-warehouse-commodities"]
        ];


        if (count($rule_ids) > 0) {
            $roles = AdminRole::whereIn('id', $rule_ids)->get();
        } else {
            $roles = AdminRole::all();
        }

        foreach ($roles as $role) {
            $current_permission = $role->permissions;
            Helper::writeLog("role_add_permission", "当前角色权限：" . json_encode($current_permission));
            foreach ($current_permission as $warehouse => &$menu) {
                // $menu 指的是 1及目录
                foreach ($add_permissions as $add_menu => $add_item) {
                    if (isset($menu[$add_menu])) { // 如果存在
                        foreach ($add_item as $add_item_name) {
                            // 如果已经有了，就不添加了
                            if (in_array($add_item_name, $menu[$add_menu])) {
                                continue;
                            }

                            // note: 有大宗储位查询权限， 才加上大宗库存列表的权限；
                            // 后面如果有具体的添加逻辑，在这里修改代码
                            //                            if (in_array('admin.return-plan-entry-storage,admin.bulk-warehouse-commodities', $menu[$add_menu])){
                            //                                $menu[$add_menu][] = $add_item_name;
                            //                            }
                        }
                    }
                }
            }
            $role->permissions = $current_permission;
            $role->save();
            Helper::writeLog("role_add_permission", "更新权限为：" . json_encode($current_permission));
        }
    }
}
