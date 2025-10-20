<?php

namespace Tests\Unit\Jobs\SfExpress\Log;

use App\Helper;
use App\Jobs\SfExpress\Log\SfLogService;
use App\Models\SfExpress\SfPushErrorLog;
use App\Models\SfExpress\SfPushSuccessLog;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

/**
 * SfLogService Trait 单元测试
 * 测试顺丰日志服务的方法
 */
class SfLogServiceTest extends FeatureTestCase
{
    use WithFaker;

    private TestSfLogServiceClass $testClass;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->testClass = new TestSfLogServiceClass();
    }

    /**
     * @group SfExpress
     * test - 验证 saveFailLog 方法保存失败日志
     */
    public function testSaveFailLog(): void
    {
        $message = [
            'push_type' => 'test-push-type',
            'host' => 'https://test.com',
            'origin_host' => 'https://test.com',
            'append' => [
                'user_id' => 12345,
                'sf_company_code' => 'TEST_COMPANY'
            ],
            'request' => [
                'logistics_interface' => '<xml>test request</xml>'
            ],
            'response' => [
                'error' => 'Request failed'
            ],
            'push_id' => 'test_push_id_123'
        ];

        // 调用方法
        $this->testClass->saveFailLog($message);

        // 验证失败日志被调用
        $this->assertTrue($this->testClass->failLogCalled);

        // 验证数据库中的错误日志记录
        $this->assertDatabaseHas('sf_push_error_logs', [
            'user_id' => 12345,
            'sf_company_code' => 'TEST_COMPANY',
            'push_type' => 'test-push-type',
            'host' => 'https://test.com',
            'origin_host' => 'https://test.com',
            'level' => 'fail',
            'request_xml' => '<xml>test request</xml>',
            'state' => SfPushErrorLog::STATE_UNTREATED
        ]);
    }

    /**
     * @group SfExpress
     * test - 验证 saveLogicError 方法保存逻辑错误日志
     */
    public function testSaveLogicError(): void
    {
        $message = [
            'push_type' => 'test-push-type',
            'host' => 'https://test.com',
            'origin_host' => 'https://test.com',
            'append' => [
                'user_id' => 67890,
                'sf_company_code' => 'LOGIC_COMPANY'
            ],
            'request' => [
                'logistics_interface' => '<xml>lerror request</xml>'
            ],
            'response' => [
                'error' => 'Logic validation failed'
            ],
            'push_id' => 'logic_push_id_456'
        ];

        // 调用方法
        $this->testClass->saveLogicError($message);

        // 验证逻辑错误日志被调用
        $this->assertTrue($this->testClass->logicErrorCalled);

        // 验证数据库中的逻辑错误日志记录
        $this->assertDatabaseHas('sf_push_error_logs', [
            'user_id' => 67890,
            'sf_company_code' => 'LOGIC_COMPANY',
            'push_type' => 'test-push-type',
            'level' => 'logic_error',
            'state' => SfPushErrorLog::STATE_UNTREATED
        ]);
    }

    /**
     * @group SfExpress
     * test - 验证 saveErrorLog 方法保存一般错误日志
     */
    public function testSaveErrorLog(): void
    {
        $message = [
            'push_type' => 'test-push-type',
            'host' => 'https://test.com',
            'origin_host' => 'https://test.com',
            'append' => [
                'user_id' => 11111,
                'sf_company_code' => 'ERROR_COMPANY'
            ],
            'request' => [
                'logistics_interface' => '<xml>error request</xml>'
            ],
            'response' => [
                'error' => 'General error occurred'
            ],
            'push_id' => 'error_push_id_789'
        ];

        // 调用方法
        $this->testClass->saveErrorLog($message);

        // 验证错误日志被调用
        $this->assertTrue($this->testClass->errorLogCalled);

        // 验证数据库中的错误日志记录
        $this->assertDatabaseHas('sf_push_error_logs', [
            'user_id' => 11111,
            'sf_company_code' => 'ERROR_COMPANY',
            'push_type' => 'test-push-type',
            'level' => 'error',
            'state' => SfPushErrorLog::STATE_UNTREATED
        ]);
    }

    /**
     * @group SfExpress
     * test - 验证 saveDbErrorLog 方法处理缺少字段的情况
     */
    public function testSaveDbErrorLogWithMissingFields(): void
    {
        $message = [
            'push_type' => 'test-push-type',
            'host' => 'https://test.host.com',
            'origin_host' => 'https://temu.host.com',
            'append' => [], // 空的 append，测试默认值处理
            'request' => [
                'logistics_interface' => '<xml>test</xml>'
            ],
            'response' => [],
            'push_id' => 'test_push_id'
        ];

        // 直接调用私有方法
        $this->invokePrivateMethod($this->testClass, 'saveDbErrorLog', [$message, 'test_level']);

        // 验证数据库记录使用了默认值
        $this->assertDatabaseHas('sf_push_error_logs', [
            'user_id' => 0, // 默认值
            'sf_company_code' => '', // 默认值
            'push_type' => 'test-push-type',
            'level' => 'test_level'
        ]);
    }

    /**
     * @group SfExpress
     * test - 验证 saveDbSuccessLog 方法处理缺少字段的情况
     */
    public function testSaveDbSuccessLogWithMissingFields(): void
    {
        $request = [
            'logistics_interface' => '<xml>success request</xml>'
        ];
        $response = [];
        $append = []; // 空的 append，测试默认值处理
        $pushType = 'success-push-type';
        $host = 'https://success.host.com';
        $temuHost = 'https://success.host.com';
        $pushId = 'success_push_id';

        // 直接调用私有方法
        $this->invokePrivateMethod($this->testClass, 'saveDbSuccessLog', [
            $request, $response, $append, $pushType, $host, $temuHost, $pushId
        ]);

        // 验证数据库记录使用了默认值
        $this->assertDatabaseHas('sf_push_success_logs', [
            'user_id' => 0, // 默认值
            'sf_company_code' => '', // 默认值
            'push_type' => 'success-push-type',
            'host' => 'https://success.host.com',
            'origin_host' => 'https://success.host.com',
            'push_id' => $pushId
        ]);
    }

    /**
     * @group SfExpress
     * test - 验证日志记录中 request_xml 字段正确提取
     */
    public function testLogRecordsExtractRequestXmlCorrectly(): void
    {
        $request = [
            'logistics_interface' => '<Request><Head>OK</Head></Request>',
            'other_field' => 'ignored'
        ];
        $response = [];
        $append = [
            'user_id' => 99999,
            'sf_company_code' => 'XML_TEST_COMPANY'
        ];
        $pushType = 'xml-test-push';
        $host = 'https://xml.test.com';
        $temuHost = 'https://xml.test.com';

        // 测试成功日志
        $this->testClass->saveSuccessLog($request, $response, $append, $pushType, $host, $temuHost);

        $this->assertDatabaseHas('sf_push_success_logs', [
            'request_xml' => '<Request><Head>OK</Head></Request>'
        ]);

        // 测试错误日志
        $message = [
            'push_type' => $pushType,
            'host' => $host,
            'origin_host' => $temuHost,
            'append' => $append,
            'request' => $request,
            'response' => [],
            'push_id' => 'test_xml_push_id'
        ];

        $this->testClass->saveErrorLog($message);

        $this->assertDatabaseHas('sf_push_error_logs', [
            'request_xml' => '<Request><Head>OK</Head></Request>'
        ]);
    }
}

