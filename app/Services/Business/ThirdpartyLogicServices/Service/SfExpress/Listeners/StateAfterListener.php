<?php

namespace App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Listeners;

use App\Events\StateMachineAfterEvent;
use App\Exceptions\LogicException;
use App\InboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Listeners\Events\CustomerLabelOrderEventHandler;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Listeners\Events\InboundOrderOrderEventHandler;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Listeners\Events\TransferOrderEventHandler;
use App\ShippingOrder;

class StateAfterListener
{
    public const HANDLER_MAP = [
        ShippingOrder::TYPE_CUSTOMER_LABEL => CustomerLabelOrderEventHandler::class,
        InboundOrder::class                => InboundOrderOrderEventHandler::class,
        ShippingOrder::TYPE_TRANSFER       => TransferOrderEventHandler::class,
    ];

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
        $type = $event->model->order_type;
        $handler = $this->getEventHandler($type);
        $handler?->handle($event);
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
