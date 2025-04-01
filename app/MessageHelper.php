<?php

namespace App;

use Illuminate\Support\Facades\App;
use phpDocumentor\Reflection\Types\Integer;

class MessageHelper
{
    public static function createLowerThanStorageMessage($userId, $sku, $count, $warehouseId)
    {
        self::sendMessageToUser(
            'setting_sku_insufficient',
            $userId,
            [
                'sku' => $sku,
                'count' => $count,
                'warehouse_id' => $warehouseId,
            ]
        );
    }

    public static function bindingBoxTrackingSuccess($userId, $inboundNo, $boxId, $trackingNo, $warehouseId)
    {
        self::sendMessageToUser(
            'binding_box_tracking_success',
            $userId,
            [
                'order_no' => $inboundNo,
                'box' => $boxId,
                'tracking_no' => $trackingNo,
            ],
            $warehouseId
        );
    }

    public static function createNewSupportTicketReplyMessage($userId)
    {
        static::sendMessageToUser(
            'new_support_ticket_reply',
            $userId,
            ['user_id' => $userId]
        );
    }

    public static function createEntryReceivedMessages($userId, $entryId, $warehouseId)
    {
        static::sendMessageToUser(
            'entry_received',
            $userId,
            ['entry_id' => $entryId],
            $warehouseId
        );
    }

    public static function createBulkOutboundOrderSubBoxMessage($userId, $orderId, $warehouseId)
    {
        static::sendMessageToUser(
            'bulk_order_sub_box_processed',
            $userId,
            ['order_id' => $orderId],
            $warehouseId
        );
    }

    public static function createReturnPlanErrorCreatedMessage($userId, $entryId, $warehouseId)
    {
        static::sendMessageToUser(
            'return_plan_error_created',
            $userId,
            ['entry_id' => $entryId],
            $warehouseId
        );
    }

    public static function createBulkOutboundOrderShippedMessage($userId, $orderId, $warehouseId)
    {
        static::sendMessageToUser(
            'bulk_order_shipped',
            $userId,
            ['order_id' => $orderId],
            $warehouseId
        );
    }

    public static function createBulkOutboundOrderReadyShippedMessage($userId, $orderId, $orderAmount, $userAmount, $warehouseId)
    {
        static::sendMessageToUser(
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

    public static function sendRewardNotice($userId)
    {
        static::sendMessageToUser(
            'send_reward',
            $userId,
            []
        );
    }

    public static function sendSupportNotice($userId)
    {
        static::sendMessageToUser(
            'support_notice',
            $userId,
            []
        );
    }

    public static function sendArrearageNotice($userId, $message)
    {
        static::sendMessageToUser(
            'arrearage_notice',
            $userId,
            ['message' => $message]
        );
    }

    public static function createReturnPlanProcessedMessage($userId, $entryId, $warehouseId)
    {
        static::sendMessageToUser(
            'return_plan_processed',
            $userId,
            ['plan_id' => $entryId],
            $warehouseId
        );
    }

    public static function notifyShippingChannelChanged($userId, $orderId, $tracking, $warehouseId)
    {
        static::sendMessageToUser(
            'shipping_channel_changed',
            $userId,
            [
                'order_id' => $orderId,
                'tracking' => $tracking,
            ],
            $warehouseId
        );
    }

    /**
     * @deprecated  后面 BulkCommodityManager 类清理后，这里可以一起清理掉
     */
//    public static function notifyBulkCommodityToCommon(
//        $userId,
//        $originSKU,
//        $originBarCode,
//        $barCode,
//        $count,
//        $position,
//        $sourcePosition,
//        $warehouseId
//    ) {
//        self::sendMessageToAdmin(
//            'bulk_to_common',
//            [
//                'user_id' => $userId,
//                'origin_sku' => $originSKU,
//                'origin_barcode' => $originBarCode,
//                'barcode' => $barCode,
//                'count' => $count,
//                'position' => $position,
//                'source_position' => $sourcePosition,
//            ],
//            $warehouseId
//        );
//    }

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
//    public static function notifyCommodityToBulk(
//        $userId,
//        $originSKU,
//        $originBarCode,
//        $barCode,
//        $count,
//        $sourcePosition,
//        $targetPosition,
//        $warehouseId
//    ) {
//        self::sendMessageToAdmin(
//            'commodity_to_bulk',
//            [
//                'user_id' => $userId,
//                'origin_sku' => $originSKU,
//                'origin_barcode' => $originBarCode,
//                'barcode' => $barCode,
//                'count' => $count,
//                'source_position' => $sourcePosition,
//                'target_position' => $targetPosition,
//                'warehouse_id' => $warehouseId,
//            ],
//            $warehouseId
//        );
//    }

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

    public static function sendMessageToAdmin($template, $params, $warehouseId = 0)
    {
        if (App::environment('local') or App::environment("testing")) {
            return;
        }
        static::sendMessage($template, static::getEnvAdminIds(), $params, 'admin', $warehouseId);
    }

    public static function sendMessageToUser($template, $userId, $params, $warehouseId = 0)
    {
        static::sendMessage($template, $userId, $params, 'user', $warehouseId);
    }

    public static function sendMessage($template, $userId, $params, $recipientType, $warehouseId = 0)
    {
        if (App::environment('local')) {
            return;
        }
        \App\Jobs\SendMessage::dispatch($template, $userId, $params, $recipientType, $warehouseId)->onQueue('message');
    }

    public static function doSendMessage($template, $userId, $params, $recipientType, $warehouseId = 0)
    {
        if (!is_array($userId)) {
            $userIds = [$userId];
        } else {
            $userIds = $userId;
        }

        foreach ($userIds as $userId) {
            $message = new Message();

            $message->template = $template;
            $message->content = $params;
            $message->recipient_id = $userId;
            $message->recipient_type = $recipientType;
            $message->warehouse_id = $warehouseId;
            $message->namespace = !empty(config('message_template.' . $template . '.group')) ? config(
                'message_template.' . $template . '.group'
            ) : 'main';
            $message->status = Message::STATUS_UNREAD;

            $fieldParams = config('message_template.' . $template . '.params');
            foreach ($fieldParams as $key => $value) {
                // 如果为null，则不用处理
                if ($value === null) {
                    continue;
                }
                $message->$key = $params[$value];
            }
            $message->save();
        }
    }

    public static function adminIds()
    {
        $role = AdminRole::query()->where('name', '超级管理')->first();
        $userIds = AdminUser::query()->where('role_id', $role->id)->pluck('id')->toArray();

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
     */
    public static function getProdAdminIdentification()
    {

        if (env('APP_ENV') == 'production') {
            $adminId = 2;
        } else {
            $adminId = \Auth::guard('admin')->user()->id;
        }
        return $adminId;
    }
}
