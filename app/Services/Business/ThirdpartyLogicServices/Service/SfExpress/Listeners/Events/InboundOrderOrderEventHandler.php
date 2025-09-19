<?php

namespace App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Listeners\Events;

use App\Events\StateMachineAfterEvent;
use App\Exceptions\LogicException;
use App\InboundOrder;
use App\Jobs\SfExpress\SfInboundOrderDetailPush;
use App\Models\SfExpress\SfInboundOrder;

class InboundOrderOrderEventHandler
{
    /**
     * 监听全局状态机事件 - after
     * 触发状态机事件
     *
     * @param  StateMachineAfterEvent  $event
     *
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

        /** @var SfInboundOrder $sfInboundOrder */
        /** @var InboundOrder $model */
        $sfInboundOrder = $model->sfInboundOrder;
        // 若不是关联的SF订单，不触发事件
        if (!$sfInboundOrder) {
            return;
        }

        switch ($toState) {
            case InboundOrder::STATE_ON_SHELVES:
                $sfInboundOrder->runEvent('finished');// 上架状态
                // 出库单详情推送
                SfInboundOrderDetailPush::dispatch($model, $fromState, $toState)->onQueue('sf-express:customer-inbound-order-detail-push')->afterCommit();
                break;
            default:
                break;
        }
    }
}
