<?php

namespace App\Services\Temu\Listeners\Events;

use App\BulkOutboundOrder;
use App\Events\StateMachineAfterEvent;
use App\Exceptions\LogicException;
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
            json_encode($fromState);
        }

        /** @var TemuQueryBulkBatchOrderList $temuOrder */
        /** @var BulkOutboundOrder $model */
        $temuOrder = $model->temuBulkBatchOrder;
        if (!$temuOrder) {
            return;
        }
        switch ($toState) {
            case BulkOutboundOrder::STATE_WAITING_FOR_SHIP:
                // TODO 选一个状态可以触发这个事件
                if ($fromState == LockableOrder::STATE_SORTED) {
                    $temuOrder->runEvent('pack');
                    BulkOrderStatusChange::dispatch($model, $fromState, $toState)->onQueue('temu:bulk-order-status-change');
                }
                if ($fromState == BulkOutboundOrder::STATE_WAITING_FOR_TRACKING) {
                    $temuOrder->runEvent('pack');
                    BulkOrderStatusChange::dispatch($model, $fromState, $toState)->onQueue('temu:bulk-order-status-change');
                }
                break;
            case BulkOutboundOrder::STATE_FINISHED:
                $temuOrder->runEvent('ship');
                BulkOrderStatusChange::dispatch($model, $fromState, $toState)->onQueue('temu:bulk-order-status-change');
                break;
            default:
                break;
        }
    }
}
