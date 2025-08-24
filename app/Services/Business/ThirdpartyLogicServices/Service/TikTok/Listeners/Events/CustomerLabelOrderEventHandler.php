<?php

namespace App\Services\Business\ThirdpartyLogicServices\Service\TikTok\Listeners\Events;

use App\Events\StateMachineAfterEvent;
use App\Helper;
use App\Jobs\Tiktok\CustomerLabelOrderCheckStatus;
use App\Jobs\Tiktok\CustomerLabelOrderExceptionStatus;
use App\Jobs\Tiktok\CustomerLabelOrderInfoPush;
use App\LockableOrder;
use App\OutboundOrder;

class CustomerLabelOrderEventHandler
{
    /**
     * 监听全局状态机事件 - after
     * 触发TemuEntry状态机事件
     * @param StateMachineAfterEvent $event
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
        // 小包单不触发
        if ($model->isSmallOrder()) {
            return;
        }

        // 检查是不是tk的订单
        $tkOriginOrders = $model->tkOriginalOrder()->get();
        if ($tkOriginOrders->isEmpty()) {
            return;
        }

        switch ($toState) {
            case OutboundOrder::STATE_DRAFT:
                // 某些极端情况会出系统回滚出库单到草稿状态(如库存核算失败)
                CustomerLabelOrderExceptionStatus::dispatch($model, $fromState, $toState, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('tiktok:bulk-order-exception-status')->afterCommit()->delay(now()->addSeconds(LockableOrder::LOCK_ORDER_TIME));
                break;
            case OutboundOrder::STATE_FINISHED:
                CustomerLabelOrderInfoPush::dispatch($model, $fromState, $toState, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('tiktok:bulk-order-info-push')->afterCommit();
                break;
            case OutboundOrder::STATE_SORTING:
                if ($fromState == OutboundOrder::STATE_WAITING_FOR_SORT) {
                    // 仅在从等待拣货状态切换到拣货中状态时触发
                    CustomerLabelOrderCheckStatus::dispatch($model, $fromState, $toState, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('tiktok:bulk-order-check-status')->afterCommit();
                }
                break;
            default:
                break;
        }
    }
}
