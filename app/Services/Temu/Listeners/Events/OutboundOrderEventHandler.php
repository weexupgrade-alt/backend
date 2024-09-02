<?php

namespace App\Services\Temu\Listeners\Events;

use App\Events\StateMachineAfterEvent;
use App\Exceptions\LogicException;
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
     * @throws LogicException
     */
    public function handle(StateMachineAfterEvent $event): void
    {
        $model = $event->model;
        $fromState = $model->currentState();
        $toState = $event->toState;


        /** @var TemuQueryBatchOrderList $temuOrder */
        $temuOrder = $model->temuBatchOrder;
        if (!$temuOrder) {
            return;
        }
        switch ($toState) {
            case OutboundOrder::STATE_SORTED:
                // 只监从 分拣中 到 分拣完成 的状态变化
                if ($event->fromState == OutboundOrder::STATE_SORTING) {
                    $temuOrder->runEvent('sort');
                    OrderShippingInfoPush::dispatch($model, $fromState, $toState)->onQueue('temu:order-shipping-info-push');
                }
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
