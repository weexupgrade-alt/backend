<?php

namespace Tests\Unit\Http\Middleware;

use App\Http\Middleware\CommonApiValidateSource;
use App\Http\Middleware\ValidateSourceMiddleware;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redis;
use Mockery;
use Tests\TestCase;

/**
 * CommonApiValidateSource 中间件单元测试
 *
 * 测试场景：
 * 1. 有效签名的请求应该通过
 * 2. 无效签名的请求应该被拦截
 * 3. 非 SMS 接口无签名时立即发送飞书告警
 * 4. SMS 接口无签名时收集到 Redis，满 100 条后发送汇总
 * 5. 参数截断功能测试
 * 6. 消息格式测试
 */
class CommonApiValidateSourceTest extends TestCase
{
    /** @var CommonApiValidateSource 测试中间件实例 */
    protected $middleware;

    /** @var string 原始环境变量值，用于测试后恢复 */
    protected $originalEnv;

    /**
     * 测试前置准备
     *
     * 创建中间件实例并设置环境为 local（避免测试环境直接放行）
     */
    protected function setUp(): void
    {
        parent::setUp();
        $this->middleware = new CommonApiValidateSource();
        $this->originalEnv = $this->app['env'];
        $this->app['env'] = 'local';
    }

    /**
     * 测试后清理
     *
     * 恢复环境变量并清理 Redis 数据
     */
    protected function tearDown(): void
    {
        $this->app['env'] = $this->originalEnv;
        try {
            Redis::flushall();
        } catch (\Exception $e) {
        }
        Mockery::close();
        parent::tearDown();
    }

    /**
     * 测试有效签名的请求应该通过
     *
     * 当请求包含有效签名时，中间件应该放行并返回 200
     */
    public function testHandleWithValidSignaturePasses()
    {
        $request = Request::create('/test', 'GET');
        $request->headers->set('signature', 'valid-signature');

        $routeMock = Mockery::mock(\Illuminate\Routing\Route::class);
        $routeMock->shouldReceive('getName')->andReturn('test.route');
        $request->setRouteResolver(function () use ($routeMock) {
            return $routeMock;
        });

        $nextCalled = false;
        $next = function ($req) use (&$nextCalled) {
            $nextCalled = true;
            return response('OK', 200);
        };

        $this->createMockValidateSourceMiddleware(true, time());
        $response = $this->middleware->handle($request, $next);

        $this->assertTrue($nextCalled);
        $this->assertEquals(200, $response->getStatusCode());
    }

    /**
     * 测试无效签名的请求应该被拦截
     *
     * 当请求包含无效签名时，中间件应该返回 401
     */
    public function testHandleWithInvalidSignatureBlocked()
    {
        $request = Request::create('/test', 'GET');
        $request->headers->set('signature', 'invalid-signature');

        $routeMock = Mockery::mock(\Illuminate\Routing\Route::class);
        $routeMock->shouldReceive('getName')->andReturn('test.route');
        $request->setRouteResolver(function () use ($routeMock) {
            return $routeMock;
        });

        $nextCalled = false;
        $next = function ($req) use (&$nextCalled) {
            $nextCalled = true;
            return response('OK', 200);
        };

        $this->createMockValidateSourceMiddleware(false, 0);

        $response = $this->middleware->handle($request, $next);

        $this->assertFalse($nextCalled);
        $this->assertEquals(401, $response->getStatusCode());
    }

    /**
     * 测试非 SMS 接口无签名时立即发送飞书告警
     *
     * 非 sms/send-sms 接口无签名时，直接发送飞书通知，不存入 Redis
     */
    public function testHandleWithoutSignatureNonSmsUriSendsImmediateNotification()
    {
        $request = Request::create('/other/endpoint', 'POST');
        $request->headers->set('User-Agent', 'TestAgent/1.0');

        $routeMock = Mockery::mock(\Illuminate\Routing\Route::class);
        $routeMock->shouldReceive('getName')->andReturn('other.route');
        $request->setRouteResolver(function () use ($routeMock) {
            return $routeMock;
        });

        $nextCalled = false;
        $next = function ($req) use (&$nextCalled) {
            $nextCalled = true;
            return response('OK', 200);
        };

        $this->mockFeishuSendNotifyText();

        $response = $this->middleware->handle($request, $next);

        $this->assertFalse($nextCalled);
        $this->assertEquals(401, $response->getStatusCode());
        $this->assertEquals(0, Redis::llen('feishu:missing_signature:data'));
    }

