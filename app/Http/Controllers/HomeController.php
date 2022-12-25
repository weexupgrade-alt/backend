<?php

namespace App\Http\Controllers;

use App\Helper;
use App\Http\Controllers\Home\BaseController;
use App\User;
use App\UserBill;
use App\Warehouse;
use Illuminate\Support\Facades\Auth;
use App\Console\Commands\CalculateUserUncharged;

class HomeController extends BaseController
{
    public function index()
    {
        $panel = app('user_panel');
        $user = $panel->getUser(Auth::user()->id);

        $balance = $user['balance'];
        $credit = $user['credit'];
        $outboundUncharged = CalculateUserUncharged::getUserOutBoundUncharged($user['id']);
        $bulkOutboundUncharged = CalculateUserUncharged::getUserBulkOutBoundUncharged($user['id']);

        $messageServer = app('message_server')->getUnreadMessageCount(Auth::user()->id, 'main', 999, true);
        $unreadMessageCount = $messageServer ? $messageServer['data'] : 0;

        $notifications = [
            [
                'title' => '至美通圣诞·元旦放假通知',
                'content' => '尊敬的至美通客户： <br>年终将至，辞旧迎新。感谢您在这一年里对至美通的支持与理解，我们期待在新的一年里继续与您携手同行。 <br>美国海外仓圣诞节、元旦小长假安排如下： <br>圣诞节：当地时间2022年12月24日-26日（北京时间2022年12月25日-27日）放假三天 <br>元旦：当地时间2022年12月30日-2023年1月2日（北京时间2022年12月31日-2023年1月3日）放假四天 <br>放假期间，至美通美国海外仓暂停收发货。 <br>中国公司元旦小长假安排如下： <br>元旦：2022年12月31日-2023年1月2日放假三天 <br>放假期间至美通上海、深圳仓库暂停收货，客服值班时间为9:00-18:00，无晚班客服值班。 <br>值班电话：400-998-2682 <br>请您根据放假时间提前做好发货安排  <br>至美通供应链<br>2022年12月13日',
            ],
            [
                'title' => '至美通海外仓 2022-2023 年旺季附加费征收通知书',
                'content' => '尊敬的客户：<br>根据 UPS 和FedEx 公司的通知，UPS GROUND 和FedEx GROUND（地面服务） 渠道将继续收取旺季附加费，本次旺季附加费替代原先收取的旺季附加费，两者不叠加。旺季附加费和正常的附加费叠加收取。收费标准如下。<br><br><b>①UPS/FedEx 特殊包裹旺季附加费$7.50</b>，收费时间段2022.10.3-2023.1.15，当包裹属于超长，超重，或者异常包装时加收。<br><u><i>超长：包裹最长边超过 121cm，或第二长边超过 76cm，或【长+2*（宽+高）】超过 267cm；<br>超重：包裹实重超过50 LBS；<br>异形包装：使用木质或者金属包装，圆柱形、L 型等不规则形状，编织袋、木板箱等特殊包装材料以及其他被物流商判定为不符合包装要求的货物。</i></u><br><br><b>②UPS/FedEx 超限旺季附加费$80.00</b>，收费时间段2022.10.3-2023.1.15，当包裹尺寸属于 330<（长+2*（宽+高））≤419cm时，或最长边超过 243cm 时加收。<br><br><b>③UPS/FedEx 超规旺季附加费$470.00</b>，收费时间段2022.10.3-2023.1.15，当票件超出渠道重量限制或规格限制时加收。<br><u><i>包裹重量限制为150磅，规格限制为长+2*(宽+高) ≤ 419cm，最长边≤274cm。</i></u><br><br><b>④UPS住宅地址旺季附加费$2.00</b>，收费时间段2022.10.31-2023.1.15；一件代发订单需加收。<br><br><b>⑤FedEx住宅地址旺季附加费$2.40</b>，收费时间段2022.10.31-2023.1.15；一件代发订单需加收。<br><br>至美通对给您造成的不便深表歉意。如对此次变动有任何疑问，请随时联系您专属的销售经理，至美通将为您竭诚服务。<br><br>至美通供应链<br>2022 年 9 月 22 日',
            ],
            [
                'title' => '2022价格表调整通知',
                'content' => '尊敬的至美通海外仓用户：<br><br>感谢您对至美通长期以来的支持！为了持续提供优质稳定的服务，我们对报价表进行了必要的调整。2021年12月27日（北京时间）起，您可以联系您的专属销售经理获取最新的报价文件，新价格表将于2022年1月5日（北京时间）正式生效。<br><br>顺颂商祺<br><br>至美通供应链<br><br>2021年12月25日',
            ],
            [
                'title' => '卡车/货柜送仓规则',
                'content' => "卡车/货柜送仓需至少提前2个工作日发送预约邮件至dispatch@zipto.cn并抄送至销售经理。因未预约而导致的无法入仓（或产生其他费用）由客户自行承担。<br><br>邮件必须包含以下内容：<br>1. 仓库代码或者详细地址<br>2. 至美通WMS系统入库单号<br>3. 柜号（若是散板请写明是散板和对应卡板数）<br>4. 预估送货到仓时间<br>5. 特殊操作要求（例如是否为Live Unloading）<br><br>关于卡车派送（FTL, LTL)送仓要求：<br>1.如果托盘只包含一种SKU，请为其贴上“单一SKU”标签<br>2.用一个托盘运输多个 SKU 时，请将不同的SKU进行物理分隔<br>3.堆放货物时应让至美通箱唛朝外并在托盘外侧的四个侧面贴上至美通入库单",
            ]
        ];

        // TODO 缺英语通知
        if (\App::getLocale() != 'zh_CN') {
        }

        return $this->response(compact('unreadMessageCount', 'balance', 'credit', 'notifications', 'outboundUncharged', 'bulkOutboundUncharged'));
    }

    public function bar()
    {
        $panel = app('user_panel');
        $user = $panel->getUser(Auth::user()->id);
        $balance = $user['balance'];
        $credit = $user['credit'];

        $messageServer = app('message_server')->getUnreadMessageCount(Auth::user()->id, 'main', 99, true);
        $unreadMessageCount = $messageServer ? $messageServer['data'] : 0;
        return $this->response(compact('unreadMessageCount', 'balance', 'credit'));
    }

    public function confirmClause()
    {
        $user = \Auth::user();
        $user->confirmed_clause = true;
        $user->save();

        $this->response();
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
