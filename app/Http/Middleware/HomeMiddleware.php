<?php

/**
 * Created by PhpStorm.
 * User: lihao
 * Date: 2018/6/20
 * Time: 下午6:50
 */

namespace App\Http\Middleware;

use App\Helper;
use App\Http\Controllers\Traits\ResponseJSON;
use App\MessageHelper;
use App\UserArrearageNotice;
use App\UserEmployee;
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
        'home.backend-task.select-excel-read',
        'home.account.send-email-code',
        'home.account.change-email',
        'home.account.check-email-verify',
        'home.account.send-email-verify',
        'home.save.system.notification.record',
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
        'home.user-statements.bill.export',
        'home.warehouse-address.set-default',
        'home.offline-charge.store',
        'home.offline-charge.bank-accounts',
        'home.offline-charge.resubmit',
        'home.offline-charge.update',
        'home.offline-charge.confirm',
        'home.offline-charge.revert',
        'home.offline-charge.destroy',
        'home.charge-orders.index',
        'home.charge-orders.show',
        'home.charge-orders.apply-invoice'
    ];

    public function handle($request, Closure $next)
    {
        if (!Auth::guard('web')->check()) {
            return $this->response([], Helper::trans('auth.common.unauthenticated'), 401);
        }
        $limitedExcept = array_merge($this->limitedExcept, $this->except); //应该包含基础的except

        $userId = Auth::guard('web')->user()->id;
        $confirmed = Auth::guard('web')->user()->confirmed_clause;
        $route = $request->route()->getName();
        if (!$confirmed && !in_array($route, $this->except)) {
            return $this->response(['redirect' => 'user.dashboard', 'route' => $route, 'confirmed_clause' => $confirmed], Helper::trans('home-middleware.handle.unconfirmed-clause'), 422);
        }

        $emailVerified = Auth::guard('web')->user()->email_verify;
        $emailVeriTimeAfter = Carbon::parse('2017-01-01');
        if (Carbon::parse(Auth::guard('web')->user()->created_at)->gt($emailVeriTimeAfter)) {
            if (1 !== $emailVerified && !in_array($route, $this->except)) {
                return $this->response(['redirect' => 'home.account.show-change-email', 'route' => $route, 'email_verify' => $emailVerified], Helper::trans('home-middleware.handle.unverified-email'), 422);
            }
        }

        $user = Auth::guard('web')->user();

        // 禁止访问
        if ($user->isDisabled()) {
            return $this->response(['redirect' => 'user.dashboard', 'route' => $route], Helper::trans('home-middleware.handle.account-disabled'), 422);
        }

        if (!in_array($userId, $this->keepAliveUser) && $user->isLimited() && !in_array($route, $limitedExcept) && !$request->isMethod('get')) {
            $message = Helper::trans('home-middleware.handle.unpaid-bill');

            // 判断用户今日是否已发送过欠费站内信通知
            $res = UserArrearageNotice::where('user_id', $userId)->where('created_at', '>=', Carbon::now()->toDateString())->count();

            if ($res == 0) {
                UserArrearageNotice::create(['user_id' => $userId]);
                MessageHelper::sendArrearageNotice($userId, $message);
            }

            return $this->response(['redirect' => 'user.dashboard'], $message, 422);
        }

        // 子账户鉴权
        if ($emplyeeToken = UserEmployee::getUserEmployeeToken()) {
            if (!Auth::guard('user_employee')->setToken($emplyeeToken)->check()) {
                return $this->response([], Helper::trans('auth.common.unauthenticated'), 401);
            }

            $employeeUser = \Auth::guard('user_employee')->setToken($emplyeeToken)->user();

            if (!$employeeUser['status']) {
                return $this->response(['redirect' => 'user.dashboard', 'route' => $route], Helper::trans('home-middleware.handle.subaccount-disabled'), 422);
            }

            if (!$employeeUser->can($route)) {
                return $this->response(['redirect' => 'user.dashboard', 'err' => 'denied', 'route' => $route], Helper::trans('home-middleware.handle.permission-denied'), 422);
            }
        }

        return $next($request);
    }
}
