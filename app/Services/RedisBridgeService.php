<?php

namespace App\Services;

use App\Events\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;

class RedisBridgeService
{
    protected string $topic;
    function __construct()
    {
        $this->topic = 'zipto';
    }

    /**
     * 推送消息到消息中间件
     * @param Event $event
     * @return void
     */
    public function push(Event $event)
    {
        $body = [
            'tag' => $event->getTags(),
            'body' => json_encode($event),
        ];
        $messageBody = json_encode($body);
        try {
            Redis::publish($this->topic, $messageBody);
        } catch (\Exception $exception) {
            Log::error($exception->getMessage());
        }
    }
}
