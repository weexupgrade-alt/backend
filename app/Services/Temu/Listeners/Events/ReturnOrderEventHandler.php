<?php

namespace App\Services\Temu\Listeners\Events;

use App\Events\StateMachineAfterEvent;
use App\Models\Temu\TemuQueryReturnOrder;
use App\ReturnOrder;

class ReturnOrderEventHandler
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

        if ($modelName != ReturnOrder::class) {
            return;
        }
        /** @var TemuQueryReturnOrder $temuReturn */
        $temuReturn = $model->temuEntry;
        if (!$temuReturn) {
            return;
        }
        switch ($toState) {
            case ReturnOrder::STATE_CONFIRMED:
                $temuReturn->runEvent('confirm');
                break;
            case ReturnOrder::STATE_FINISHED:
                $temuReturn->runEvent('finish');
                break;
            default:
                break;
        }
    }
}
