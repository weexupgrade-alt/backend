<?php

namespace App;

use Illuminate\Support\Facades\App;

class MessageHelper
{
    public static function createInsufficientBalanceMessage($toUser)
    {
        $messageServer = app('message_server');

        $messageServer->createMessage([
            'content' => [
                'template' => 'insufficient_balance',
                'params' => ['user_id' => $toUser->id],
            ],
            'target_type' => 'user',
            'targets' => [$toUser->id],
            'sender_id' => 'system',
        ]);
    }

    public static function createLowerThanBalanceMessage($userId, $balance)
    {
        self::sendMessage(
            'setting_insufficient_balance',
            $userId,
            ['balance' => $balance]
        );
    }

    public static function createInsufficientBalanceDelivery($userId, $amount, $orderId, $orderamount)
    {
        self::sendMessage(
            'insufficient_balance_delivery',
            $userId,
            [
                'amount' => $amount,
                'orderId' => $orderId,
                'orderamount' => $orderamount,
            ]
        );
    }

    public static function createLowerThanStorageMessage($userId, $sku, $count, $warehouseId)
    {
        self::sendMessage(
            'setting_sku_insufficient',
            $userId,
            [
                'sku' => $sku,
                'count' => $count,
                'warehouse_id' => $warehouseId,
            ]
        );
    }

    public static function createInsufficientStorageMessage($userId, $sku, $warehouseId)
    {
        self::sendMessage(
            'sku_insufficient',
            $userId,
            ['sku' => $sku],
            $warehouseId
        );
    }

    public static function createNewSupportTicketReplyMessage($userId)
    {
        static::sendMessage(
            'new_support_ticket_reply',
            $userId,
            ['user_id' => $userId]
        );
    }

    public static function createEntryReceivedMessages($userId, $entryId, $warehouseId)
    {
        static::sendMessage(
            'entry_received',
            $userId,
            ['entry_id' => $entryId],
            $warehouseId
        );
    }

    public static function createBulkOutboundOrderSubBoxMessage($userId, $orderId, $warehouseId)
    {
        static::sendMessage(
            'bulk_order_sub_box_processed',
            $userId,
            ['order_id' => $orderId],
            $warehouseId
        );
    }

    public static function createReturnPlanErrorCreatedMessage($userId, $entryId, $warehouseId)
    {
        static::sendMessage(
            'return_plan_error_created',
            $userId,
            ['entry_id' => $entryId],
            $warehouseId
        );
    }

    public static function createBulkOutboundOrderShippedMessage($userId, $orderId, $warehouseId)
    {
        static::sendMessage(
            'bulk_order_shipped',
            $userId,
            ['order_id' => $orderId],
            $warehouseId
        );
    }

    public static function createBulkOutboundOrderReadyShippedMessage($userId, $orderId, $orderAmount, $userAmount, $warehouseId)
    {
        static::sendMessage(
            'bulk_order_reay_to_shipping',
            $userId,
            [
                'orderId' => $orderId,
                'orderAmount' => $orderAmount,
                'userAmount' => $userAmount,
            ],
            $warehouseId
        );
    }

    public static function createBulkOutboundOrderWaitShippedMessage($userId, $orderId, $orderAmount, $day)
    {
        static::sendMessage(
            'bulk_order_wait_to_shipping',
            $userId,
            [
                'orderId' => $orderId,
                'orderAmount' => $orderAmount,
                'day' => $day,
            ]
        );
    }

    public static function sendRewardNotice($userId)
    {
        static::sendMessage(
            'send_reward',
            $userId,
            []
        );
    }

    public static function sendSupportNotice($userId)
    {
        static::sendMessage(
            'support_notice',
            $userId,
            []
        );
    }

    public static function sendArrearageNotice($userId, $message)
    {
        static::sendMessage(
            'arrearage_notice',
            $userId,
            ['message' => $message]
        );
    }

    public static function createReturnPlanProcessedMessage($userId, $entryId, $warehouseId)
    {
        static::sendMessage(
            'return_plan_processed',
            $userId,
            ['plan_id' => $entryId],
            $warehouseId
        );
    }

    public static function notifyShippingChannelChanged($userId, $orderId, $tracking, $warehouseId)
    {
        static::sendMessage(
            'shipping_channel_changed',
            $userId,
            [
                'order_id' => $orderId,
                'tracking' => $tracking,
            ],
            $warehouseId
        );
    }

    public static function notifyReturnPlanLoggedEntryCreated($userId, $tracking, $entryId, $warehouseId)
    {
        static::sendMessageToAdmin(
            'return_plan_logged_entry_created',
            [
                'user_id' => $userId,
                'tracking' => $tracking,
                'entry_id' => $entryId,
            ],
            $warehouseId
        );
    }

    public static function notifyBulkCommodityToCommon(
        $userId,
        $originSKU,
        $originBarCode,
        $barCode,
        $count,
        $position,
        $sourcePosition,
        $warehouseId
    ) {
        self::sendMessageToAdmin(
            'bulk_to_common',
            [
                'user_id' => $userId,
                'origin_sku' => $originSKU,
                'origin_barcode' => $originBarCode,
                'barcode' => $barCode,
                'count' => $count,
                'position' => $position,
                'source_position' => $sourcePosition,
            ],
            $warehouseId
        );
    }

