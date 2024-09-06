<?php

namespace App\Services\Temu\Listeners\Events;

use App\Events\StateMachineAfterEvent;
use App\Jobs\Temu\WarehouseStockApplyChangeStatus;
use App\Models\Temu\TemuQueryEntries;
use App\WarehouseEntry;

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
        $temuEntry = $model->temuEntry;
        // 若不是关联的Temu订单，不触发事件
        if (!$temuEntry) {
            return;
        }

        switch ($toState) {
            case WarehouseEntry::STATE_CONFIRMED:
                WarehouseStockApplyChangeStatus::dispatch($temuEntry->toArray(), $fromState, $toState)->onQueue('temu:warehouseStockApplyChangeStatus');
                break;
            case WarehouseEntry::STATE_SHIPPING:
                $temuEntry->runEvent('confirm_shipping');
                WarehouseStockApplyChangeStatus::dispatch($temuEntry->toArray(), $fromState, $toState)->onQueue('temu:warehouseStockApplyChangeStatus');
                break;
            case WarehouseEntry::STATE_RESERVED:
                $temuEntry->runEvent('reserve');
                WarehouseStockApplyChangeStatus::dispatch($temuEntry->toArray(), $fromState, $toState)->onQueue('temu:warehouseStockApplyChangeStatus');
                break;
            case WarehouseEntry::STATE_ON_SHELVES:
                $temuEntry->runEvent('finish');
                WarehouseStockApplyChangeStatus::dispatch($temuEntry->toArray(), $fromState, $toState)->onQueue('temu:warehouseStockApplyChangeStatus');
                break;
            default:
                break;
        }
        // TODO: 数量回传接口实现待确认
    }
}
