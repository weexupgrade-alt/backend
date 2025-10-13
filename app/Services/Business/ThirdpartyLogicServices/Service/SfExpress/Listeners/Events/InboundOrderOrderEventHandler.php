<?php

namespace App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Listeners\Events;

use App\Events\StateMachineAfterEvent;
use App\Exceptions\LogicException;
use App\InboundOrder;
use App\Jobs\SfExpress\SfInboundOrderDetailPush;
use App\Jobs\SfExpress\SfInboundOrderStatusChange;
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
            case InboundOrder::STATE_RESERVED://已预约
                $sfInboundOrder->runEvent('reserved');// 预约状态 到仓-卸货
                SfInboundOrderStatusChange::dispatch($model, $fromState, $toState, SfInboundOrder::STATE_SF_ARRIVED)->onQueue('sf-express:inbound-order-status-change')->afterCommit(); //到仓
                break;
            case InboundOrder::STATE_ON_SHELVES://已上架
                $sfInboundOrder->runEvent('finished');// 上架状态
                // 入库单详情推送
                SfInboundOrderStatusChange::dispatch($model, $fromState, $toState, SfInboundOrder::STATE_SF_UNLOAD)->onQueue('sf-express:inbound-order-status-change')->afterCommit(); //卸货
                // 入库单状态变更回传至美通「已上架」 => 收货状态回传 + 上架状态回传
                SfInboundOrderStatusChange::dispatch($model, $fromState, $toState, SfInboundOrder::STATE_SF_RECEIVED)->onQueue('sf-express:inbound-order-status-change')->afterCommit(); //收货
                SfInboundOrderStatusChange::dispatch($model, $fromState, $toState, SfInboundOrder::STATE_SF_SHELVED)->onQueue('sf-express:inbound-order-status-change')->afterCommit(); //上架
                SfInboundOrderDetailPush::dispatch($model, $fromState, $toState)->onQueue('sf-express:customer-inbound-order-detail-push')->afterCommit()->delay(now()->addSeconds(60));
                break;
            case InboundOrder::STATE_SHIPPING://运输中
                // 如果 从预约状态 变更到 运输中 ，则是取消预约
                if ($fromState == InboundOrder::STATE_RESERVED) {
                    $sfInboundOrder->runEvent('cancel_reserved');
                }
                break;
            default:
                break;
        }
    }
}
