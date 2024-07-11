<?php

namespace App\Traits;

use App\User;
use App\UserEmployee;
use App\Warehouse;
use Illuminate\Support\Facades\Auth;

trait RoleUser
{
    public static function isSpecialAdmin()
    {
        if (Auth::guard('admin')->guest()) {
            return false;
        }

        return in_array(Auth::guard('admin')->user()->username, ["deepdevelop", "james.xu", "hugh.zhang"]);
    }

    public static function isSuperAdmin()
    {
        if (Auth::guard('admin')->guest()) {
            return false;
        }

        $role = Auth::guard('admin')->user()->role;
        if ($role) {
            return $role->isSuperAdmin();
        }

        return false;
    }

    public function can($ability, $currentWarehouse = null)
    {
        if (is_numeric($currentWarehouse)) {
            $currentWarehouse = Warehouse::find($currentWarehouse);
        }

        return $this->hasPermission($ability, $currentWarehouse);
    }

    public function getPermissions($currentWarehouse = null)
    {
        $available = [
            "admin.dashboard",
            "admin.me",
            "admin.login",
            "admin.logout",
            "admin.shipping-channels.all",
            "admin.account.change-password",
            "admin.backend-task.index",
            "admin.backend-task.details",
            "admin.backend-task.active-num",
            "admin.import-82793-bulk-warehouse-entries",
            "admin.import-82793-bulk-outbound-orders"
        ];

        // 指定特殊账号扩展白名单
        if (static::isSpecialAdmin()) {
            $available = array_merge($available, [
                // 分配客户归属
                "admin.admin-users.user-manager",
                // 新建仓库
                "admin.warehouse-address.create",
                "admin.warehouse-address.store",
                // 删除仓库
                "admin.warehouse-address.destroy",
                // 新建渠道
                "admin.shipping-channels.create",
                "admin.shipping-channels.store",
                // 修改渠道
                "admin.shipping-channels.edit",
                "admin.shipping-channels.update",
                // 删除渠道
                "admin.shipping-channels.destroy",
                // 查看操作记录
                "admin.dashboard.revisionable",
                // 退仓入库删除指定Tracking
                "admin.return-plan-entry-tracking.delete",
                // 修改欠费账单备注信息
                "admin.user-statements.bill-edit",
                "admin.user-statements.bill-update",
                // 批量导入OSM
                "admin.import-osm-tracking",
                // 批量提交DHL Manifest
                "admin.submit-dhl-manifest"
            ]);
        }

        if ($this->role) { /** @phpstan-ignore-line */
            $warehouse = $currentWarehouse ?? Warehouse::find($this->default_warehouse);
            $available = array_merge($available, $this->role->getPermissions($warehouse));
        }

        return $available;
    }

    public function hasPermission($permission, $currentWarehouse = null)
    {
        // TODO 2020-03-30 关闭客户账号权限与子账号功能
        if (get_class($this) == User::class) { /** @phpstan-ignore-line */
            return true;
        }

        // 子账号鉴权
        if (get_class($this) == UserEmployee::class) { /** @phpstan-ignore-line */
            if (in_array($permission, $this->getPermissions())) {
                return true;
            }
        }

        if (static::isSuperAdmin() && env('FREE_SUPER_ADMIN')) {
            return true;
        }

        if (in_array($permission, $this->getPermissions($currentWarehouse))) { /** @phpstan-ignore-line */
            return true;
        }

        return false;
    }
}