    /**
     * @param $userId
     * @param $originSKU
     * @param $originBarCode
     * @param $barCode
     * @param $count
     * @param $position
     * @param $sourcePosition
     * @param $warehouseId
     * @return void
     * 小转大给管理员发站内信
     */
    public static function notifyCommodityToBulk(
        $userId,
        $originSKU,
        $originBarCode,
        $barCode,
        $count,
        $sourcePosition,
        $targetPosition,
        $warehouseId
    ) {
        self::sendMessageToAdmin(
            'commodity_to_bulk',
            [
                'user_id' => $userId,
                'origin_sku' => $originSKU,
                'origin_barcode' => $originBarCode,
                'barcode' => $barCode,
                'count' => $count,
                'source_position' => $sourcePosition,
                'target_position' => $targetPosition,
                'warehouse_id' => $warehouseId,
            ],
            $warehouseId
        );
    }

    public static function notifyEntryCreated($entry)
    {
        static::sendMessageToAdmin(
            'user_create_entry',
            [
                'user_id' => $entry->user_id,
                'entry_id' => $entry->entryId,
            ],
            $entry->warehouse_id
        );
    }

    public static function notifyReturnEntryCreated($entry)
    {
        static::sendMessageToAdmin(
            'user_create_return_plan',
            [
                'user_id' => $entry->user_id,
                'plan_id' => $entry->entryId,
            ],
            $entry->warehouse_id
        );
    }

    public static function notifyReturnPlanCommodityCreated($userId, $planId, $index, $warehouseId)
    {
        static::sendMessageToAdmin(
            'user_create_return_plan_commodity',
            [
                'user_id' => $userId,
                'plan_id' => $planId,
                'index' => $index,
            ],
            $warehouseId
        );
    }

    public static function notifyUserDiscardRequest($userId, $barCode, $count, $warehouseId)
    {
        static::sendMessageToAdmin(
            'user_bulk_discard',
            [
                'user_id' => $userId,
                'bar_code' => $barCode,
                'count' => $count,
            ],
            $warehouseId
        );
    }

    public static function notifyUserCommodityDiscardRequest($userId, $barCode, $count, $warehouseId)
    {
        static::sendMessageToAdmin(
            'user_commodity_discard',
            [
                'user_id' => $userId,
                'bar_code' => $barCode,
                'count' => $count,
            ],
            $warehouseId
        );
    }

    public static function notifyUserClaimReturnPlan($userId, $planId, $index, $position, $warehouseId)
    {
        static::sendMessageToAdmin(
            'user_claim_return_plan',
            [
                'user_id' => $userId,
                'plan_id' => $planId,
                'position' => $position,
                'index' => $index,
            ],
            $warehouseId
        );
    }

    public static function notifyStorageTrackingExpire($planId, $position, $amount, $date, $warehouseId)
    {
        static::sendMessageToAdmin(
            'container_expire',
            [
                'plan_id' => $planId,
                'amount' => $amount,
                'position' => $position,
                'date' => $date,
                'type' => 2,
            ],
            $warehouseId
        );
    }

    public static function notifyCountRequestCreated($entry)
    {
        static::sendMessageToAdmin(
            'user_create_count_request',
            [
                'user_id' => $entry->user_id,
                'entry_id' => $entry->entryId,
            ],
            $entry->warehouse_id
        );
    }

    public static function notifyCreateCommodityChangeType($type, $userId, $warehouseId)
    {
        static::sendMessageToAdmin(
            'host_commodity_change_type',
            [
                'type' => $type,
                'user_id' => $userId,
            ],
            $warehouseId
        );
    }


    public static function notifySKUTransfer($barCode, $count, $position, $warehouseId)
    {
        static::sendMessageToAdmin(
            'transfer_log',
            [
                'bar_code' => $barCode,
                'count' => $count,
                'position' => $position,
            ],
            $warehouseId
        );
    }

    public static function sendMessageToAdmin($template, $params, $warehouseId = 0)
    {
        if (App::environment('local') or App::environment("testing")) {
            return;
        }
        static::sendMessage($template, static::getEnvAdminIds(), $params, $warehouseId);
    }

    public static function sendMessage($template, $userId, $params, $warehouseId = 0)
    {
        if (App::environment('local')) {
            return;
        }
        \App\Jobs\SendMessage::dispatch($template, $userId, $params, $warehouseId)->onQueue('message');
    }

    public static function doSendMessage($template, $userId, $params, $warehouseId = 0)
    {
        $messageServer = app('message_server');

        if (!is_array($userId)) {
            $userId = [$userId];
        }

        $arr = [
            'content' => [
                'template' => $template,
                'params' => $params,
            ],
            'target_type' => 'user',
            'targets' => $userId,
            'sender_id' => 'system',
            'namespace' => !empty(config('message_template.' . $template . '.group')) ? config(
                'message_template.' . $template . '.group'
            ) : 'main',
            'warehouse_id' => $warehouseId,
        ];
        \App\Helper::writeLog('debug', $arr);
        $messageServer->createMessage($arr);
    }

    public static function adminIds()
    {
        $role = AdminRole::query()->where('name', '超级管理')->first();
        $userIds = AdminUser::query()->where('role_id', $role->id)->groupBy('id')->select('id')->get()->map(function ($user) {
            return $user->messageIdentification();
        })->values()->toArray();

        return $userIds;
    }

    /**
     * 根据环境返回需要发给哪些管理员。生产环境写死只给管理员用户2发送信息
     * @return array
     */
    public static function getEnvAdminIds(): array
    {
        $retAdminId = [];
        if (env('APP_ENV') == 'production') {
            $retAdminId[] = self::getProdAdminIdentification();
        } else {
            $retAdminId = self::adminIds();
        }
        return $retAdminId;
    }

    /**
     * 生产环境写死管理员ID为2。管理员消息只发给管理员2
     * @return string
     */
    public static function getProdAdminIdentification(): string
    {
        $adminId = 2;
        $adminUser = new AdminUser();
        $adminUser->id = $adminId;
        return $adminUser->messageIdentification();
    }
}
