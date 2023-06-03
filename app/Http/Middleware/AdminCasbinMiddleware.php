<?php

/*
 * @Author: wangdeer admin@toomore.us
 * @Date: 2023-05-25 11:38:13
 * @Description: Casbin 权限验证
 */

namespace App\Http\Middleware;

use App\AdminRolePermission;
use App\AdminUserPermission;
use Illuminate\Support\Facades\Auth;
use Closure;
use App\Http\Controllers\Traits\ResponseJSON;
use Casbin\Log\Log;
use Illuminate\Http\Request;
use Lauthz\Facades\Enforcer;

class AdminCasbinMiddleware
{
    use ResponseJSON;

    protected $except = [
        'admin.dashboard',
        'admin.me',
        'admin.account.change-password',
        'admin.backend-task.active-num',
    ];

    public function handle(Request $request, Closure $next)
    {
        if (Auth::guard('admin')->guest()) {
            return $this->response([], 'Unauthenticated', 401);
        }

        $currentAdmin = Auth::guard('admin')->user();
        $route = $request->route() instanceof \Illuminate\Routing\Route
                ? $request->route()->getName()
                : null;

        // {{{ 密码不达标准，则强制修改密码
        $passwordVerify = $currentAdmin->password_verify;
        if (1 !== $passwordVerify && !in_array($route, $this->except)) {
            return $this->response(['redirect' => 'admin.account.show-change-password', 'route' => $route, 'password_verify' => $passwordVerify], '您的密码强度还没达到标准，请先修改。', 422);
        }
        // }}}

        $perpage = $request->input("perPage");
        if ($perpage >= 500) {
            return $this->response(['redirect' => 'admin.dashboard', 'err' => 'max-perpage'], 'perpage超过限制，操作被拒绝，请联系管理员。', 400);
        }

        // 没有切换仓库的权限，则不接受修改仓库的传参
        $warehouseId = $request->input("warehouseId");
        if ($warehouseId && !Enforcer::enforce((string)$currentAdmin->id, (string)$currentAdmin->default_warehouse, 'admin.warehouse-address.set-default', $currentAdmin)) { /** @phpstan-ignore-line */
            return $this->response(['redirect' => 'admin.dashboard', 'err' => 'set-warehouse'], '无权限，操作被拒绝，请联系管理员。', 422);
        }
        $currentWarehouse = $warehouseId ?? $currentAdmin->default_warehouse;

        // 导出Excel的权限独立于查看列表
        if ($request->input("exportExcel", false)) {
            $route .= ".export-excel";
        }

        $skip = \array_merge($this->except, [
            "admin.login",
            "admin.logout",
            "admin.shipping-channels.all",
            "admin.backend-task.index",
            "admin.backend-task.details",
            "admin.import-82793-bulk-warehouse-entries",
            "admin.import-82793-bulk-outbound-orders"
        ]);

        if (!\in_array($route, $skip) && !Enforcer::enforce((string)$currentAdmin->id, (string)$currentWarehouse, $route, $currentAdmin)) { /** @phpstan-ignore-line */
            return $this->response(['redirect' => 'admin.dashboard', 'err' => 'denied'], '无权限，操作被拒绝，请联系管理员。', 422);
        }

        // 按权限筛选条件构造查询参数
        $queryAttributes = AdminUserPermission::query()
            ->where([
                ['admin_user_id', $currentAdmin->id],
                ['warehouse_id', $currentWarehouse],
                ['permission', $route],
                ['ismenu', false],
                ['effect', 'allow'],
            ])
            ->orderByDesc('id')
            ->first()
            ->attributes ?? null;

        if (!$queryAttributes) {
            $queryAttributes = AdminRolePermission::query()
            ->where([
                ['role_id', $currentAdmin->role_id],
                ['warehouse_id', $currentWarehouse],
                ['permission', $route],
                ['ismenu', false],
                ['effect', 'allow'],
            ])
            ->orderByDesc('id')
            ->first()
            ->attributes ?? null;
            Log::logPrint('query3', $queryAttributes);
        }

        if ($queryAttributes) {
            Log::logPrint('query4', $queryAttributes);
            $queryAttributes = \explode('&', $queryAttributes);
            foreach ($queryAttributes as $queryAttribute) {
                list($querycolumn, $queryValue) = \explode('=', $queryAttribute);
                $request->offsetSet($querycolumn, $queryValue);
            }
        }

        return $next($request);
    }
}
