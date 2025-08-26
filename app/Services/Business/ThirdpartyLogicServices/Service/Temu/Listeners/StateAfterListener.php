<?php

namespace App\Services\Business\ThirdpartyLogicServices\Service\Temu\Listeners;

use App\Events\StateMachineAfterEvent;
use App\OutboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Listeners\Events\CustomerLabelOrderEventHandler;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Listeners\Events\OutboundOrderEventHandler;

class StateAfterListener
{
    public const HANDLER_MAP = [
//        InboundOrder::class => WarehouseEntryEventHandler::class,
//        ReturnOrder::class => ReturnOrderEventHandler::class,
        OutboundOrder::TYPE_OUTBOUND_ORDER => OutboundOrderEventHandler::class,
        OutboundOrder::TYPE_CUSTOMER_LABEL => CustomerLabelOrderEventHandler::class,
    ];

    /**
     * 监听全局状态机事件 - after
     * 触发TemuEntry状态机事件
     * @param StateMachineAfterEvent $event
     * @return void
     */
    public function handle(StateMachineAfterEvent $event): void
    {
        $type = $event->model->order_type;
        $handler = $this->getEventHandler($type);
        if ($handler) {
            $handler->handle($event);
        }
    }

    public function getEventHandler($type)
    {
        if (isset(self::HANDLER_MAP[$type])) {
            $handlerClass = self::HANDLER_MAP[$type];
            return new $handlerClass();
        }
        return null;
    }
}
