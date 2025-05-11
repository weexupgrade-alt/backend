<?php

namespace App\Services\Business\ThirdpartyLogicServices\Service\Temu\Listeners\Events;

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
        $fromState = $event->fromState;
        $toState = $event->toState;
        if (is_array($fromState)) {
            $fromState = json_encode($fromState);
        }
        /** @var TemuQueryReturnOrder $temuReturn */
        $temuReturn = $model->temuEntry;
        // 若不是关联的Temu订单，不触发事件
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
