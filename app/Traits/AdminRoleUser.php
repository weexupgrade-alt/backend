<?php

namespace App\Traits;

use App\Services\Internal\Notify\Feishu;
use App\Warehouse;
use Casbin\Enforcer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Lauthz\Adapters\DatabaseAdapter;
use Lauthz\Models\Rule;

trait AdminRoleUser
{
    public static function isSpecialAdmin()
    {
        return in_array(Auth::guard('admin')->user()->username, ["deepdevelop", "james.xu", "hugh.zhang"]);
    }

    public static function isSuperAdmin()
    {
        $role = Auth::guard('admin')->user()->role ?? null;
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

        if (null == $currentWarehouse) {
            $currentWarehouse = Warehouse::find($this->default_warehouse);
        }

        return $this->hasPermission($ability, $currentWarehouse);
    }

    public function hasPermission($permission, $currentWarehouse = null)
    {
        if (static::isSuperAdmin() && env('FREE_SUPER_ADMIN')) {
            return true;
        }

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
            "admin.import-82793-bulk-outbound-orders",
            'admin.get-filters.index',
            'admin.mobile.get-login-code',
            'admin.user-statements.get-user-id-from-order-id',
            'admin.backend-task.select-excel-read',//异步轮询接口白名单
            'admin.helper.format-tracking',// 格式化Tracking
            'admin.support-tickets.categories', // 工单分类列表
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

        $adapter = new DatabaseAdapter(new Rule());
        $adapter->setFiltered(true);
        $enforcer = new Enforcer(config('lauthz.basic.model.config_file_path'), $adapter, false);

        // 筛选具体权限的策略，缩小匹配范围
        /** @phpstan-ignore-next-line */
        $enforcer->loadFilteredPolicy(function (Builder $query) use ($currentWarehouse, $permission) {
            $query->whereIn('v0', ['r_test', $this->id, 'r_' . $this->role_id])
                ->whereIn('v1', [0, $currentWarehouse->id, 'r_' . $this->role_id])
                ->whereIn('v2', ['test', $permission])
                ->orWhere('ptype', 'g');
        });

        try {
            if (!\in_array($permission, $available) && !$enforcer->enforce((string)$this->id, (string)$currentWarehouse->id, $permission, $this)) { /** @phpstan-ignore-line */
                return false;
            }
        } catch (\Throwable $th) {
            \App\Helper::writeLog('permission-debug', $th->getMessage());
            Feishu::sendNotifyText($th->getMessage(), Feishu::LEVEL_INFO);
            return true;
        }

        return true;
    }
}
