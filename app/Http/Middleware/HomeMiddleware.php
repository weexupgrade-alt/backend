<?php

/**
 * Created by PhpStorm.
 * User: lihao
 * Date: 2018/6/20
 * Time: 下午6:50
 */

namespace App\Http\Middleware;

use App\BulkOutboundOrder;
use App\Helper;
use App\Http\Controllers\Traits\ResponseJSON;
use App\MessageHelper;
use App\OutboundOrder;
use App\User;
use App\UserArrearageNotice;
use App\UserBill;
use App\Warehouse;
use Auth;
use Carbon\Carbon;
use Closure;

class HomeMiddleware
{
    use ResponseJSON;

    protected $keepAliveUser = [];

    protected $except = [
        'user.dashboard',
        'home.account.confirmed-clause',
        'home.me',
        'home.bar',
        'home.backend-task.active-num',
        'home.account.send-email-code',
        'home.account.change-email',
        'home.account.check-email-verify',
        'home.account.send-email-verify'
    ];

    protected $limitedExcept = [
        'user.dashboard',
        'home.account.confirmed-clause',
        'home.me',
        'home.bar',
        'home.user-statements.bill',
        'home.online-charge.index',
        'home.online-charge.create',
        'home.logout',
        'home.commodities.index',
        'bulk.commodities.index',
        'bulk.index',
        'home.user-statements.bill.export',
        'home.warehouse-address.set-default'
    ];

    protected $cadAccessDeniedRoute = [
        'home.direct-orders.create',
        'home.direct-orders.index',
        'truck.index',
    ];

    public function handle($request, Closure $next)
    {
        if (!Auth::guard('web')->check()) {
            return $this->response([], 'Unauthenticated', 401);
        }
        $limitedExcept = array_merge($this->limitedExcept, $this->except); //应该包含基础的except

        $userId = Auth::guard('web')->user()->id;
        $confirmed = Auth::guard('web')->user()->confirmed_clause;
        $route = $request->route()->getName();
        if (!$confirmed && !in_array($route, $this->except)) {
            return $this->response(['redirect' => 'user.dashboard', 'route' => $route, 'confirmed_clause' => $confirmed], '您还未确认用户协议，请先确认。', 422);
        }

        $emailVerified = Auth::guard('web')->user()->email_verify;
        $emailVeriTimeAfter = Carbon::parse('2017-01-01');
        if (Carbon::parse(Auth::guard('web')->user()->created_at)->gt($emailVeriTimeAfter)) {
            if (1 !== $emailVerified && !in_array($route, $this->except)) {
                return $this->response(['redirect' => 'home.account.show-change-email', 'route' => $route, 'email_verify' => $emailVerified], '您的邮箱还未通过验证，请先验证。', 422);
            }
        }

        $user = Auth::guard('web')->user();

        // 禁止访问
        if ($user->isDisabled()) {
            return $this->response(['redirect' => 'user.dashboard', 'route' => $route], '账户已禁用', 422);
        }

        if (!in_array($userId, $this->keepAliveUser) && $user->isLimited() && !in_array($route, $limitedExcept) && !$request->isMethod('get')) {
            $message = '您有未付账单，请及时续费！';

            // 判断用户今日是否已发送过欠费站内信通知
            $res = UserArrearageNotice::where('user_id', $userId)->where('created_at', '>=', Carbon::now()->toDateString())->count();

            if ($res == 0) {
                UserArrearageNotice::create(['user_id' => $userId]);
                MessageHelper::sendArrearageNotice($userId, $message);
            }

            return $this->response(['redirect' => 'user.dashboard'], $message, 422);
        }
        // 加币仓库下，有些路由不允许访问
        /** @var User $user */
        $warehouseId = $user->default_warehouse;
        $currency = Warehouse::getCurrencyForWarehouseId($warehouseId);
        if (in_array($route, $this->cadAccessDeniedRoute) && $currency == Warehouse::CURRENCY_CAD) {
            return $this->response(['redirect' => 'user.dashboard', 'err' => 'denied', 'route' => $route], '无权限，操作被拒绝，请联系管理员。', 422);
        }

        // 子账户鉴权
        if ($emplyeeToken = Auth::guard('web')->getPayload()['employee_token']) {
            if (!Auth::guard('user_employee')->setToken($emplyeeToken)->check()) {
                return $this->response([], 'Unauthenticated', 401);
            }

            $employeeUser = \Auth::guard('user_employee')->setToken($emplyeeToken)->user();

            if (!$employeeUser['status']) {
                return $this->response(['redirect' => 'user.dashboard', 'route' => $route], '该子账户已禁用', 422);
            }

            if (!$employeeUser->can($route)) {
                return $this->response(['redirect' => 'user.dashboard', 'err' => 'denied', 'route' => $route], '无权限，操作被拒绝，请联系管理员。', 422);
            }
        }

        return $next($request);
    }
}
