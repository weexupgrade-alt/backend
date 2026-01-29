<?php

namespace App\Services\Business\ThirdpartyLogicServices\Service\TikTok\Listeners\Events;

use App\Events\StateMachineAfterEvent;
use App\Helper;
use App\Jobs\Tiktok\OrderCheckStatus;
use App\Jobs\Tiktok\OrderExceptionStatus;
use App\Jobs\Tiktok\OrderInfoPush;
use App\LockableOrder;
use App\Jobs\Tiktok\OrderShippingInfoPush;
use App\OutboundOrder;

class OutboundOrderEventHandler
{
    /**
     * 监听全局状态机事件 - after
     * 触发TemuEntry状态机事件
     *
     * @param  StateMachineAfterEvent  $event
     *
     * @return void
     */
    public function handle(StateMachineAfterEvent $event): void
    {
        $model = $event->model;
        $fromState = $event->fromState;
        $toState = $event->toState;
        if (is_array($fromState)) {
            $fromState = json_encode($fromState);
        }

        /** @var OutboundOrder $model */
        // 只有一件代发订单才推送
        if (!$model->isSmallOrder()) {
            return;
        }
        // 检查是不是tk的订单
        $tkOriginOrders = $model->tkOriginalOrder()->get();
        if ($tkOriginOrders->isEmpty()) {
            return;
        }

        switch ($toState) {
            case OutboundOrder::STATE_DRAFT:
                // 某些极端情况会出系统回滚出库单到草稿状态(如打水印失败)
                OrderExceptionStatus::dispatch($model, $fromState, $toState, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('tiktok:order-exception-status')->afterCommit()->delay(now()->addSeconds(LockableOrder::LOCK_ORDER_TIME));
                break;
            case OutboundOrder::STATE_WAITING_FOR_SORT:
                // 仅在从库存核算状态切换到等待拣货状态时触发
                if ($fromState == OutboundOrder::STATE_ACCOUNTING_INVENTORY) {
                    OrderShippingInfoPush::dispatch($model, $fromState, $toState, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('tiktok:order-shipping-info-push')->afterCommit();
                }
                break;
            case OutboundOrder::STATE_FINISHED:
                OrderInfoPush::dispatch($model, $fromState, $toState, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('tiktok:order-info-push')->afterCommit();
                break;
            case OutboundOrder::STATE_SORTING:
                if ($fromState == OutboundOrder::STATE_WAITING_FOR_SORT) {
                    // 仅在从等待拣货状态切换到拣货中状态时触发
                    OrderCheckStatus::dispatch($model, $fromState, $toState, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('tiktok:order-check-status')->afterCommit();
                }
                break;
            default:
                break;
        }
    }
}
