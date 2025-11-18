<?php

namespace Tests\Feature\Console\Commands\Ones\Release;

use App\Message;
use App\MessageHelper;
use Tests\FeatureTestCase;

class HandleMessageNamespaceHistoryDataTest extends FeatureTestCase
{
    public function testHandle()
    {
        // 整理一下数据
        MessageHelper::createEntryReceivedMessages(
            80000,
            '123123',
            1
        );
        $message = Message::query()->first();
        $message->namespace = 'asdasd';
        $message->save();

        // 执行脚本
        $this->artisan('one:release:message:handle-message-namespace-history-data --type=1');

        $message = Message::query()->first();
        $this->assertEquals(config('message_template.entry_received.group'), $message->namespace);
    }
}
