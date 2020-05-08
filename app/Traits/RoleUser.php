<?php

namespace App\Traits;

use Auth;
use App\User;

trait RoleUser
{
    public static function isSpecialAdmin()
    {
        if (Auth::guard('admin')->guest()) {
            return false;
        }

        return in_array(Auth::guard('admin')->user()->username, ["deepdevelop", "james.xu", "hugh.zhang"]);
    }

    public function isSuperAdmin()
    {
        if ($this->role) {
            return $this->role->isSuperAdmin();
        }

        return false;
    }

    public function can($ability, $currentWarehouse = null)
    {
        return $this->hasPermission($ability, $currentWarehouse);
    }

    public function hasPermission($permission, $currentWarehouse = null)
    {
        $whiteList = [
            "admin.dashboard",
            "admin.login",
            "admin.logout",
            "admin.account.change-password"
        ];

        // TODO 2020-03-30 关闭客户账号权限与子账号功能
        if (get_class($this) == User::class) {
            return true;
        }

        if ($this->isSuperAdmin() && env('FREE_SUPER_ADMIN')) {
            return true;
        }

        // 指定特殊账号扩展白名单
        if (static::isSpecialAdmin()) {
            $whiteList = array_merge($whiteList, [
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

        // 白名单直接通过
        if (in_array($permission, $whiteList)) {
            return true;
        }

        if ($this->role) {
            $warehouse = $currentWarehouse ?? $this->default_warehouse;
            return $this->role->hasPermission($permission, $warehouse);
        }

        return false;
    }
}
