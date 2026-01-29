<?php

namespace Tests\old\Unit\Services;

use App\Services\External\Ali\AliLog;
use App\Services\Internal\Sender\SenderService;
use App\Services\Internal\UserPanel\UserPanelService;
use GuzzleHttp\Psr7\Response;
use Mockery;
use Tests\old\TestCase;
use Zipto\AliyunLogSdk\Client;

class AliLogTest extends TestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $mock = Mockery::mock(SenderService::class)->makePartial();
        $mock->shouldReceive('feishu')->withAnyArgs()->andReturn(new Response(200, [], json_encode([
            'code' => 200,
            'message' => '调用成功'
        ])));
        $this->instance(SenderService::class, $mock);
    }
    private function setCanPush()
    {
        $this->app['env'] = 'production';
        config(['aliyun_log.push' => true]);
    }
    public function testCanNotPushInTesting()
    {
        $this->assertFalse(app("AliLog")->canPush());
    }

    public function testCanNotPushInLocal()
    {
        $this->app['env'] = 'local';
        $this->assertFalse(app("AliLog")->canPush());
    }

    public function testCanNotPushInProduction()
    {
        $this->app['env'] = 'production';
        $this->assertFalse(app("AliLog")->canPush());
    }

    public function testCanPushInProductionWithConfig()
    {
        $this->setCanPush();
        $this->assertTrue(app("AliLog")->canPush());
    }

    public function testCount()
    {
        $this->setCanPush();
        $this->assertEquals(0, app("AliLog")->count());
        app("AliLog")->appendLog('hello', 'world', 'info');
        $this->assertEquals(1, app("AliLog")->count());
    }

    public function testAppendLog()
    {
        $this->setCanPush();
        $AliLog = app("AliLog");
        $AliLog->appendLog('hello', 'world', 'info');
        $cache = $this->getPrivateValue($AliLog, 'cache');
        $this->assertArrayHasKey('hello', $cache);
        $this->assertCount(1, $cache['hello']);
        $AliLog->appendLog('hello', 'world2', 'info');
        $cache = $this->getPrivateValue($AliLog, 'cache');
        $this->assertCount(2, $cache['hello']);

        // if the current count of cache is bigger than async_max_cache, it will send once
        config(['aliyun_log.async_max_cache' => 1]);
        $AliLog->appendLog('hello', 'world3', 'info');
        $cache = $this->getPrivateValue($AliLog, 'cache');
        $this->assertCount(0, $cache);

        config(['aliyun_log.async_max_cache' => 100]);
        config(['aliyun_log.async_max_second' => 1]);
        sleep(2); // 假设推送间隔为1s, 那么sleep 2s后，再append一条日志，应该会触发推送
        $AliLog->appendLog('hello', 'world3', 'info');
        $cache = $this->getPrivateValue($AliLog, 'cache');
        $this->assertCount(0, $cache);

        // 假设最多积累10字节的日志，那么这条超过 10 字节的日志，append后，即会推送
        config(['aliyun_log.async_max_length' => 10]);
        $AliLog->appendLog('hello', 'a message that bigger than 10 byte', 'info');
        $cache = $this->getPrivateValue($AliLog, 'cache');
        $this->assertCount(0, $cache);
    }

    public function testGetAliClient()
    {
        $AliLog = app("AliLog");
        $fake_config = [
            'push' => true,
            'access_key_id' => 123,
            'access_key_secret' => 456,
            'endpoint' => 'hello',
            'project' => 'world',
            'async_max_cache' => 1000 ,
        ];
        config(['aliyun_log' => $fake_config]);
        $client = $this->invokePrivateMethod($AliLog, 'getAliClient');
        $this->assertInstanceOf(\Zipto\AliyunLogSdk\Client::class, $client);
        $this->assertEquals($fake_config['access_key_id'], $this->getPrivateValue($client, 'accessKeyId'));
        $this->assertEquals($fake_config['access_key_secret'], $this->getPrivateValue($client, 'accessKeySecret'));
        $this->assertEquals($fake_config['endpoint'], $this->getPrivateValue($client, 'endpoint'));
        $this->assertEquals($fake_config['project'], $this->getPrivateValue($client, 'project'));
    }

    public function testSendBatch()
    {
        // 模拟 $this->canPush() 返回 false 的情况
        $mock = $this->getMockBuilder(AliLog::class)
            ->onlyMethods(['canPush'])
            ->getMock();

        $mock->expects($this->once())
            ->method('canPush')
            ->willReturn(false);

        $mock->sendBatch(); // 因为没有 append，所以不应该进入 foreach 循环
        // 断言 $this->getAliClient() 没有被调用
        $this->expectOutputString('');

        // 模拟 $this->canPush() 返回 true 的情况
        $mock = $this->getMockBuilder(AliLog::class)
            ->onlyMethods(['canPush', 'getAliClient'])
            ->getMock();
        $mock->appendLog('hello', 'world', 'info');
        $mock->expects($this->once())
            ->method('canPush')
            ->willReturn(true);
        $mock->expects($this->once())
            ->method('getAliClient')
            ->willReturn(Client::class); // 简单模拟一个对象
        $mock->sendBatch(); // 进入 foreach 循环
        // 断言 $this->cache 被 unset
        $this->assertEmpty($this->getPrivateValue($mock, 'cache'));
    }


    public function testUserPanelExportNotPush()
    {
        $aliLog = $this->getMockBuilder(AliLog::class)
            ->onlyMethods(['canPush', 'getAliClient'])
            ->getMock();
        // 设置 canPush() 无论调用多少次，都返回 true
        $aliLog->method('canPush')
            ->willReturn(true);

        // 把 app('AliLog') 替换为mock出来的 $aliLog
        $this->app->instance('AliLog', $aliLog);

        // 设置 $pannel->request 方法里， $this->client->request($method, $url, $data); 返回的是 'Response hello: file'
        $httpClient = $this->getMockBuilder(\GuzzleHttp\Client::class)
            ->onlyMethods(['request'])
            ->getMock();
        $httpClient->expects($this->once())
            ->method('request')
            ->willReturn(new Response());

        $panel = $this->getMockBuilder(UserPanelService::class)
            ->setMethods(['beforeRequestParamsHandle'])
            ->getMock();
        $panel->expects($this->once())
            ->method('beforeRequestParamsHandle')
            ->willReturn('');

        $this->setPrivateValue($panel, 'client', $httpClient);
        $panel->request('hello', 'GET', 'url', [], 'file');

        $cache = $this->getPrivateValue($aliLog, 'cache');

        $this->assertArrayHasKey('user-service-api', $cache);
        $this->assertEquals("Response hello: file", $cache['user-service-api'][1]['message']);
    }

    public function testSendOnce()
    {
        // 模拟 $this->canPush() 返回 false 的情况
        $mock = $this->getMockBuilder(AliLog::class)
            ->onlyMethods(['canPush'])
            ->getMock();

        $mock->expects($this->once())
            ->method('canPush')
            ->willReturn(false);

        $mock->sendOnce('hello', 'world', 'info');
        $this->expectOutputString('');

        // 模拟 $this->canPush() 返回 true 的情况
        $mock = $this->getMockBuilder(AliLog::class)
            ->onlyMethods(['canPush', 'getAliClient'])
            ->getMock();

        $mock->expects($this->once())
            ->method('canPush')
            ->willReturn(true);
        $mock->expects($this->once())
            ->method('getAliClient')
            ->willReturn(new Client('hello', 'world', 'nihao', 'shijie')); // 简单模拟一个对象
        $mock->sendOnce('hello', 'world', 'info');
    }
}
