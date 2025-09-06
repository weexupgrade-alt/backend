<?php

namespace App\Services\Business\ThirdpartyLogicServices\Service\Temu\Listeners\Events;

use App\Events\StateMachineAfterEvent;
use App\Exceptions\LogicException;
use App\Helper;
use App\Jobs\Temu\CustomerLabelOrderCancelStatus;
use App\Jobs\Temu\CustomerLabelOrderStatusChange;
use App\LockableOrder;
use App\Models\Temu\TemuQueryCustomerLabelBatchOrderList;
use App\OutboundOrder;

class CustomerLabelOrderEventHandler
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
            $fromState = json_encode($fromState);
        }

        /** @var TemuQueryCustomerLabelBatchOrderList $temuOrder */
        /** @var OutboundOrder $model */
        $temuOrder = $model->temuBulkBatchOrder;
        // 若不是关联的Temu订单，不触发事件
        if ($model->isSmallOrder() || !$temuOrder) {
            return;
        }

        switch ($toState) {
            case OutboundOrder::STATE_DRAFT:
                // 某些极端情况会出系统回滚出库单到草稿状态(如库存核算失败)
                CustomerLabelOrderCancelStatus::dispatch($model, $fromState, $toState, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('temu:bulk-order-cancel-status')->afterCommit()->delay(now()->addSeconds(LockableOrder::LOCK_ORDER_TIME));
                break;
            case OutboundOrder::STATE_SORTED:
                if ($fromState == OutboundOrder::STATE_SORTING) {
                    $temuOrder->runEvent('sort');
                    CustomerLabelOrderStatusChange::dispatch($model, $fromState, $toState, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('temu:bulk-order-status-change')->afterCommit();
                }
                break;
            case OutboundOrder::STATE_FINISHED:
                $temuOrder->runEvent('ship');
                CustomerLabelOrderStatusChange::dispatch($model, $fromState, $toState, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('temu:bulk-order-status-change')->afterCommit();
                break;
            default:
                break;
        }
    }
}
