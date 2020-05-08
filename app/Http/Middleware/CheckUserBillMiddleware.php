<?php

/**
 * Created by PhpStorm.
 * User: lihao
 * Date: 2018/6/20
 * Time: 下午6:50
 */

namespace App\Http\Middleware;

use App\BulkOutboundOrder;
use App\Exceptions\LogicException;
use App\Helper;
use App\MessageHelper;
use App\OutboundOrder;
use App\UserArrearageNotice;
use App\UserBill;
use Carbon\Carbon;
use Closure;
use Illuminate\Routing\Route;

class CheckUserBillMiddleware
{
    protected $except = [
        'user.dashboard',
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
        $route = $request->route()->getName();

        if (\Auth::user()->state == 'disabled' && $route != 'user.dashboard') {
            $comment = \Auth::user()->state_comment ?? '账户已禁用';
            Helper::flashMessage($comment, 'danger');
            return redirect()->route('user.dashboard');
        }

        if (in_array($route, $this->except)) {
            return $next($request);
        }

        $userId = \Auth::user()->id;

        // if ($userId == 81712) {
        //     Helper::custom_logs('watch_' . $userId, $request->route()->uri());
        //     Helper::custom_logs('watch_' . $userId, json_encode($request->toArray()));
        // }

        $date = Carbon::now()->subDays(30)->toDateString();

        $flag = false;
        // 是否用账单
        $userBill = UserBill::where('created_at', '<', $date)->where('user_id', $userId)->where('status', 0)->count();
        if ($userBill) {
            Helper::flashMessage('您有未付欠费账单，请及时续费！', 'danger');
            $flag = true;
        }
        Helper::custom_logs('check_bill', 'user_id:' . $userId);

        $message = '';
        //是否有欠费无法发货的大宗订单
        $orders = BulkOutboundOrder::where('user_id', $userId)->where('state', 'waiting_for_ship')
            ->where('updated_at', '<', $date)
            ->get();
        foreach ($orders as $order) {
            if (!isset($order->price_table['sum'])) {
                continue;
            }

            $amount = $order->price_table['sum'];

            if ($order->user->hasEnoughAmount($amount)) {
                continue;
            }

            $message .= '大宗订单:' . $order->orderId . "总金额:" . $amount . ", ";
            Helper::flashMessage('您已欠费，请及时续费！！', 'danger');
            $flag = true;
        }

        //是否有欠费无法发货的小包订单
        $orders = OutboundOrder::where('user_id', $userId)->where('state', 'uncharged')
            ->where('updated_at', '<', $date)
            ->get();
        foreach ($orders as $order) {
            if (!isset($order->price_table['sum'])) {
                continue;
            }

            $amount = $order->price_table['sum'];

            if ($order->user->hasEnoughAmount($amount)) {
                continue;
            }

            $message .= '小包订单:' . $order->orderId . "总金额:" . $amount . ", ";
            Helper::flashMessage('您已欠费，请及时续费！！！', 'danger');
            $flag = true;
        }

        if ($flag) {
            if (!$message) {
                $message = '您有未付欠费账单，请及时续费！';
            } else {
                $message .= "当前账户余额" . \Auth::user()->balance . "，已无法正常发货，请尽快充值。";
            }

            // 判断用户今日是否已发送过欠费站内信通知
            $res = UserArrearageNotice::where('user_id', $userId)->where('created_at', '>=', Carbon::now()->toDateString())->count();
            if ($res == 0) {
                UserArrearageNotice::create(['user_id' => $userId]);
                MessageHelper::sendArrearageNotice($userId, $message);
            }
            return redirect()->route('user.dashboard');
        }

        return $next($request);
    }
}
