<?php

namespace App\Services\Temu\Listeners\Events;

use App\Events\StateMachineAfterEvent;
use App\Exceptions\LogicException;
use App\Jobs\Temu\OrderShippingInfoPush;
use App\Jobs\Temu\OrderStatusChange;
use App\LockableOrder;
use App\Models\Temu\TemuQueryBatchOrderList;
use App\OutboundOrder;

class OutboundOrderEventHandler
{
    /**
     * 监听全局状态机事件 - after
     * 触发TemuEntry状态机事件
     * @param StateMachineAfterEvent $event
     * @throws LogicException
     * @return void
     */
    public function handle(StateMachineAfterEvent $event): void
    {
        $model = $event->model;
        $modelName = $event->modelName;
        $fromState = $event->fromState;
        $toState = $event->toState;
        if (is_array($fromState)) {
            json_encode($fromState);
        }

        if ($modelName != OutboundOrder::class) {
            return;
        }
        /** @var TemuQueryBatchOrderList $temuOrder */
        $temuOrder = $model->temuBatchOrder;
        if (!$temuOrder) {
            return;
        }
        switch ($toState) {
            case LockableOrder::STATE_WAITING_FOR_SORT:
                OrderShippingInfoPush::dispatch($model, $fromState, $toState)->onQueue('temu:order-shipping-info-push');
                break;
            case LockableOrder::STATE_SORTED:
                // 仅在从拣货完成状态切换到打包完成状态时触发
                if ($fromState == LockableOrder::STATE_SORTING) {
                    $temuOrder->runEvent('sort');
                    OrderStatusChange::dispatch($model, $fromState, $toState)->onQueue('temu:order-status-change');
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
