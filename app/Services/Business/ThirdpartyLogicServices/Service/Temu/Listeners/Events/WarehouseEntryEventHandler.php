<?php

namespace App\Services\Business\ThirdpartyLogicServices\Service\Temu\Listeners\Events;

use App\Events\StateMachineAfterEvent;
use App\Helper;
use App\InboundOrder;
use App\Jobs\Temu\WarehouseStockApplyChangeStatus;
use App\Models\Temu\TemuQueryEntries;

class WarehouseEntryEventHandler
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
        /** @var TemuQueryEntries $temuEntry */
        /** @var InboundOrder $model */
        $temuEntry = $model->temuEntry;
        // 若不是关联的Temu订单，不触发事件
        if (!$temuEntry) {
            return;
        }

        switch ($toState) {
            case InboundOrder::STATE_CONFIRMED:
                WarehouseStockApplyChangeStatus::dispatch($temuEntry->toArray(), $fromState, $toState, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('temu:warehouseStockApplyChangeStatus');
                break;
            case InboundOrder::STATE_SHIPPING:
                $temuEntry->runEvent('confirm_shipping');
                WarehouseStockApplyChangeStatus::dispatch($temuEntry->toArray(), $fromState, $toState, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('temu:warehouseStockApplyChangeStatus');
                break;
            case InboundOrder::STATE_ON_SHELVES:
                $temuEntry->runEvent('finish');
                WarehouseStockApplyChangeStatus::dispatch($temuEntry->toArray(), $fromState, $toState, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('temu:warehouseStockApplyChangeStatus');
                break;
            default:
                break;
        }
        // TODO: 数量回传接口实现待确认
    }
}
