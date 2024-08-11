<?php

namespace App\Listeners;

use App\Events\StateMachineAfterEvent;

class StateMachineAfterListener
{
    public function __construct()
    {
        // pass
    }

    /**
     * 处理监听事件
     * @param StateMachineAfterEvent $event
     * @return void
     */
    public function handle(StateMachineAfterEvent $event)
    {
        // pass
    }
}
