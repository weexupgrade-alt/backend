<?php

namespace App\Listeners;

use App\Events\In\ReceiveReadMessage;
use Illuminate\Support\Facades\Log;

class ReadMessageListener
{
    /**
     * Create the event listener.
     *
     * @return void
     */
    public function __construct()
    {
        //
    }

    /**
     * Handle the event.
     *
     * @param ReceiveReadMessage $event
     * @return void
     */
    public function handle(ReceiveReadMessage $event)
    {
        // 处理收到的事件消息
        Log::info("receive event:" . json_encode($event));
    }
}