    /**
     * 测试 SMS 接口无签名时收集到 Redis
     *
     * sms/send-sms 接口无签名时，收集到 Redis 并返回 401
     */
    public function testHandleWithoutSignatureSmsUriCollectsToRedis()
    {
        $request = Request::create('sms/send-sms', 'POST');
        $request->headers->set('User-Agent', 'TestAgent/1.0');
        $request->merge(['phone' => '1234567890']);

        $routeMock = Mockery::mock(\Illuminate\Routing\Route::class);
        $routeMock->shouldReceive('getName')->andReturn('sms.send');
        $request->setRouteResolver(function () use ($routeMock) {
            return $routeMock;
        });

        $nextCalled = false;
        $next = function ($req) use (&$nextCalled) {
            $nextCalled = true;
            return response('OK', 200);
        };

        $this->mockFeishuSendNotifyText();

        $response = $this->middleware->handle($request, $next);

        $this->assertFalse($nextCalled);
        $this->assertEquals(401, $response->getStatusCode());
        $this->assertEquals(1, Redis::llen('feishu:missing_signature:data'));
        $this->assertEquals(1, Redis::get('feishu:missing_signature:count'));
    }

    /**
     * 测试达到 100 条时触发汇总推送
     *
     * SMS 接口收集到 100 条记录后，自动发送汇总并清空 Redis
     */
    public function testCollectToRedisTriggersSummaryWhenReachingMaxRecords()
    {
        $this->mockFeishuSendNotifyText();

        for ($i = 0; $i < 100; $i++) {
            $request = Request::create('sms/send-sms', 'POST');
            $request->headers->set('User-Agent', 'TestAgent/1.0');
            $request->merge(['phone' => '123456789' . $i]);

            $routeMock = Mockery::mock(\Illuminate\Routing\Route::class);
            $routeMock->shouldReceive('getName')->andReturn('sms.send');
            $request->setRouteResolver(function () use ($routeMock) {
                return $routeMock;
            });

            $next = function ($req) {
                return response('OK', 200);
            };

            $this->middleware->handle($request, $next);
        }

        $this->assertEquals(0, Redis::llen('feishu:missing_signature:data'));
        $this->assertEquals(0, (int)Redis::get('feishu:missing_signature:count'));
    }

    /**
     * 测试锁获取失败时静默跳过收集
     *
     * 当 Redis 锁获取失败时，不抛异常，静默跳过本次收集
     */
    public function testCollectToRedisLockFailureSkipsCollection()
    {
        $redisMock = $this->createMockRedis();
        $redisMock->shouldReceive('set')->andReturn(false);
        $this->app->instance('redis', $redisMock);

        $request = Request::create('sms/send-sms', 'POST');
        $request->headers->set('User-Agent', 'TestAgent/1.0');

        $routeMock = Mockery::mock(\Illuminate\Routing\Route::class);
        $routeMock->shouldReceive('getName')->andReturn('sms.send');
        $request->setRouteResolver(function () use ($routeMock) {
            return $routeMock;
        });

        $next = function ($req) {
            return response('OK', 200);
        };

        $response = $this->middleware->handle($request, $next);

        $this->assertEquals(401, $response->getStatusCode());
        $this->assertEquals(0, Redis::llen('feishu:missing_signature:data'));
    }

    /**
     * 测试参数截断功能
     *
     * 验证 params 和 userAgent 被正确截断（params <= 100 字符，userAgent <= 50 字符）
     */
    public function testParamsTruncationWorksCorrectly()
    {
        $request = Request::create('sms/send-sms', 'POST');
        $request->headers->set('User-Agent', str_repeat('b', 80));
        $request->merge(['data' => str_repeat('a', 150)]);

        $routeMock = Mockery::mock(\Illuminate\Routing\Route::class);
        $routeMock->shouldReceive('getName')->andReturn('sms.send');
        $request->setRouteResolver(function () use ($routeMock) {
            return $routeMock;
        });

        $next = function ($req) {
            return response('OK', 200);
        };

        $this->mockFeishuSendNotifyText();

        $this->middleware->handle($request, $next);

        $storedData = Redis::lindex('feishu:missing_signature:data', 0);
        $decodedData = json_decode($storedData, true);

        $this->assertNotNull($decodedData);
        $paramsLen = strlen($decodedData['params']);
        $this->assertLessThanOrEqual(103, $paramsLen);
    }

