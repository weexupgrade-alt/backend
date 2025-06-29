<?php

namespace App\Services\Business\ThirdpartyLogicServices\Service\Temu\Listeners\Events;

use App\BulkOutboundOrder;
use App\Events\StateMachineAfterEvent;
use App\Exceptions\LogicException;
use App\Helper;
use App\Jobs\Temu\BulkOrderCancelStatus;
use App\Jobs\Temu\BulkOrderStatusChange;
use App\LockableOrder;
use App\Models\Temu\TemuQueryBulkBatchOrderList;

class BulkOutboundOrderEventHandler
{
    /**
     * 监听全局状态机事件 - after
     * 触发TemuEntry状态机事件
     * @param StateMachineAfterEvent $event
     * @return void
     * @throws LogicException
     */
    public function handle(StateMachineAfterEvent $event): void
    {
        $model = $event->model;
        $fromState = $event->fromState;
        $toState = $event->toState;
        if (is_array($fromState)) {
            $fromState = json_encode($fromState);
        }

        /** @var TemuQueryBulkBatchOrderList $temuOrder */
        /** @var BulkOutboundOrder $model */
        $temuOrder = $model->temuBulkBatchOrder;
        // 若不是关联的Temu订单，不触发事件
        if ($model->isSmallOrder() || !$temuOrder) {
            return;
        }

        switch ($toState) {
            case BulkOutboundOrder::STATE_DRAFT:
                // 某些极端情况会出系统回滚出库单到草稿状态(如库存核算失败)
                BulkOrderCancelStatus::dispatch($model, $fromState, $toState, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('temu:bulk-order-cancel-status')->afterCommit()->delay(now()->addSeconds(LockableOrder::LOCK_ORDER_TIME));
                break;
            case BulkOutboundOrder::STATE_SORTED:
                if ($fromState == BulkOutboundOrder::STATE_SORTING) {
                    $temuOrder->runEvent('sort');
                    BulkOrderStatusChange::dispatch($model, $fromState, $toState, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('temu:bulk-order-status-change')->afterCommit();
                }
                break;
            case BulkOutboundOrder::STATE_FINISHED:
                $temuOrder->runEvent('ship');
                BulkOrderStatusChange::dispatch($model, $fromState, $toState, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('temu:bulk-order-status-change')->afterCommit();
                break;
            default:
                break;
        }
    }
}
