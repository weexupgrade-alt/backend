<?php

namespace App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Listeners\Events;

use App\Events\StateMachineAfterEvent;
use App\Exceptions\LogicException;
use App\Helper;
use App\Jobs\SfExpress\SfTransferOrderDetailPush;
use App\Jobs\SfExpress\SfTransferOrderStatusChange;
use App\Models\SfExpress\SfTransferOrder;
use App\OutboundOrder;
use App\ShippingOrder;

class TransferOrderEventHandler
{
    /**
     * 监听全局状态机事件 - after
     * 触发TemuEntry状态机事件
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

        /** @var SfTransferOrder|null $sfTransferOrder */
        /** @var OutboundOrder $model */
        $sfTransferOrder = $model->sfTransferOrder;
        // 若不是关联的顺丰订单，不触发事件
        if ($model->isSmallOrder() || !$sfTransferOrder) {
            return;
        }

        switch ($toState) {
            case ShippingOrder::STATE_FINISHED:
                $sfTransferOrder->runEvent('ship');
                // 出库单状态变更回传
                SfTransferOrderStatusChange::dispatch($model, $fromState, $toState, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('sf-express:transfer-order-status-change')->afterCommit();
                // 出库单详情推送
                SfTransferOrderDetailPush::dispatch($model, $fromState, $toState, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('sf-express:transfer-order-detail-push')->afterCommit();
                break;
            default:
                break;
        }
    }
}
