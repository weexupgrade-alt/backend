<?php

namespace Tests\old\Unit\Services\Notify;

use App\Services\Business\Notify\NotifyServer;
use App\Services\Internal\Notify\Feishu;
use App\Services\Internal\Sender\SenderService;
use GuzzleHttp\Psr7\Response;
use Mockery;
use Tests\old\TestCase;

class FeishuTest extends TestCase
{
    public function setUp(): void
    {
        parent::setUp();
        // 把环境设置为非测试环境
        $this->app['env'] = 'production';

        $mock = Mockery::mock(SenderService::class)->makePartial();
        $mock->shouldReceive('feishu')->withAnyArgs()->andReturn(new Response(200, [], json_encode([
            'code' => 200,
            'message' => '调用成功'
        ])));
        $this->instance(SenderService::class, $mock);
    }

    public function testSendNotifyText()
    {
        Feishu::sendNotifyText("hello", "warn", ['abc']);

        // 读取日志文件, 断言能在日志中找到推送的信息
        $log = file_get_contents(storage_path('logs/feishu_notify.log'));
        $this->assertStringContainsString('hello', $log);
        $this->assertStringContainsString('sender-service', $log);
    }

    public function testSendError()
    {
        NotifyServer::sendError("world", [], Feishu::LEVEL_INFO, false);
        // 读取日志文件, 断言能在日志中找到推送的信息
        $log = file_get_contents(storage_path('logs/feishu_notify.log'));
        $this->assertStringContainsString('world', $log);
        $this->assertStringContainsString('sender-service', $log);
    }

    public function testSendInfo()
    {
        NotifyServer::sendInfo("nihao", [], Feishu::LEVEL_INFO, false);
        // 读取日志文件, 断言能在日志中找到推送的信息
        $log = file_get_contents(storage_path('logs/feishu_notify.log'));
        $this->assertStringContainsString('nihao', $log);
        $this->assertStringContainsString('sender-service', $log);
    }
}
