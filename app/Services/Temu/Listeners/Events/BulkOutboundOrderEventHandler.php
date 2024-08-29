<?php

namespace App\Services\Temu\Listeners\Events;

use App\BulkOutboundOrder;
use App\Events\StateMachineAfterEvent;
use App\Jobs\Temu\BulkOrderShippingInfoPush;
use App\Jobs\Temu\BulkOrderStatusChange;
use App\Models\Temu\TemuQueryBulkBatchOrderList;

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
        $modelName = $event->modelName;
        $toState = $event->toState;
        $fromState = $model->currentState();

        if ($modelName != BulkOutboundOrder::class) {
            return;
        }
        /** @var TemuQueryBulkBatchOrderList $temuOrder */
        $temuOrder = $model->temuBulkBatchOrder;
        if (!$temuOrder) {
            return;
        }
        switch ($toState) {
            case BulkOutboundOrder::STATE_WAITING_FOR_SORT:
                BulkOrderShippingInfoPush::dispatch($model, $fromState, $toState)->onQueue('temu:bulk-order-shipping-info-push');
                break;
            case BulkOutboundOrder::STATE_WAITING_FOR_SHIP:
                $temuOrder->runEvent('pack');
                BulkOrderStatusChange::dispatch($model, $fromState, $toState)->onQueue('temu:bulk-order-status-change');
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