// @codingStandardsIgnoreStart
/**
 * 测试用的类，使用 SfLogService trait
 */
class TestSfLogServiceClass
{
    use SfLogService;

    public bool $successLogCalled = false;
    public bool $failLogCalled = false;
    public bool $logicErrorCalled = false;
    public bool $errorLogCalled = false;

    // 重写日志方法以便验证调用
    public function saveSuccessLog(array $request, array $response, array $append, string $pushType, string $host, string $temuHost): void
    {
        $this->successLogCalled = true;
        // 调用 trait 的方法实现
        $pushId = TemuTools::makeUniqueJobId();
        Helper::writeLog('sf-zipto-push_success', [
            'push_type'   => $pushType,
            'host'        => $host,
            'origin_host' => $temuHost,
            'append'      => $append,
            'request'     => $request,
            'response'    => $response,
            'push_id'     => $pushId
        ]);
        $this->saveDbSuccessLog($request, $response, $append, $pushType, $host, $temuHost, $pushId);
    }

    public function saveFailLog(array $message): void
    {
        $this->failLogCalled = true;
        // 调用 trait 的方法实现
        Helper::writeLog('sf-zipto-push-fail', $message, 'error');
        $this->saveDbErrorLog($message, 'fail');
    }

    public function saveLogicError(array $message): void
    {
        $this->logicErrorCalled = true;
        // 调用 trait 的方法实现
        Helper::writeLog('sf-zipto-push-logic-error', $message, 'error');
        $this->saveDbErrorLog($message, 'logic_error');
    }

    public function saveErrorLog(array $message): void
    {
        $this->errorLogCalled = true;
        // 调用 trait 的方法实现
        Helper::writeLog('sf-zipto-push-error', $message, 'error');
        $this->saveDbErrorLog($message, 'error');
    }
}
// @codingStandardsIgnoreEnd
