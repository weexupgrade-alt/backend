<?php

namespace App\Services\TikTok\Listeners\Events;

use App\BulkOutboundOrder;
use App\Events\StateMachineAfterEvent;
use App\Jobs\Tiktok\BulkOrderExceptionStatus;
use App\Jobs\Tiktok\BulkOutboundOrderInfoPush;

class BulkOutboundOrderEventHandler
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

        /** @var BulkOutboundOrder $model */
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
            case BulkOutboundOrder::STATE_DRAFT:
                // 某些极端情况会出系统回滚出库单到草稿状态(如库存核算失败)
                BulkOrderExceptionStatus::dispatch($model, $fromState, $toState)->onQueue('tiktok:bulk-order-exception-status')->afterCommit();
                break;
            case BulkOutboundOrder::STATE_FINISHED:
                BulkOutboundOrderInfoPush::dispatch($model, $fromState, $toState)->onQueue('tiktok:bulk-order-info-push')->afterCommit();
                break;
            default:
                break;
        }
    }
}
