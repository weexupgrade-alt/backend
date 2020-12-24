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

        $messageServer = app('message_server')->getUnreadMessageCount(Auth::user()->id);
        $unreadMessageCount = $messageServer ? $messageServer['data'] : 0;
        $amount = UserBill::where('user_id', Auth::user()->id)->where('status', 0)->sum('amount');

        if (\App::getLocale() == 'zh_CN') {
            $notifications = [
                [
                    'title' => '圣诞节&元旦放假通知',
                    'content' => '美国各海外仓放假时间如下：<br>- 美国时间2020年12月24日、31日（北京时间2020年12月25日、2021年1月1日），各渠道暂停取件、仓库暂停出库；<br>- 美国时间2020年12月25日（北京时间12月26日）、2021年1月1日（北京时间1月2日），仓库工作人员放假两天；<br><br>中国公司放假时间如下：<br>- 北京时间2021年1月1日-1月3日，员工放假三天；<br><br>请您提前做好发货安排。至美通值班电话：400-998-2682',
                ],
                [
                    'title' => 'FEDEX与UPS地面渠道加收旺季附加费的通知',
                    'content' => '因旺季运力紧张及受UPS、FEDEX将协助运输新冠疫苗的影响，两快递渠道即日起对我海外仓出库快递加收超规产品的旺季额外附加费，其中：<br>1、包裹最长边超过121cm，或第二长边超过76cm，额外收取旺季附加费3美金；<br>2、包裹实重超过50 LBS，额外收取旺季附加费3美金；<br>3、当330<【长+（宽+高）*2】<=419cm时，额外收取旺季附加费50美金；<br>以上额外旺季附加费不叠加收取，额外附加费收取暂定期为2020年10月4日至2021年1月16日，因我司有豁免权前期未收取，望知悉。',
                ],
                [
                    'title' => '卡车/货柜送仓规则',
                    'content' => "卡车/货柜送仓需至少提前2个工作日发送预约邮件至dispatch@zipto.cn并抄送至销售经理。因未预约而导致的无法入仓（或产生其他费用）由客户自行承担。<br><br>邮件必须包含以下内容：<br>1. 仓库代码或者详细地址<br>2. 至美通WMS系统入库单号<br>3. 柜号（若是散板请写明是散板和对应卡板数）<br>4. 预估送货到仓时间<br>5. 特殊操作要求（例如是否为Live Unloading）<br><br>关于卡车派送（FTL, LTL)送仓要求：<br>1.如果托盘只包含一种SKU，请为其贴上“单一SKU”标签<br>2.用一个托盘运输多个 SKU 时，请将不同的SKU进行物理分隔<br>3.堆放货物时应让至美通箱唛朝外并在托盘外侧的四个侧面贴上至美通入库单",
                ]
            ];
        } else {
            $notifications = [
                [
                    'title' => 'Christmas & New Year Hours of Operation',
                    'content' => 'ZIPTO US locations will be closed on Christmas Day (12/25/2020) and New Year’s Day (1/1/2021). Outbound Shipments will be suspended on 12/24/2020 and 12/31/2020.<br><br>ZIPTO China offices will be closed 1/1/2021 - 1/3/2021 (GMT+8) in observance of the New Year.',
                ],
                [
                    'title' => 'FEDEX与UPS地面渠道加收旺季附加费的通知',
                    'content' => '因旺季运力紧张及受UPS、FEDEX将协助运输新冠疫苗的影响，两快递渠道即日起对我海外仓出库快递加收超规产品的旺季额外附加费，其中：<br>1、包裹最长边超过121cm，或第二长边超过76cm，额外收取旺季附加费3美金；<br>2、包裹实重超过50 LBS，额外收取旺季附加费3美金；<br>3、当330<【长+（宽+高）*2】<=419cm时，额外收取旺季附加费50美金；<br>以上额外旺季附加费不叠加收取，额外附加费收取暂定期为2020年10月4日至2021年1月16日，因我司有豁免权前期未收取，望知悉。',
                ],
                [
                    'title' => '卡车/货柜送仓规则',
                    'content' => "卡车/货柜送仓需至少提前2个工作日发送预约邮件至dispatch@zipto.cn并抄送至销售经理。因未预约而导致的无法入仓（或产生其他费用）由客户自行承担。<br><br>邮件必须包含以下内容：<br>1. 仓库代码或者详细地址<br>2. 至美通WMS系统入库单号<br>3. 柜号（若是散板请写明是散板和对应卡板数）<br>4. 预估送货到仓时间<br>5. 特殊操作要求（例如是否为Live Unloading）<br><br>关于卡车派送（FTL, LTL)送仓要求：<br>1.如果托盘只包含一种SKU，请为其贴上“单一SKU”标签<br>2.用一个托盘运输多个 SKU 时，请将不同的SKU进行物理分隔<br>3.堆放货物时应让至美通箱唛朝外并在托盘外侧的四个侧面贴上至美通入库单",
                ]
            ];
        }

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
        } else {
            $erpAccounts[] = ['name' => '马帮'];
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