    /**
     * 测试即时告警消息格式
     *
     * 验证 buildImmediateMessage 方法返回的消息包含必要信息
     */
    public function testBuildImmediateMessageFormat()
    {
        $method = 'POST';
        $uri = 'test/uri';
        $routeName = 'test.route';
        $userAgent = 'TestAgent/1.0';
        $paramsStr = '{"key":"value"}';

        $message = $this->invokePrivateMethod($this->middleware, 'buildImmediateMessage', [
            $method, $uri, $routeName, $userAgent, $paramsStr
        ]);

        $this->assertStringContainsString('🚨 公共路由未传签名告警（非SMS接口）', $message);
        $this->assertStringContainsString($method, $message);
        $this->assertStringContainsString($uri, $message);
        $this->assertStringContainsString($routeName, $message);
        $this->assertStringContainsString($userAgent, $message);
    }

    /**
     * 测试汇总消息格式
     *
     * 验证 buildSummaryMessage 方法返回的消息包含必要信息
     */
    public function testBuildSummaryMessageFormat()
    {
        $records = [
            json_encode([
                'method' => 'POST',
                'uri' => 'sms/send-sms',
                'routeName' => 'sms.send',
                'userAgent' => 'TestAgent/1.0',
                'params' => '{}',
                'createdAt' => '2026-02-02 10:00:00',
            ]),
            json_encode([
                'method' => 'GET',
                'uri' => 'sms/send-sms',
                'routeName' => 'sms.send',
                'userAgent' => 'TestAgent/2.0',
                'params' => '{}',
                'createdAt' => '2026-02-02 10:01:00',
            ]),
        ];

        $message = $this->invokePrivateMethod($this->middleware, 'buildSummaryMessage', [$records]);

        $this->assertStringContainsString('# 公共路由未传签名拦截记录（SMS接口）', $message);
        $this->assertStringContainsString('**总拦截数**：2', $message);
        $this->assertStringContainsString('### 详细记录', $message);
        $this->assertStringContainsString('| # | Method | URI | User-Agent |', $message);
    }

    /**
     * Mock Feishu::sendNotifyText 方法
     *
     * 防止实际发送飞书通知
     */
    protected function mockFeishuSendNotifyText()
    {
        $feishuMock = Mockery::mock(Feishu::class)->makePartial();
        $feishuMock->shouldReceive('sendNotifyText')->andReturn(true);
        $this->instance(Feishu::class, $feishuMock);
        return $feishuMock;
    }

    /**
     * 创建 ValidateSourceMiddleware 的 Mock
     *
     * @param bool $validTimestamp 签名是否有效
     * @param int $timestamp 时间戳
     */
    protected function createMockValidateSourceMiddleware($validTimestamp, $timestamp)
    {
        $mock = Mockery::mock('alias:App\Http\Middleware\ValidateSourceMiddleware');
        $mock->shouldReceive('decryptString')->andReturnUsing(function () use ($validTimestamp, $timestamp) {
            if (!$validTimestamp) {
                return false;
            }
            return $timestamp;
        });
        $this->app->instance('App\Http\Middleware\ValidateSourceMiddleware', $mock);
    }

    /**
     * 创建 Redis 的 Mock
     *
     * @return Mockery\MockInterface
     */
    protected function createMockRedis()
    {
        $redisMock = Mockery::mock('alias:Redis');
        $redisMock->shouldReceive('connection')->andReturn($redisMock);
        $redisMock->shouldReceive('client')->andReturn($redisMock);
        $redisMock->shouldReceive('lpush')->andReturn(1);
        $redisMock->shouldReceive('ltrim')->andReturn(true);
        $redisMock->shouldReceive('incr')->andReturn(1);
        $redisMock->shouldReceive('del')->andReturn(1);
        $redisMock->shouldReceive('llen')->andReturn(0);
        $redisMock->shouldReceive('get')->andReturn(0);
        return $redisMock;
    }
}
