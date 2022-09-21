<?php

namespace App\Console\Commands;

use App\Events\In\ReceiveReadMessage;
use App\Events\Out\ReadMessage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Redis;

class ConsumeRedisMQ extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'consume:redismq';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'consume redis message queue';

    protected string $topic;

    protected array $interestedTags = [
        // 同一个服务内测试暂时将tag指向测试用的In目录内事件
        ReadMessage::TAG => ReceiveReadMessage::class,
    ];
    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
        $this->topic = 'zipto';
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        while (true) {
            try {
                Redis::subscribe([$this->topic],function ($message){
                    Log::info("收到消息: " . $message);
                    $this->handleMessageOnce($message);
                });
            } catch (\Exception $exception) {
                Log::error($exception->getMessage());
            }
        }
    }

    // 处理消息
    public function handleMessageOnce($message)
    {
        $messageBody = json_decode($message, true);
        if (array_key_exists('tag', $messageBody) && array_key_exists('body', $messageBody)) {
            // 判断事件是否被订阅，有则解析body，调用具体事件
            if ($this->interested($messageBody['tag'])) {
                event($this->parseEvent($messageBody));
            }
        }
    }

    protected function interested($tag): bool
    {
        return array_key_exists($tag, $this->interestedTags);
    }

    // 通过messageBody解析所需调用的事件和参数
    protected function parseEvent($message)
    {
        $eventClassName = $this->interestedTags[$message['tag']];
        /** @var Event $event */
        $event = new $eventClassName();
        $messageBody = json_decode($message['body']);
        foreach ($messageBody as $key => $value) {
            // 还原事件参数
            if (property_exists($event, $key)) {
                $event->{$key} = $value;
            }
        }
        Log::info("解析" . json_encode($event));
        return $event;
    }
}
