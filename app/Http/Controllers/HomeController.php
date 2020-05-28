<?php

namespace App\Http\Controllers;

use App\Helper;
use App\Http\Controllers\Home\BaseController;
use App\User;
use App\UserBill;
use Illuminate\Support\Facades\Auth;

class HomeController extends BaseController
{
    /**
     * Show the application dashboard.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        if (Auth::user()->balance + Auth::user()->credit < 0) {
            request()->session()->flash('message', '余额不足，请充值。');
            request()->session()->flash('alert-class', 'warning');
        }

        $unreadMessageCount = app('message_server')->getUnreadMessageCount(\Auth::user()->id)['data'];
        //欠费计数

        $amount = UserBill::where('user_id', \Auth::user()->id)->where('status', 0)->sum('amount');

        return $this->response(compact('unreadMessageCount', 'amount'));
    }

    public function logout()
    {
        Auth::logout();
        return $this->response(['redirect' => '/login']);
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
