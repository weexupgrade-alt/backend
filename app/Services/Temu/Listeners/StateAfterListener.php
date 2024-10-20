<?php

namespace App\Services\Temu\Listeners;

use App\BulkOutboundOrder;
use App\Events\StateMachineAfterEvent;
use App\OutboundOrder;
use App\ReturnOrder;
use App\Services\Temu\Listeners\Events\BulkOutboundOrderEventHandler;
use App\Services\Temu\Listeners\Events\OutboundOrderEventHandler;
use App\Services\Temu\Listeners\Events\ReturnOrderEventHandler;
use App\Services\Temu\Listeners\Events\WarehouseEntryEventHandler;
use App\WarehouseEntry;

class StateAfterListener
{
    public const HANDLER_MAP = [
//        WarehouseEntry::class => WarehouseEntryEventHandler::class,
//        ReturnOrder::class => ReturnOrderEventHandler::class,
        OutboundOrder::class => OutboundOrderEventHandler::class,
        BulkOutboundOrder::class => BulkOutboundOrderEventHandler::class,
    ];

    /**
     * 监听全局状态机事件 - after
     * 触发TemuEntry状态机事件
     * @param StateMachineAfterEvent $event
     * @return void
     */
    public function handle(StateMachineAfterEvent $event): void
    {
        $modelName = $event->modelName;
        $handler = $this->getEventHandler($modelName);
        if ($handler) {
            $handler->handle($event);
        }
    }

    public function getEventHandler($modelName)
    {
        if (isset(self::HANDLER_MAP[$modelName])) {
            $handlerClass = self::HANDLER_MAP[$modelName];
            return new $handlerClass();
        }
        return null;
    }
}
