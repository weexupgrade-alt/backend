<?php

namespace App\Console\Commands;

use App\Events\Out\ReadMessage;
use App\Facades\RedisBridge;
use Illuminate\Console\Command;

class PublishMessage extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'Pub:Msg';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'test publish message';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     *
     * @return int
     */
    public function handle()
    {
        try{
            // 测试推送一条事件消息
            $event = new ReadMessage();
            $event->userId = 80000;
            $event->messageId = 1;
            RedisBridge::push($event);
        }catch (\Exception $e){
            echo "发送失败";
        }
    }
}
