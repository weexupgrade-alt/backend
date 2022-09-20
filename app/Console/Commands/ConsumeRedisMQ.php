<?php

namespace App\Console\Commands;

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
        ReadMessage::TAG => ReadMessage::class,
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
            $message = Redis::rPop($this->topic);
            try {
                $this->handleMessageOnce($message);
            } catch (\Exception $exception) {
                Log::error($exception->getMessage());
            }
        }
    }

    public function handleMessageOnce($message)
    {
        $messageBody = json_decode($message, true);
        if (array_key_exists('tag', $messageBody) && array_key_exists('body', $messageBody)) {
            if ($this->interested($messageBody['tag'])) {
                event($this->parseEvent($messageBody));
            }
        }
    }

    protected function interested($message): bool
    {
        return array_key_exists($message, $this->interestedTags);
    }

    protected function parseEvent($message)
    {
        $eventClassName = $this->interestedTags['tag'];
        /** @var Event $event */
        $event = new $eventClassName();
        $messageBody = json_decode($message['body']);
        foreach ($messageBody as $key => $value) {
            if (property_exists($event, $key)) {
                $event->{$key} = $value;
            }
        }
        return $event;
    }
}
