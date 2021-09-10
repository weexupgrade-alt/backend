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
use App\MessageHelper;
use App\OutboundOrder;
use App\UserArrearageNotice;
use App\UserBill;
use App\Http\Controllers\Traits\ResponseJSON;
use Carbon\Carbon;
use Closure;
use Auth;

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

        $route = $request->route()->getName();

        if (Auth::guard('web')->user()->state == 'disabled' && $route != 'user.dashboard') {
            $comment = Auth::guard('web')->user()->state_comment ?? '账户已禁用';
            return $this->response(['redirect' => 'user.dashboard'], $comment, 422);
        }

        if (in_array($route, $this->except)) {
            return $next($request);
        }

        $userId = Auth::guard('web')->user()->id;
        $date = Carbon::now()->subDays(30)->toDateString();
        $fired = false;
        $message = '';

        // TODO
        // 判断用户当前状态
        // $fired = true;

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
