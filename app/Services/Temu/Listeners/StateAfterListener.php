<?php

namespace App\Services\Temu\Listeners;

use App\BulkOutboundOrder;
use App\Events\StateMachineAfterEvent;
use App\Jobs\Temu\BulkOrderShippingInfoPush;
use App\Jobs\Temu\BulkOrderStatusChange;
use App\Jobs\Temu\OrderShippingInfoPush;
use App\Jobs\Temu\OrderStatusChange;
use App\Jobs\Temu\WarehouseStockApplyChangeStatus;
use App\Models\Temu\TemuQueryEntries;
use App\Models\Temu\TemuQueryBatchOrderList;
use App\Models\Temu\TemuQueryBulkBatchOrderList;
use App\Models\Temu\TemuQueryReturnOrder;
use App\OutboundOrder;
use App\ReturnOrder;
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
        if ($modelName == ReturnOrder::class) {
            $this->handleReturnOrder($model, $toState);
        }
        if ($modelName == OutboundOrder::class) {
            $this->handleOutboundOrder($model, $toState);
        }
        if ($modelName == BulkOutboundOrder::class) {
            $this->handleBulkOutboundOrder($model, $toState);
        }
    }

    public function handleWarehouseEntry($model, $toState)
    {
        /** @var TemuQueryEntries $temuEntry */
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
        // TODO: 数量回传接口实现待确认
        if (!empty($action)) {
            WarehouseStockApplyChangeStatus::dispatch($temuEntry->toArray(), $action)->onQueue('temu:warehouse-stock-apply-change-status');
        }
    }

    public function handleReturnOrder($model, $toState)
    {
        /** @var TemuQueryReturnOrder $temuReturn */
        $temuReturn = $model->temuEntry;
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

    public function handleOutboundOrder($model, $toState)
    {
        /** @var TemuQueryBatchOrderList $temuOrder */
        $temuOrder = $model->temuBatchOrder;
        if (!$temuOrder) {
            return;
        }
        switch ($toState) {
            case OutboundOrder::STATE_WAITING_FOR_SORT:
                OrderShippingInfoPush::dispatch($model, $toState)->onQueue('temu:order-shipping-info-push');
                break;
            case OutboundOrder::STATE_SORTED:
                $temuOrder->runEvent('sort');
                OrderStatusChange::dispatch($model, $toState)->onQueue('temu:order-status-change');
                break;
            case OutboundOrder::STATE_FINISHED:
                $temuOrder->runEvent('ship');
                OrderStatusChange::dispatch($model, $toState)->onQueue('temu:order-status-change');
                break;
            default:
                break;
        }
    }

    public function handleBulkOutboundOrder($model, $toState)
    {
        /** @var TemuQueryBulkBatchOrderList $temuOrder */
        $temuOrder = $model->temuBulkBatchOrder;
        if (!$temuOrder) {
            return;
        }
        switch ($toState) {
            case BulkOutboundOrder::STATE_WAITING_FOR_SORT:
                BulkOrderShippingInfoPush::dispatch($model, $toState)->onQueue('temu:bulk-order-shipping-info-push');
                break;
            case BulkOutboundOrder::STATE_WAITING_FOR_SHIP:
                $temuOrder->runEvent('pack');
                BulkOrderStatusChange::dispatch($model, $toState)->onQueue('temu:bulk-order-status-change');
                break;
            case BulkOutboundOrder::STATE_FINISHED:
                $temuOrder->runEvent('ship');
                BulkOrderStatusChange::dispatch($model, $toState)->onQueue('temu:bulk-order-status-change');
                break;
            default:
                break;
        }
    }
}
