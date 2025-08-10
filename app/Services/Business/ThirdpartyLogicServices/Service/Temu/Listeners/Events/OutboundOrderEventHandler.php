<?php

namespace App\Services\Business\ThirdpartyLogicServices\Service\Temu\Listeners\Events;

use App\Events\StateMachineAfterEvent;
use App\Exceptions\LogicException;
use App\Helper;
use App\Jobs\Temu\OrderCancelStatus;
use App\Jobs\Temu\OrderShippingInfoPush;
use App\Jobs\Temu\OrderStatusChange;
use App\Jobs\Temu\OutboundOrderInfoPush;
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
        $fromState = $event->fromState;
        $toState = $event->toState;
        if (is_array($fromState)) {
            $fromState = json_encode($fromState);
        }

        /** @var TemuQueryBatchOrderList $temuOrder */
        /** @var OutboundOrder $model */
        $temuOrder = $model->temuBatchOrder;
        // 若不是关联的Temu订单，不触发事件
        if (!$model->isSmallOrder() || !$temuOrder) {
            return;
        }

        switch ($toState) {
            case OutboundOrder::STATE_DRAFT:
                // 某些极端情况会出系统回滚出库单到草稿状态(如打水印失败)
                OrderCancelStatus::dispatch($model, $fromState, $toState, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('temu:order-cancel-status')->afterCommit()->delay(now()->addSeconds(LockableOrder::LOCK_ORDER_TIME));
                break;
            case OutboundOrder::STATE_WAITING_FOR_SORT:
                // 仅在从库存核算状态切换到等待拣货状态时触发
                if ($fromState == OutboundOrder::STATE_ACCOUNTING_INVENTORY) {
                    OrderShippingInfoPush::dispatch($model, $fromState, $toState, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('temu:order-shipping-info-push')->afterCommit();
                }
                break;
            case OutboundOrder::STATE_SORTED:
                // 仅在从拣货完成状态切换到打包完成状态时触发
                if ($fromState == OutboundOrder::STATE_SORTING) {
                    $temuOrder->runEvent('sort');
                    OrderStatusChange::dispatch($model, $fromState, $toState, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('temu:order-status-change')->afterCommit();
                }
                break;
            case OutboundOrder::STATE_FINISHED:
                $temuOrder->runEvent('ship');
                OrderStatusChange::dispatch($model, $fromState, $toState, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('temu:order-status-change')->afterCommit();
                OutboundOrderInfoPush::dispatch($model, $fromState, $toState, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('temu:outbound-order-info-push')->afterCommit();
                break;
            default:
                break;
        }
    }
}
