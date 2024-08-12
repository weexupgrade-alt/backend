<?php

namespace App\Services\Temu\Listeners;

use App\Events\StateMachineAfterEvent;
use App\Jobs\Temu\WarehouseStockApplyChangeStatus;
use App\WarehouseEntry;

class StateAfterListener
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
        if ($modelName == WarehouseEntry::class) {
            $this->handleWarehouseEntry($model, $toState);
        }
    }

    public function handleWarehouseEntry($model, $toState)
    {
        $temuEntry = $model->temuEntry;
        if (!$temuEntry) {
            return;
        }
        $action = '';
        switch ($toState) {
            case WarehouseEntry::STATE_CONFIRMED:
                $action = 'confirm';
                break;
            case WarehouseEntry::STATE_SHIPPING:
                $action = 'confirm_shipping';
                $temuEntry->runEvent($action);
                break;
            case WarehouseEntry::STATE_RESERVED:
                $action = 'reserve';
                $temuEntry->runEvent($action);
                break;
            case WarehouseEntry::STATE_ON_SHELVES:
                $action = 'finish';
                $temuEntry->runEvent($action);
                break;
            default:
                break;
        }
        if (!empty($action)) {
            WarehouseStockApplyChangeStatus::dispatch($temuEntry->toArray(), $action)->onQueue('temu:warehouseStockApplyChangeStatus');
        }
    }
}
