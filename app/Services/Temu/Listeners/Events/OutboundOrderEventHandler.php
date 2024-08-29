<?php

namespace App\Services\Temu\Listeners\Events;

use App\Events\StateMachineAfterEvent;
use App\Jobs\Temu\OrderShippingInfoPush;
use App\Jobs\Temu\OrderStatusChange;
use App\Models\Temu\TemuQueryBatchOrderList;
use App\OutboundOrder;

class OutboundOrderEventHandler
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

        if ($modelName != OutboundOrder::class) {
            return;
        }
        /** @var TemuQueryBatchOrderList $temuOrder */
        $temuOrder = $model->temuBatchOrder;
        if (!$temuOrder) {
            return;
        }
        switch ($toState) {
            case OutboundOrder::STATE_WAITING_FOR_SORT:
                OrderShippingInfoPush::dispatch($model, $fromState, $toState)->onQueue('temu:order-shipping-info-push');
                break;
            case OutboundOrder::STATE_SORTED:
                $temuOrder->runEvent('sort');
                OrderStatusChange::dispatch($model, $fromState, $toState)->onQueue('temu:order-status-change');
                break;
            case OutboundOrder::STATE_FINISHED:
                $temuOrder->runEvent('ship');
                OrderStatusChange::dispatch($model, $fromState, $toState)->onQueue('temu:order-status-change');
                break;
            default:
                break;
        }
    }
}
