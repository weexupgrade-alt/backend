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

    public static function createLowerThanStorageMessage($userId, $sku, $count)
    {
        self::sendMessage(
            'setting_sku_insufficient',
            $userId,
            [
                'sku' => $sku,
                'count' => $count,
            ]
        );
    }

    public static function createInsufficientStorageMessage($userId, $sku)
    {
        self::sendMessage(
            'sku_insufficient',
            $userId,
            ['sku' => $sku]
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

    public static function createEntryReceivedMessages($userId, $entryId)
    {
        static::sendMessage(
            'entry_received',
            $userId,
            ['entry_id' => $entryId]
        );
    }

    public static function createBulkOutboundOrderSubBoxMessage($userId, $orderId)
    {
        static::sendMessage(
            'bulk_order_sub_box_processed',
            $userId,
            ['order_id' => $orderId]
        );
    }

    public static function createReturnPlanErrorCreatedMessage($userId, $entryId)
    {
        static::sendMessage(
            'return_plan_error_created',
            $userId,
            ['entry_id' => $entryId]
        );
    }

    public static function createBulkOutboundOrderShippedMessage($userId, $orderId)
    {
        static::sendMessage(
            'bulk_order_shipped',
            $userId,
            ['order_id' => $orderId]
        );
    }

    public static function createBulkOutboundOrderReadyShippedMessage($userId, $orderId, $orderAmount, $userAmount)
    {
        static::sendMessage(
            'bulk_order_reay_to_shipping',
            $userId,
            [
                'orderId' => $orderId,
                'orderAmount' => $orderAmount,
                'userAmount' => $userAmount,
            ]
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

    public static function createReturnPlanProcessedMessage($userId, $entryId)
    {
        static::sendMessage(
            'return_plan_processed',
            $userId,
            ['plan_id' => $entryId]
        );
    }

    public static function notifyShippingChannelChanged($userId, $orderId, $tracking)
    {
        static::sendMessage(
            'shipping_channel_changed',
            $userId,
            [
                'order_id' => $orderId,
                'tracking' => $tracking,
            ]
        );
    }

    public static function notifyReturnPlanLoggedEntryCreated($userId, $tracking, $entryId)
    {
        static::sendMessageToAdmin(
            'return_plan_logged_entry_created',
            [
                'user_id' => $userId,
                'tracking' => $tracking,
                'entry_id' => $entryId,
            ]
        );
    }

    public static function notifyBulkCommodityToCommon(
        $userId,
        $originSKU,
        $originBarCode,
        $barCode,
        $count,
        $position,
        $sourcePosition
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
            ]
        );
    }

    public static function notifyEntryCreated($entry)
    {
        static::sendMessageToAdmin(
            'user_create_entry',
            [
                'user_id' => $entry->user_id,
                'entry_id' => $entry->entryId,
            ]
        );
    }

    public static function notifyReturnEntryCreated($entry)
    {
        static::sendMessageToAdmin(
            'user_create_return_plan',
            [
                'user_id' => $entry->user_id,
                'plan_id' => $entry->entryId,
            ]
        );
    }

    public static function notifyReturnPlanCommodityCreated($userId, $planId, $index)
    {
        static::sendMessageToAdmin(
            'user_create_return_plan_commodity',
            [
                'user_id' => $userId,
                'plan_id' => $planId,
                'index' => $index,
            ]
        );
    }

    public static function notifyUserDiscardRequest($userId, $barCode, $count)
    {
        static::sendMessageToAdmin(
            'user_bulk_discard',
            [
                'user_id' => $userId,
                'bar_code' => $barCode,
                'count' => $count,
            ]
        );
    }

    public static function notifyUserClaimReturnPlan($userId, $planId, $index, $position)
    {
        static::sendMessageToAdmin(
            'user_claim_return_plan',
            [
                'user_id' => $userId,
                'plan_id' => $planId,
                'position' => $position,
                'index' => $index,
            ]
        );
    }

    public static function notifyStorageTrackingExpire($planId, $position, $amount, $date)
    {
        static::sendMessageToAdmin(
            'container_expire',
            [
                'plan_id' => $planId,
                'amount' => $amount,
                'position' => $position,
                'date' => $date,
                'type' => 2,
            ]
        );
    }

    public static function notifyCountRequestCreated($entry)
    {
        static::sendMessageToAdmin(
            'user_create_count_request',
            [
                'user_id' => $entry->user_id,
                'entry_id' => $entry->entryId,
            ]
        );
    }

    public static function notifySKUTransfer($barCode, $count, $position)
    {
        static::sendMessageToAdmin(
            'transfer_log',
            [
                'bar_code' => $barCode,
                'count' => $count,
                'position' => $position,
            ]
        );
    }

    public static function sendMessageToAdmin($template, $params)
    {
        if (App::environment('local') or App::environment("testing")){
            return;
        }
        static::sendMessage($template, static::adminIds(), $params);
    }

    public static function sendMessage($template, $userId, $params)
    {
        if (App::environment('local')){
            return;
        }
        \App\Jobs\SendMessage::dispatch($template, $userId, $params)->onQueue('message');
    }

    public static function doSendMessage($template, $userId, $params)
    {
        $messageServer = app('message_server');

        if (!is_array($userId)) {
            $userId = [$userId];
        }

        $messageServer->createMessage([
            'content' => [
                'template' => $template,
                'params' => $params,
            ],
            'target_type' => 'user',
            'targets' => $userId,
            'sender_id' => 'system',
            'namespace' => !empty(config('message_template.' . $template . '.group')) ? config('message_template.' . $template . '.group') : 'main',
        ]);
    }

    public static function adminIds()
    {
        $role = AdminRole::query()->where('name', '超级管理')->first();
        $userIds = AdminUser::query()->where('role_id', $role->id)->get()->map(function ($user) {
            return $user->messageIdentification();
        })->values()->toArray();

        return $userIds;
    }
}
