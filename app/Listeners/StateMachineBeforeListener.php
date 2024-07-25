<?php

namespace App\Listeners;

use App\Events\StateMachineBeforeEvent;

class StateMachineBeforeListener
{
    public function __construct()
    {
        // pass
    }

    /**
     * 处理监听事件
     * @param StateMachineBeforeEvent $event
     * @return void
     */
    public function handle(StateMachineBeforeEvent $event)
    {
        // pass
    }
}
