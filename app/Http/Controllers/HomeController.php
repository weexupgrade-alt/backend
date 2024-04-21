<?php

namespace App\Http\Controllers;

use App\Console\Commands\Sys\CalculateUserUncharged;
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
        $panel = app('user_panel');
        $user = $panel->getUser(Auth::user()->id);

        $balance = $user['balance'];
        $credit = $user['credit'];
        $outboundUncharged = CalculateUserUncharged::getUserOutBoundUncharged($user['id']);
        $outboundCADUncharged = CalculateUserUncharged::getUserOutBoundCADUncharged($user['id']);
        $bulkOutboundUncharged = CalculateUserUncharged::getUserBulkOutBoundUncharged($user['id']);
        $bulkOutboundCADUncharged = CalculateUserUncharged::getUserBulkOutBoundCADUncharged($user['id']);

        $messageServer = app('message_server')->getUnreadMessageCount(Auth::user()->id, 'main', 999, true);
        $unreadMessageCount = $messageServer ? $messageServer['data'] : 0;

        $notifications = [
            [
                'title' => '至美通2024年五一放假通知',
                'content' => '至美通2024年五一放假通知<br><br>

                尊敬的至美通客户：  <br><br>
                
                至美通中国公司放假安排为：5月1日（周三）至5日（周日）放假调休，共5天。4月28日（周日）、5月11日（周六）上班。<br><br>
                
                放假期间：<br>
                至美通深圳、长沙、宁波、上海、郑州仓库暂停收货；各海外仓正常发货（当地时间周一至周五）。  <br>
                客服正常值班（北京时间早9点至晚5点），晚班客服暂停。<br><br>
                  
                请您根据放假时间提前做好发货安排，放假值班电话：400-998-2682。<br><br> 
                
                至美通供应链<br>
                2024年4月16日',
                'end_at' => '2024-05-06'
            ],
            [
                'title' => '至美通WMS系统停机更新通知',
                'content' => '至美通WMS系统停机更新通知<br><br>

                尊敬的至美通客户：<br><br>
                
                为了提升系统性能，更好地为广大客户服务，我司将于北京时间2024年4月21日19:30—4月21日23:30进行WMS系统例行停机维护。<br><br>
                
                至美通WMS系统维护期间，将无法访问服务器，API数据传输将暂停。使用ERP做单的客户应暂停订单提交，直至维护结束。请各司提前做好相关工作安排。<br><br>
                
                如给您带来不便，敬请谅解。衷心感谢您的理解与支持。<br><br>
                
                至美通<br>
                2024年4月15日',
                'end_at' => '2024-04-22'
            ],
            [
                'title' => '至美通芝加哥一号仓库收件地址更新通知',
                'content' => '至美通芝加哥一号仓库收件地址更新通知<br><br>
 
                尊敬的至美通客户： <br><br>
                 
                感谢您长期以来对至美通海外仓的支持与信任！因仓库收货需要，芝加哥一号仓（系统代码US-IL1）的收件人和收件地址正式更新。新收件地址如下：<br><br>
                 
                收件人：ZIPTO+客户ID<br>
                地址1：1111 W 35th St<br>
                地址2：Dock 21<br>
                城市：Chicago<br>
                州：IL<br>
                邮编：60609<br>
                联系电话：+01（773）940-2691<br><br>
                 
                请注意：即日起请使用最新收件人和收件地址发送货物。 <br><br>
                 
                需要了解更加详细的信息请咨询您的至美通销售经理。 <br><br>
                 
                顺颂商祺 <br><br>
                 
                至美通供应链 <br>
                2024年03月27日 ',
            ],
            [
                'title' => '至美通2024年清明节放假通知',
                'content' => '至美通2024年清明节放假通知<br><br>

                尊敬的至美通客户：  <br>
                  
                至美通中国公司清明节放假安排为：2024年4月4日（周四）至4月6日（周六）放假调休，共3天。4月7日（周日）上班。<br>
                放假期间：<br>
                至美通深圳、长沙、宁波、上海、郑州仓库暂停收货；各海外仓正常发货（当地时间周一至周五）。  <br>
                客服正常值班（北京时间早9点至晚5点），晚班客服暂停。<br><br>
                  
                请您根据放假时间提前做好发货安排，放假值班电话：400-998-2682。 <br><br>
                
                至美通供应链<br>
                2024年3月21日',
                'end_at' => '2024-04-08'
            ],
            [
                'title' => 'NC1搬迁通知',
                'content' => '尊敬的至美通客户：<br><br>

                您好！感谢您长期以来对至美通海外仓的支持与信任。因我司业务发展需要，美东北卡一号仓（系统代码NC1）将于美国时间2024年1月2日搬迁至新的地址。地址变更如下：<br><br>
         
                NC1新地址：2011 Nevada Blvd, Charlotte, NC 28273。<br><br>
         
                美东新仓将于2024年1月2日正式投入使用，请各位客户根据自身安排适时启用新地址作为收件地址。美国时间2023年12月31日后，旧仓地址将无法接收任何货物。在途货物如无法更改地址，请及时联系您的至美通销售经理。<br><br>
         
                特此通知。给您带来的不便之处，敬请谅解！<br><br>
         
                顺颂商祺<br>
                至美通供应链',
                'end_at' => '2024-03-01'
            ],
            [
                'title' => 'UPS、FedEx补收异形件附加费通知',
                'content' => '尊敬的至美通客户：<br>
                您好，2023年UPS、FedEx账单中开始对部分订单补扣异形件附加费，具体收费详情可联系对应的业务经理咨询。<br>
                为降低异形件附加费产生的风险，请贵司在国内头程发货前注意外包装方式，避免使用圆柱形等不规则包装；同时尾程一票多件订单下单时可选择添加纸箱包装。<br>
                至美通祝您工作顺利、生活愉快！',
            ],
            [
                'title' => '暂停提交CEVA订单及发货通知',
                'content' => '尊敬的至美通客户：<br><br>

                因CEVA物流系统出现技术故障，为确保我司客户的货物安全，请您从即日起暂停提交该渠道（渠道代码：ZIPTO_HD_LTL）订单，该渠道恢复时间另行通知。<br><br>

                若贵司有CEVA发货需求，请联系您的至美通销售经理进行渠道切换。<br><br>

                如给您带来不便，敬请谅解。衷心感谢您的理解与支持。<br><br>

                顺颂商祺<br><br>

                至美通供应链<br>
                2023年10月27日',
            ],
            [
                'title' => '纯电池产品不可使用至美通退件Label公告',
                'content' => '尊敬的至美通海外仓用户：<br><br>

                感谢您长期以来对至美通的支持！根据相关部门的规定，我们需要通知您，从现在开始，我们将不再接受使用至美通退货标签来处理所有纯电产品的退货。如果您需要退回这些产品，请使用第三方退货面单，并将货物寄至IL1仓库。我们的仓库将按常规程序接收和处理这些退货。如果您坚持使用至美通的退货标签进行纯电产品的退货，可能会导致拒收、检查或销毁，此时至美通将不承担责任，并可能追加危险品附加费。请务必了解这些信息。<br><br>

                再次感谢您的合作与支持。<br><br>

                顺祝商祺，<br><br>

                至美通供应链<br>
                2023年10月26日',
            ],
            [
                'title' => '至美通加拿大仓WMS系统正式上线加币计费通知',
                'content' => '尊敬的至美通客户：<br><br>

                感谢您对至美通长期以来的支持！至美通加拿大仓WMS系统正式上线加币计费，系统仓库代码为"CA-ON1"。加拿大仓采用加币计费，请贵司提供水单充值时说明入账币种。账户里美元余额和加币余额独立扣费，不同币种余额无法相互转换。请悉知。<br><br>

                顺颂商祺<br><br>

                至美通供应链<br>
                2023年09月12日',
            ],
            [
                'title' => '加拿大仓头程一箱多件开箱清点费收取通知',
                'content' => '尊敬的至美通客户：<br><br>

                感谢您对至美通长期以来的支持！因加拿大人工成本的持续上涨，加拿大仓（ON1仓）旺季对于一件代发与平台自提业务的一箱多件的头程开箱清点操作将加收0.3加币/件的清点费。收费开始时间为北京时间2023年9月10日之后到达仓库的一箱多件的头程。结束时间为北京时间2023年12月31日。<br><br>

                需要了解更加详细的收费信息请咨询您的销售经理。<br><br>

                顺颂商祺<br><br>

                至美通供应链<br>
                2023年09月05日',
            ],
            [
                'title' => '业务名称“三方面单”改为“平台自提”通知',
                'content' => '尊敬的至美通客户： <br><br>感谢您对至美通长期以来的支持！为了持续提供优质稳定的服务，我司对由平台提供物流面单进行发货的业务名称（例如Wayfair、Homedepot、Overstock平台发货模式）进行了必要的调整。<br><br>从即日起业务名称“三方面单”统一改为“平台自提”。系统内创建大宗订单出库渠道“三方面单（上传）”改为“平台自提（上传）”，“三方面单（直连）”改为“平台自提（直连）”。请在创建系统订单和查询报价表报价时注意所选择的业务名称。<br><br>顺颂商祺<br><br>至美通供应链<br>2023年07月12日',
            ],
            [
                'title' => '2023价格表调整通知',
                'content' => '尊敬的至美通海外仓用户：<br><br>感谢您对至美通长期以来的支持！为了持续提供优质稳定的服务，我们对报价表进行了必要的调整。2023年1月1日（北京时间）起，您可以联系您的专属销售经理获取最新的报价文件，新价格表将于2023年1月5日（北京时间）正式生效。<br><br>顺颂商祺<br><br>至美通供应链<br><br>2023年1月1日',
            ],
            [
                'title' => '至美通海外仓 2022-2023 年旺季附加费征收通知书',
                'content' => '尊敬的至美通海外仓用户：<br><br>根据 UPS 和FedEx 公司的通知，UPS GROUND 和FedEx GROUND（地面服务） 渠道将继续收取旺季附加费，本次旺季附加费替代原先收取的旺季附加费，两者不叠加。旺季附加费和正常的附加费叠加收取。收费标准如下。<br><br>①UPS/FedEx 特殊包裹旺季附加费$4.10，收费开始时间2023.1.18，当包裹属于超长，超重，或者异常包装时加收。<br>超长：包裹最长边≥ 121cm且≤243CM，或第二长边＞ 76cm，或【长+2*（宽+高）】≥266cm；<br>超重：包裹实重＞22500G；<br>异形包装：使用木质或者金属包装，圆柱形、L 型等不规则形状，编织袋、木板箱等特殊包装材料以及其他被物流商判定为不符合包装要求的货物。<br><br>②UPS/FedEx 超限旺季附加费$47.00，收费开始时间2023.1.18，当包裹尺寸属于 330<（长+2*（宽+高））＜419cm时，或最长边＞243cm 时加收。<br><br>收取截止时间待定，具体由渠道方通知。至美通对给您造成的不便深表歉意。如对此次变动有任何疑问，请随时联系您专属的销售经理，至美通将为您竭诚服务。<br><br>顺颂商祺<br><br>至美通供应链<br>2023 年 1 月 1 日',
            ],
            [
                'title' => '卡车/货柜送仓规则',
                'content' => '尊敬的至美通海外仓用户：<br><br>请按照《ZIPTO海外仓预约邮件》指引文本中的注意事项进行提柜/送仓预约，以获得最佳的服务体验。预约文本可联系客户群内客服查阅。<br>如果没有遵循注意事项及时预约导致无法提/送柜（例如仓库无预约不能入仓），或者产生其他费用（例如未及时通知提柜产生滞箱费），我司将不予承担。<br><br>顺颂商祺<br><br>至美通供应链<br>2023 年 1 月 1 日',
            ]
        ];

        // TODO 缺英语通知
        if (\App::getLocale() != 'zh_CN') {
        }

        foreach ($notifications as $key => $notification) {
            // 过期的通知不显示
            if (isset($notification['end_at'])) {
                if (strtotime($notification['end_at']) < time()) {
                    unset($notifications[$key]);
                }
            }
        }
        $notifications = array_values($notifications);

        return $this->response(compact('unreadMessageCount', 'balance', 'credit', 'notifications', 'outboundUncharged', 'bulkOutboundUncharged', 'outboundCADUncharged', 'bulkOutboundCADUncharged'));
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

        if (Auth::user()->erp_name && Auth::user()->erp_name != User::ERP_MABANG) {
            $account = [
                'name' => Auth::user()->erp_name,
                'client_id' => Auth::user()->erp_account_id,
                'token' => Auth::user()->erp_access_token,
            ];
            $erpAccounts[] = $account;
        }

        return $this->response($erpAccounts);
    }

    public function warehouses()
    {
        $warehouses = Warehouse::getActiveWarehouses();
        return $this->response($warehouses);
    }

    public function verifyEmail($token)
    {
        $user = User::where('email_verify_token', $token)->first();
        if ($user) {
            $user->email_verify = 1;
            $user->save();
            return $this->response([
                'message' => '邮箱验证成功',
                'redirect' => 'user.dashboard'
            ], "", 302);
        }
        return $this->response([
            'message' => '邮箱验证失败'
        ], "");
    }
}
