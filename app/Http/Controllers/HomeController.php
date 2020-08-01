<?php

namespace App\Http\Controllers;

use App\Helper;
use App\Http\Controllers\Home\BaseController;
use App\User;
use App\UserBill;
use App\Warehouse;
use Illuminate\Support\Facades\Auth;

class HomeController extends BaseController
{
    public function index()
    {
        $balance = Auth::user()->balance;
        $credit = Auth::user()->credit;

        if ($balance + $credit < 0) {
            return $this->response([], '余额不足，请充值。 ', 422);
        }

        $unreadMessageCount = app('message_server')->getUnreadMessageCount(Auth::user()->id)['data'];
        $amount = UserBill::where('user_id', Auth::user()->id)->where('status', 0)->sum('amount');

        return $this->response(compact('unreadMessageCount', 'amount', 'balance', 'credit'));
    }

    public function warehouses()
    {
        $warehouses = Warehouse::select(['id', 'country', 'code'])->get();
        return $this->response($warehouses);
    }

    public function qiniuToken()
    {
        return $this->response(Helper::qiniuToken());
    }

    public function verifyEmail($token)
    {
        $user = User::where('email_verify_token', $token)->first();

        if ($user) {
            $user->email_verify = 1;
            $user->save();

            $message = '邮箱验证成功';
        } else {
            $message = '邮箱验证失败';
        }

        return $this->response(['redirect' => 'user.dashboard'], $message);
    }
}
