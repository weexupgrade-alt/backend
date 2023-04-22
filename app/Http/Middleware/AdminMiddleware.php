<?php

namespace App\Http\Middleware;

use Auth;
use Closure;
use App\Helper;
use App\Http\Controllers\Traits\ResponseJSON;

class AdminMiddleware
{
    use ResponseJSON;

    protected $except = [
        'admin.dashboard',
        'admin.me',
        'admin.account.change-password',
        'admin.backend-task.active-num',
    ];

    public function handle($request, Closure $next)
    {
        if (Auth::guard('admin')->guest()) {
            return $this->response([], 'Unauthenticated', 401);
        }

        $currentAdmin = Auth::guard('admin')->user();
        $route = $request->route()->getName();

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
        if ($warehouseId && !$currentAdmin->can("admin.warehouse-address.set-default", $warehouseId) && $currentAdmin->default_warehouse != $warehouseId) {
            return $this->response(['redirect' => 'admin.dashboard', 'err' => 'set-warehouse'], '无权限，操作被拒绝，请联系管理员。', 422);
        }

        $route = $request->route()->getName();
        $currentWarehouse = $request->input("warehouseId");

        // 导出Excel的权限独立于查看列表
        if ($request->input("exportExcel", false)) {
            $route .= ".export-excel";
        }

        if (!$currentAdmin->can($route, $currentWarehouse)) {
            return $this->response(['redirect' => 'admin.dashboard', 'err' => 'denied'], '无权限，操作被拒绝，请联系管理员。', 422);
        }

        return $next($request);
    }
}
