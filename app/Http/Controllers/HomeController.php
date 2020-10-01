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

        $notifications = [
            [
                'title' => '至美通海外仓与Wayfair完成系统直连',
                'content' => '系统直连后，至美通海外仓WMS系统可自动拉取Wayfair订单信息，免去卖家手动创建出库订单的人工成本、提高工作效率、提升订单准确率。',
            ],
            [
                'title' => '至美通国庆/中秋放假通知',
                'content' => "至美通中国公司将于10月1日至10月8日放假八天，10月9日（星期五）起正常上班。<br><br> 放假期间：<br> 至美通各海外仓不放假、正常发货 <br> 至美通客服采取值班制、销售正常上班 <br>客服值班电话：400-998-2682",
            ]
        ];

        return $this->response(compact('unreadMessageCount', 'amount', 'balance', 'credit', 'notifications'));
    }

    public function personalTokens()
    {
        $erpAccounts = [
            [
                'name' => '至美通',
                'token' => Auth::user()->api_token
            ],
        ];

        if (Auth::user()->erp_name) {
            $account = [
                'name' => Auth::user()->erp_name,
                'client_id' => Auth::user()->erp_account_id,
                'token' => Auth::user()->erp_access_token,
            ];

            if (Auth::user()->erp_name == User::ERP_MABANG) {
                $account['name'] = '马帮';
            }

            $erpAccounts[] = $account;
        }

        return $this->response($erpAccounts);
    }

    public function warehouses()
    {
        $warehouses = Warehouse::all();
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
