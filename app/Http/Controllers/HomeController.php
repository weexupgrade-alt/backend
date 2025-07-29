<?php

namespace App\Http\Controllers;

use App\Console\Commands\Sys\CalculateUserUncharged;
use App\Http\Controllers\Home\BaseController;
use App\Message;
use App\Models\SystemNotificationRecord;
use App\Models\TemuSkuMap;
use App\Services\Business\Statistics\UserIndexLogic;
use App\Services\Internal\Notify\Feishu;
use App\User;
use App\Helper;
use App\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\App;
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

        $unreadMessageCount = Message::query()
            // @phpstan-ignore-next-line
            ->where('recipient_id', \Auth::user()->id)
            ->where('status', Message::STATUS_UNREAD)
            ->count();
        $unreadMessageCount = min($unreadMessageCount, 99);

        try {
            $notifications = config('system_notification');

            // 先剔除掉过期的通知
            foreach ($notifications as $key => $notification) {
                // 过期的通知不显示
                /** @psalm-suppress InvalidArrayOffset */
                if (isset($notification['end_at'])) {
                    if (strtotime($notification['end_at']) < time()) {
                        unset($notifications[$key]);
                    }
                }
                /** @psalm-suppress InvalidArrayOffset */
                if (isset($notification['start_at'])) {
                    if (strtotime($notification['start_at']) > time()) {
                        unset($notifications[$key]);
                    }
                }
            }

            $notifications = array_values($notifications);

            foreach ($notifications as $key => $notification) {
                // 新增英语通知
                // 首先获取当前语言环境
                $currentLocale = App::getLocale() === 'zh_CN' ? 'cn' : 'en';

                // 查看当前语言环境下是否有可用的通知文本内容
                /** @psalm-suppress InvalidArrayAccess */
                if (!isset($notification['content'][$currentLocale]) || !isset($notification['title'][$currentLocale])) {
                    Feishu::sendNotifyText(
                        "```json" . PHP_EOL .
                        json_encode($notification, JSON_PRETTY_PRINT) . PHP_EOL .
                        '```' . PHP_EOL .
                        // @codingStandardsIgnoreLine
                         PHP_EOL . "👀 通知没有对应的{$currentLocale}语言，现已在该语境下跳过该通知，请进行检查",
                        Feishu::LEVEL_WARN
                    );
                    unset($notifications[$key]);
                    continue;
                }

                // 进行正常的通知整理
                /** @psalm-suppress InvalidArrayAccess */
                $notifications[$key]['content'] = $notification['content'][$currentLocale];
                /** @psalm-suppress InvalidArrayAccess */
                $notifications[$key]['title'] = $notification['title'][$currentLocale];
            }

            $notifications = array_values($notifications);

            // 查询已读情况，返回给前端
            $systemNotificationRecord = SystemNotificationRecord::query()
                ->where('user_id', Auth::user()->id)
                ->get()
                ->pluck('uuid')
                ->toArray();
            // 查询未读情况，返回给前端
            $unreadSystemNotificationRecord = array_values(
                collect($notifications)->pluck('uuid')->diff(collect($systemNotificationRecord))->toArray()
            );
        } catch (\Throwable $e) {
            // 在极端情况下， 忽略通知，保证能够正常进入系统内
            $unreadSystemNotificationRecord = [];
            $systemNotificationRecord = [];
            $notifications = [];

            // @codingStandardsIgnoreLine
            $msg = '系统首页通知初始化失败，请检查通知配置文件， 错误信息：' . $e->getMessage();
            Feishu::sendNotifyText($msg, Feishu::LEVEL_ERROR);
        }
        $compact = compact(
            'unreadMessageCount',
            'balance',
            'credit',
            'notifications',
            'outboundUncharged',
            'outboundCADUncharged',
            'systemNotificationRecord',
            'unreadSystemNotificationRecord'
        );
        // waitingForSortCount 等待分拣数 waitingForShipCount 等待发货数 insufficientStockCount 缺货订单数
        $orderStat = UserIndexLogic::getOrderInfo(Auth::user()->id);
        $returnPlanStat = UserIndexLogic::getReturnPlanInfo((Auth::user()));

        return $this->response(array_merge($compact, $orderStat, $returnPlanStat));
    }

    public function saveSystemNotificationRecord(Request $request)
    {
        $request->validate([
            'uuid' => [
                'required',
                'uuid',
            ]
        ]);

        $uuid = $request->input('uuid');
        $userId = Auth::user()->id;
        $exists = SystemNotificationRecord::query()->where([
            'user_id' => $userId,
            'uuid' => $uuid
        ])->exists();
        if (!$exists) {
            $model = new SystemNotificationRecord();
            $model->user_id = $userId;
            $model->uuid = $uuid;
            $model->save();
        }
        return $this->response([
            'systemNotificationRecord' => SystemNotificationRecord::query()->where('user_id', Auth::user()->id)->get()->pluck('uuid')->toArray()
        ]);
    }

    public function bar()
    {
        $panel = app('user_panel');
        /** @psalm-suppress NoInterfaceProperties */
        $user = $panel->getUser(Auth::user()->id);
        $balance = $user['balance'];
        $credit = $user['credit'];

        $unreadMessageCount = Message::query()
            // @phpstan-ignore-next-line
            ->where('recipient_id', \Auth::user()->id)
            ->where('status', Message::STATUS_UNREAD)
            ->count();
        $unreadMessageCount = min($unreadMessageCount, 99);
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
                'name' => Helper::trans('home.personal-tokens.zipto'),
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

        // 展示temu token
        /** @psalm-suppress NoInterfaceProperties */
        if ($temuUser = TemuSkuMap::where('user_id', Auth::user()->id)->first()) {
            $temuToken = $temuUser->cw_access_token;
            $erpAccounts[] = [
                'name' => 'Temu',
                'token' => $temuToken
            ];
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
                'message' => Helper::trans('home.verify-email.success'),
                'redirect' => 'user.dashboard'
            ], "", 302);
        }
        return $this->response([
            'message' => Helper::trans('home.verify-email.failed')
        ], "");
    }

    public function amazonWarehouses()
    {
        return $this->response(config('amazon_warehouses'));
    }
}
