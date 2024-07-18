<?php

namespace App\Services\CommodityMerge\Listeners;

use App\Events\StateMachineAfterEvent;

class StateAfterListener
{
    public function __construct()
    {
        // pass
    }

    /**
     * 处理监听事件，涉及到的产品在完成业务之后，进行一个业务检测，检测没问题开始执行下一步的产品变更
     * @param StateMachineAfterEvent $event
     * @return void
     */
    public function handle(StateMachineAfterEvent $event)
    {
        $model = $event->model;
        $modelName = $event->modelName;
        $fromState = $event->fromState;
        $toState = $event->toState;
    }
}
