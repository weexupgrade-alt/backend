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
use Auth;
use Carbon\Carbon;
use Closure;

class HomeMiddleware
{
    use ResponseJSON;

    protected $except = [
        'user.dashboard',
        'home.me',
        'home.user-statements.bill',
        'home.online-charge.index',
        'home.online-charge.create',
        'home.logout',
        'home.commodities.index',
        'bulk.commodities.index',
        'bulk.index'
    ];

    public function handle($request, Closure $next)
    {
        if (!Auth::guard('web')->check()) {
            return $this->response([], 'Unauthenticated', 401);
        }

        $userId = Auth::guard('web')->user()->id;
        $route = $request->route()->getName();

        $panel = app('user_panel');
        $user = $panel->getUser($userId);

        // 禁止访问
        if (!isset($user) || $user['status'] == 'disabled') {
            $comment = Auth::guard('web')->user()->state_comment ?? '账户已禁用';
            return $this->response(['redirect' => 'user.dashboard'], $comment, 422);
        }

        // 限制访问
        if ($user['status'] == 'limited') {
        }

        if (in_array($route, $this->except)) {
            return $next($request);
        }

        $fired = false;
        $message = '';

        if ($fired) {
            if (!$message) {
                $message = '您有未付欠费账单，请及时续费！';
            } else {
                $message .= "当前账户余额" . Auth::guard('web')->user()->balance . "，已无法正常发货，请尽快充值。";
            }

            // 判断用户今日是否已发送过欠费站内信通知
            $res = UserArrearageNotice::where('user_id', $userId)->where('created_at', '>=', Carbon::now()->toDateString())->count();

            if ($res == 0) {
                UserArrearageNotice::create(['user_id' => $userId]);
                MessageHelper::sendArrearageNotice($userId, $message);
            }

            return $this->response(['redirect' => 'user.dashboard'], $message, 422);
        }

        return $next($request);
    }
}
