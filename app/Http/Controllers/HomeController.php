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
                    'title' => '独立日放假通知',
                    'content' => '尊敬的至美通客户：<br>7月4日（周日）是美国独立日（Independence Day），至美通美国海外仓放假安排如下：<br><br>当地时间7月5日周一（北京时间7月6日周二）：放假一天<br><br>当地时间7月3日周六、7月4日周日：正常休息<br>放假期间，至美通美国海外仓暂停收发货。至美通国内办公室照常办公，其他地区海外仓正常收发货。<br><br>值班电话：400-998-2682',
                ],
                [
                    'title' => '至美通2021报价更新的通知',
                    'content' => '受渠道方价格调整的影响，即日（2021年1月25日）起，我司将对自营渠道，UPS，FedEx，DHL以及USPS的出库费用进行调整，详情请咨询客户经理。',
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
                    'title' => '独立日放假通知',
                    'content' => '尊敬的至美通客户：<br>7月4日（周日）是美国独立日（Independence Day），至美通美国海外仓放假安排如下：<br><br>当地时间7月5日周一（北京时间7月6日周二）：放假一天<br><br>当地时间7月3日周六、7月4日周日：正常休息<br>放假期间，至美通美国海外仓暂停收发货。至美通国内办公室照常办公，其他地区海外仓正常收发货。<br><br>值班电话：400-998-2682',
                ],
                [
                    'title' => '至美通2021报价更新的通知',
                    'content' => '受渠道方价格调整的影响，即日（2021年1月25日）起，我司将对自营渠道，UPS，FedEx，DHL以及USPS的出库费用进行调整，详情请咨询客户经理。',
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
        $warehouses = Warehouse::orderBy('code', 'asc')->get();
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
