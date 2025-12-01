<?php

namespace App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Listeners\Events;

use App\Events\StateMachineAfterEvent;
use App\Exceptions\LogicException;
use App\Helper;
use App\Jobs\SfExpress\SfCustomerLabelOrderCancelStatus;
use App\Jobs\SfExpress\SfCustomerLabelOrderDetailPush;
use App\Jobs\SfExpress\SfCustomerLabelOrderStatusChange;
use App\LockableOrder;
use App\Models\SfExpress\SfCustomerLabelOrder;
use App\OutboundOrder;
use App\ShippingOrder;

class CustomerLabelOrderEventHandler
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

        /** @var SfCustomerLabelOrder|null $sfCustomerLabelOrder */
        /** @var OutboundOrder $model */
        $sfCustomerLabelOrder = $model->sfCustomerLabelOrder;
        // 若不是关联的顺丰订单，不触发事件
        if ($model->isSmallOrder() || !$sfCustomerLabelOrder) {
            return;
        }

        switch ($toState) {
            case ShippingOrder::STATE_DRAFT:
                // 某些极端情况会出系统回滚出库单到草稿状态(如库存核算失败)
                SfCustomerLabelOrderCancelStatus::dispatch($model, $fromState, $toState, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('sf-express:customer-label-order-cancel-status')->afterCommit()->delay(now()->addSeconds(LockableOrder::LOCK_ORDER_TIME));
                break;
            case ShippingOrder::STATE_FINISHED:
                $sfCustomerLabelOrder->runEvent('ship');
                // 出库单状态变更回传
                SfCustomerLabelOrderStatusChange::dispatch($model, $fromState, $toState, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('sf-express:customer-label-order-status-change')->afterCommit();
                // 出库单详情推送
                SfCustomerLabelOrderDetailPush::dispatch($model, $fromState, $toState, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('sf-express:customer-label-order-detail-push')->afterCommit();
                break;
            default:
                break;
        }
    }
}
