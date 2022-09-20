<?php

namespace App\Services;

use App\Events\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;
use Webpatser\Uuid\Uuid;

class RedisBridgeService
{
    protected string $topic;
    function __construct()
    {
        $this->topic = 'zipto';
    }

    /**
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
//        $key = UUID::generate();
        try {
            Redis::lPush($this->topic, $messageBody);
        } catch (\Exception $exception) {
            Log::error($exception->getMessage());
        }
    }
}
