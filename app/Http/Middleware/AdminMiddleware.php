<?php

namespace App\Http\Middleware;

use App\AdminUserPermission;
use App\Models\AdminLogin;
use App\Models\AdminVersion;
use App\Services\GeneralParameterValidation\GeneralParameterValidationParams;
use App\Services\Inventory\StorageManager\StorageManager;
use App\AdminRolePermission;
use Closure;
use App\Http\Controllers\Traits\ResponseJSON;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Auth;
use Tymon\JWTAuth\Facades\JWTAuth;

class AdminMiddleware
{
    use ResponseJSON;

    protected $except = [
        'admin.dashboard',
        'admin.me',
        'admin.account.change-password',
        'admin.backend-task.active-num',
    ];

    // 新增一个静默权限列表， 如果此列表中的路由没有权限， 则不会返回错误信息， 也不会跳转到首页
    protected $silentExcept = [
        'admin.reminder-sorting.index',
    ];

    public function handle($request, Closure $next)
    {
        // admin 中间件里面直接调用了一些参数，比如warehouseId, 所以用到的参数这里先验证一下
        Validator::make(
            $request->all(),
            array_merge(
                GeneralParameterValidationParams::$validateWarehouseIdBig['rule']
            )
        )->validate();

        if (Auth::guard('admin')->guest()) {
            return $this->response([], 'Unauthenticated', 401);
        }

        /**
         * @var \App\AdminUser $currentAdmin
         */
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
        if ($warehouseId && !$currentAdmin->can("admin.warehouse-address.set-default", $warehouseId) && $currentAdmin->default_warehouse != $warehouseId) {
            return $this->response(['redirect' => 'admin.dashboard', 'err' => 'set-warehouse'], '无权限，操作被拒绝，请联系管理员。', 422);
        }

        $currentWarehouse = $request->input("warehouseId") ?? $currentAdmin->default_warehouse;

        // 导出Excel的权限独立于查看列表
        if ($request->input("exportExcel", false)) {
            $route .= ".export-excel";
        }

        if (!$currentAdmin->can($route, $currentWarehouse)) {
            // 如果没有权限，那么查看下当前路由是否处于权限静默列表，如果在的话 返回409 不做任何处理
            if (in_array($route, $this->silentExcept)) {
                return $this->response([], '', 409);
            }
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
        }

        if ($queryAttributes) {
            $queryAttributes = \explode('&', $queryAttributes);
            foreach ($queryAttributes as $queryAttribute) {
                list($querycolumn, $queryValue) = \explode('=', $queryAttribute);
                $request->offsetSet($querycolumn, $queryValue);
            }
        }

        if ($this->uniqueLogin($currentAdmin, $request)) {
            return $this->response([], '您已在另一台设备上登录，您已被登出', 401);
        }

        return $next($request);
    }


    /**
     * 管理员唯一性登录
     * return bool
     */
    public function uniqueLogin($admin, $request)
    {
        $source = $request->headers->get('Zipto-Source') == 'PDA' ? 'App' : 'Web';
        $login = AdminLogin::firstWhere(['admin_id' => $admin['id'], 'source' => $source]);
        if (!$login) {
            return false;
        }
        $payload = JWTAuth::setToken($request->bearerToken())->getPayload();
        JWTAuth::unsetToken();
        // 校验jwt是否过期的同时校验jwt是否同一个
        if (strtotime($login->last_login) > $payload['iat'] || $login->jwt_id != $payload['jti']) {
            return true;
        }
        return false;
    }
}
