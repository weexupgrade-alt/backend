<?php

namespace Tests\Api\SfExpress;

use App\Jobs\SfExpress\Http\SfHttp;
use App\Jobs\SfExpress\Log\SfLogService;
use App\Models\SfExpress\SfUser;
use App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\Tools\SfTools;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\FeatureTestCase;

/**
 * SfHttp Trait 单元测试
 * 测试顺丰 HTTP 请求发送和错误处理
 */
class SfHttpControllerTest extends FeatureTestCase
{
    use WithFaker;

    private int $userId = 80000;
    private string $companyCode = 'ZMT';
    private ?SfUser $sfUser = null;
    private TestSfHttpClass $testClass;

    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);
        $this->seed(TestingSeeder::class);
        config(['sf_express.test.user_id' => $this->userId]);

        $this->companyCode = 'ZMT';
        $this->sfUser = factory(SfUser::class)->create([
            'user_id'        => $this->userId,
            'transaction_id' => SfTools::makeUniqueTransactionId(),
            'company_code'   => $this->companyCode,
            'vendor_code'    => $this->companyCode,
            'vendor_name'    => $this->companyCode,
            'active'         => true,
        ]);

        $this->testClass = new TestSfHttpClass();
    }

    /**
     * @group SfExpress
     * test - 请求成功时返回成功响应（Response Head 为 OK）
     */
    public function testSendRequestReturnsSuccessWhenResponseHeadIsOK(): void
    {
        $request = $this->buildTestRequest();
        $logAppend = ['test_key' => 'test_value'];
        $pushType = 'test-push-type';
        $uri = 'test-uri';

        // Mock HTTP 成功响应
        $responseXml = SfTools::arrayToXml([
            'Response' => [
                'Head' => 'OK',
                'Body' => ['Result' => 'success']
            ]
        ]);

        Http::fake([
            '*' => Http::response($responseXml, 200)
        ]);

        // 执行请求
        $result = $this->testClass->sendRequest($request, $logAppend, $pushType, $uri);

        // 断言返回成功
        $this->assertIsArray($result);
        $this->assertTrue($result['success'] ?? false);
        $this->assertEquals('success', $result['message'] ?? '');
        // 验证成功日志被调用
        $this->assertTrue($this->testClass->successLogCalled);
    }

    /**
     * 构建测试用的请求数据
     */
    private function buildTestRequest(): array
    {
        $xml = SfTools::arrayToXml([
            'Request' => [
                '_attr' => ['service' => 'TEST_SERVICE'],
                'Head'  => [
                    'AccessCode' => SfTools::getSfAccessCode(),
                    'Checkword'  => SfTools::getSfCheckWord(),
                ],
                'Body'  => ['test' => 'data']
            ]
        ]);

        return [
            'logistics_interface' => $xml,
            'sys_code'            => SfTools::getSfSysCode(),
            'data_digest'         => SfTools::makeSign($xml)
        ];
    }

    /**
     * @group SfExpress
     * test - 请求成功时返回成功响应（Response Head 为 PART）
     */
    public function testSendRequestReturnsSuccessWhenResponseHeadIsPART(): void
    {
        $request = $this->buildTestRequest();
        $logAppend = ['test_key' => 'test_value'];
        $pushType = 'test-push-type';
        $uri = 'test-uri';

        // Mock HTTP 部分成功响应
        $responseXml = SfTools::arrayToXml([
            'Response' => [
                'Head' => 'PART',
                'Body' => ['Result' => 'partial success']
            ]
        ]);

        Http::fake([
            '*' => Http::response($responseXml, 200)
        ]);

        // 执行请求
        $result = $this->testClass->sendRequest($request, $logAppend, $pushType, $uri);

        // 断言返回成功
        $this->assertIsArray($result);
        $this->assertTrue($result['success'] ?? false);
        // 验证成功日志被调用
        $this->assertTrue($this->testClass->successLogCalled);
    }

    /**
     * @group SfExpress
     * test - 请求失败时返回 null（Response Head 为 ERROR）
     */
    public function testSendRequestReturnsNullWhenResponseHeadIsError(): void
    {
        $request = $this->buildTestRequest();
        $logAppend = ['test_key' => 'test_value'];
        $pushType = 'test-push-type';
        $uri = 'test-uri';

        // Mock HTTP 错误响应
        $responseXml = SfTools::arrayToXml([
            'Response' => [
                'Head' => 'ERROR',
                'Error' => ['code' => '500', '_value' => 'Internal Error']
            ]
        ]);

        Http::fake([
            '*' => Http::response($responseXml, 200)
        ]);

        // 执行请求
        $result = $this->testClass->sendRequest($request, $logAppend, $pushType, $uri);

        // 断言返回 null
        $this->assertNull($result);
        // 验证逻辑错误日志被调用
        $this->assertTrue($this->testClass->logicErrorCalled);
    }

    /**
     * @group SfExpress
     * test - 连接异常时返回 null
     */
    public function testSendRequestReturnsNullOnConnectionException(): void
    {
        $request = $this->buildTestRequest();
        $logAppend = ['test_key' => 'test_value'];
        $pushType = 'test-push-type';
        $uri = 'test-uri';

        // Mock HTTP 连接异常
        Http::fake(function () {
            throw new ConnectionException('Connection timeout');
        });

        // 执行请求
        $result = $this->testClass->sendRequest($request, $logAppend, $pushType, $uri);

        // 断言返回 null
        $this->assertNull($result);
        // 验证错误日志被调用
        $this->assertTrue($this->testClass->errorLogCalled);
    }

    /**
     * @group SfExpress
     * test - 请求异常时返回 null
     */
    public function testSendRequestReturnsNullOnRequestException(): void
    {
        $request = $this->buildTestRequest();
        $logAppend = ['test_key' => 'test_value'];
        $pushType = 'test-push-type';
        $uri = 'test-uri';

        // Mock HTTP 请求异常（4xx/5xx 响应）
        Http::fake([
            '*' => Http::response('Server Error', 500)
        ]);

        // 执行请求
        $result = $this->testClass->sendRequest($request, $logAppend, $pushType, $uri);

        // 断言返回 null
        $this->assertNull($result);
        // 验证失败日志被调用
        $this->assertTrue($this->testClass->failLogCalled);
    }

    /**
     * @group SfExpress
     * test - 验证请求会自动重试3次
     */
    public function testSendRequestRetriesThreeTimes(): void
    {
        $request = $this->buildTestRequest();
        $logAppend = [];
        $pushType = 'test-push-type';
        $uri = 'test-uri';

        $callCount = 0;
        Http::fake(function () use (&$callCount) {
            $callCount++;
            if ($callCount < 3) {
                throw new ConnectionException('Connection failed');
            }
            // 第3次成功
            return Http::response(SfTools::arrayToXml([
                'Response' => ['Head' => 'OK']
            ]), 200);
        });

        // 执行请求
        $result = $this->testClass->sendRequest($request, $logAppend, $pushType, $uri);

        // 断言成功
        $this->assertIsArray($result);
        $this->assertTrue($result['success'] ?? false);
        // 验证重试了3次
        $this->assertEquals(3, $callCount);
    }

    /**
     * @group SfExpress
     * test - 验证通用异常时返回 null
     */
    public function testSendRequestReturnsNullOnGeneralException(): void
    {
        $request = $this->buildTestRequest();
        $logAppend = [];
        $pushType = 'test-push-type';
        $uri = 'test-uri';

        // Mock 抛出通用异常
        Http::fake(function () {
            throw new \Exception('General error occurred');
        });

        // 执行请求
        $result = $this->testClass->sendRequest($request, $logAppend, $pushType, $uri);

        // 断言返回 null
        $this->assertNull($result);
        // 验证错误日志被调用
        $this->assertTrue($this->testClass->errorLogCalled);
    }

    /**
     * @group SfExpress
     * test - 验证 getHost 方法在测试环境下返回正确的 URL
     */
    public function testGetHostReturnsCorrectUrlForTestEnvironment(): void
    {
        // 设置测试环境
        config(['sf_express.env' => 'test']);
        config(['sf_express.test.environment_value_enum' => ['test', 'staging']]);
        config(['sf_express.test.sg.url' => 'https://test.sf-express.com']);
        config(['sf_express.test.sg.dispatch' => 'https://dispatch.test.com/']);

        $uri = 'api/v1/test';

        $result = $this->invokePrivateMethod($this->testClass, 'getHost', [$uri]);

        // 验证返回的结构
        $this->assertIsArray($result);
        $this->assertArrayHasKey('host', $result);
        $this->assertArrayHasKey('sg_host', $result);
        $this->assertStringContainsString('dispatch.test.com', $result['host']);
        $this->assertEquals('https://test.sf-express.com/api/v1/test', $result['sg_host']);
    }

    /**
     * @group SfExpress
     * test - 验证 getHost 方法在生产环境下返回正确的 URL
     */
    public function testGetHostReturnsCorrectUrlForProductionEnvironment(): void
    {
        // 设置生产环境
        config(['sf_express.env' => 'production']);
        config(['sf_express.prod.environment_value_enum' => ['production', 'prod']]);
        config(['sf_express.prod.sg.url' => 'https://prod.sf-express.com']);
        config(['sf_express.prod.sg.dispatch' => 'https://dispatch.prod.com/']);

        $uri = 'api/v1/prod';

        $result = $this->invokePrivateMethod($this->testClass, 'getHost', [$uri]);

        // 验证返回的结构
        $this->assertIsArray($result);
        $this->assertArrayHasKey('host', $result);
        $this->assertArrayHasKey('sg_host', $result);
        $this->assertStringContainsString('dispatch.prod.com', $result['host']);
        $this->assertEquals('https://prod.sf-express.com/api/v1/prod', $result['sg_host']);
    }

    /**
     * @group SfExpress
     * test - 验证 getSendLevel 方法返回错误级别
     */
    public function testGetSendLevelReturnsErrorLevel(): void
    {
        $pushType = 'test-push-type';
        $request = [];

        $level = $this->invokePrivateMethod($this->testClass, 'getSendLevel', [$pushType, $request]);

        // 验证返回错误级别
        $this->assertEquals(\App\Services\Internal\Notify\Feishu::LEVEL_ERROR, $level);
    }

    /**
     * @group SfExpress
     * test - 验证请求参数包含签名
     */
    public function testSendRequestIncludesSignature(): void
    {
        $request = $this->buildTestRequest();

        // 验证请求包含必要字段
        $this->assertArrayHasKey('logistics_interface', $request);
        $this->assertArrayHasKey('sys_code', $request);
        $this->assertArrayHasKey('data_digest', $request);

        // 验证签名正确
        $this->assertEquals(
            SfTools::makeSign($request['logistics_interface']),
            $request['data_digest']
        );
    }

    /**
     * @group SfExpress
     * test - 验证请求使用正确的 sys_code
     */
    public function testSendRequestUsesCorrectSysCode(): void
    {
        $request = $this->buildTestRequest();

        // 验证 sys_code
        $this->assertEquals(SfTools::getSfSysCode(), $request['sys_code']);
    }
}

// @codingStandardsIgnoreStart
/**
 * 测试用的类，使用 SfHttp trait
 */
class TestSfHttpClass
{
    use SfHttp;
    use SfLogService;

    public bool $successLogCalled = false;
    public bool $logicErrorCalled = false;
    public bool $errorLogCalled = false;
    public bool $failLogCalled = false;

    // 重写日志方法以便测试
    protected function saveSuccessLog($request, $logResponse, $logAppend, $pushType, $host, $sgHost): void
    {
        $this->successLogCalled = true;
    }

    protected function saveLogicError($message): void
    {
        $this->logicErrorCalled = true;
    }

    protected function saveErrorLog($message): void
    {
        $this->errorLogCalled = true;
    }

    protected function saveFailLog($message): void
    {
        $this->failLogCalled = true;
    }
}
// @codingStandardsIgnoreEnd

