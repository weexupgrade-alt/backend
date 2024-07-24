<?php

namespace App\Services\CommodityMerge\Listeners;

use App\Events\StateMachineBeforeEvent;

class StateBeforeListener
{
    public function __construct()
    {
        // pass
    }

    /**
     * 处理监听事件，阻止锁定产品进入业务
     * @param StateMachineBeforeEvent $event
     * @return void
     * @todo 暂时弃用，改为业务开始创建就进行拦截，后续需要再启用，不需要后续删除本文件
     */
    public function handle(StateMachineBeforeEvent $event)
    {
        $model = $event->model;
        $modelName = $event->modelName;
        $fromState = $event->fromState;
        $toState = $event->toState;
    }
}
