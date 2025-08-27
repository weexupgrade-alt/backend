<?php

namespace Tests\Unit\Services\ExcelReader;

use App\AdminUser;
use App\BackendTask;
use App\Exceptions\LogicException;
use App\Helper;
use App\Models\FinancialTransaction;
use App\Services\Business\AsyncTask\ExcelReader\Service\Host\FinancialTransaction\StatementRefundReader;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Host\FinancialTransaction\StatementRefundExcelReader;
use App\Services\Business\BackendTask\BackendTaskService;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Redis;
use Tests\FeatureTestCase;
use Tests\Traits\MockData;
use Tests\Traits\SignIn;

// @codingStandardsIgnoreStart
class StatementRefundReaderTest extends FeatureTestCase
{
    use SignIn;
    use WithFaker;
    use MockData;

    private $admin = null;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([],  [
            'getStatements' => [
                'return' => [
                    'statements' => [
                        ['statement_id' => 'STMT001', 'amount' => 100.00],
                        ['statement_id' => 'STMT002', 'amount' => 50.75]
                    ]
                ]
            ]
        ]);

        $admin = AdminUser::query()->first();
        $this->admin = $admin;
    }

    /**
     * @test
     * @group Unit/Services
     * @group StatementRefundReader
     * 测试 StatementRefundReader 的 header 方法
     */
    public function testHeader()
    {
        $reader = new StatementRefundReader();
        $header = $reader->header();
        
        $this->assertIsArray($header);
        $this->assertArrayHasKey(__('financial-transactions.excel-header.user-id'), $header);
        $this->assertArrayHasKey(__('financial-transactions.excel-header.currency'), $header);
        $this->assertArrayHasKey(__('financial-transactions.excel-header.refund-statement'), $header);
        $this->assertArrayHasKey(__('financial-transactions.excel-header.refund-amount'), $header);
        
        $this->assertEquals('user_id', $header[__('financial-transactions.excel-header.user-id')]);
        $this->assertEquals('currency', $header[__('financial-transactions.excel-header.currency')]);
        $this->assertEquals('statement', $header[__('financial-transactions.excel-header.refund-statement')]);
        $this->assertEquals('amount', $header[__('financial-transactions.excel-header.refund-amount')]);
    }

    /**
     * @test
     * @group Unit/Services
     * @group StatementRefundReader
     * 测试 newOrder 方法
     */
    public function testNewOrder()
    {
        $reader = new StatementRefundReader();
        $orderClass = $reader->newOrder();
        
        $this->assertEquals(FinancialTransaction::class, $orderClass);
    }

    /**
     * @test
     * @group Unit/Services
     * @group StatementRefundReader
     * 测试 checkData 方法 - 用户数据验证
     */
    public function testCheckDataWithUsers()
    {
        $reader = new StatementRefundReader();
        
        $data = [
            'users' => [
                1,
                2
            ],
            'statements' => []
        ];
        
        $result = $reader->checkData($this->admin->id, $data);
        
        $this->assertIsArray($result);
        $this->assertArrayHasKey('users', $result);
        $this->assertArrayHasKey('statements', $result);
        $this->assertArrayHasKey('hash', $result);
        $this->assertIsString($result['hash']);
    }

    /**
     * @test
     * @group Unit/Services
     * @group StatementRefundReader
     * 测试 checkData 方法 - 流水数据验证
     */
    public function testCheckDataWithStatements()
    {
        $reader = new StatementRefundReader();
        
        $data = [
            'users' => [],
            'statements' => [
                [
                    'statement_id' => 'STMT001',
                    'currency' => 'USD'
                ],
                [
                    'statement_id' => 'STMT002',
                    'currency' => 'USD'
                ]
            ]
        ];
        
        $result = $reader->checkData($this->admin->id, $data);
        
        $this->assertIsArray($result);
        $this->assertArrayHasKey('users', $result);
        $this->assertArrayHasKey('statements', $result);
        $this->assertArrayHasKey('hash', $result);
    }

    /**
     * @test
     * @group Unit/Services
     * @group StatementRefundReader
     * 测试 setRow 方法 - 创建新订单
     */
    public function testSetRowCreateNewOrder()
    {
        $reader = new StatementRefundReader();
        
        // 创建后端任务
        $backendTask = factory(BackendTask::class)->create([
            'user_id' => $this->admin->id,
            'user_type' => AdminUser::class,
            'type' => StatementRefundExcelReader::TYPE
        ]);
        
        $data = [
            'identifier' => 'test_identifier_' . time(),
            'user_id' => 1,
            'currency' => 'USD',
            'total_amount' => 150.75,
            'amount' => 150.75,
            'statement' => 'STMT001'
        ];
        
        $result = $reader->setRow($data, $this->admin->id, $backendTask->id);
        
        $this->assertTrue($result);
        
        // 验证 Redis 中是否存储了订单信息
        $redisKey = Helper::REDIS_KEY_PREFIX . "import:financial-transaction:refund:{$backendTask->id}:" . $data['identifier'];
        $orderInfo = Redis::get($redisKey);
        $this->assertNotNull($orderInfo);
        
        // 验证数据库中是否创建了订单
        $order = FinancialTransaction::withTrashed()->find($orderInfo);
        $this->assertNotNull($order);
        $this->assertEquals($data['user_id'], $order->user_id);
        $this->assertEquals($data['currency'], $order->currency);
        $this->assertEquals(round($data['amount'], 2), $order->amount);
        $this->assertEquals(FinancialTransaction::REFUND_TYPE_STATEMENT, $order->refund_type);
        $this->assertEquals(FinancialTransaction::TYPE_REFUND, $order->type);
        $this->assertNotNull($order->deleted_at); // 应该是软删除状态
        
        // 清理 Redis
        Redis::del($redisKey);
    }

    /**
     * @test
     * @group Unit/Services
     * @group StatementRefundReader
     * 测试 setRow 方法 - 更新现有订单
     */
    public function testSetRowUpdateExistingOrder()
    {
        $reader = new StatementRefundReader();
        
        // 创建后端任务
        $backendTask = factory(BackendTask::class)->create([
            'user_id' => $this->admin->id,
            'user_type' => AdminUser::class,
            'type' => StatementRefundExcelReader::TYPE
        ]);
        
        // 先创建一个订单
        $identifier = 'test_identifier_' . time();
        $redisKey = Helper::REDIS_KEY_PREFIX . "import:financial-transaction:refund:{$backendTask->id}:" . $identifier;
        
        $order = factory(FinancialTransaction::class)->create([
            'user_id' => 1,
            'currency' => 'USD',
            'amount' => 150.75,
            'admin_id' => $this->admin->id,
            'type' => FinancialTransaction::TYPE_REFUND,
            'refund_type' => FinancialTransaction::REFUND_TYPE_STATEMENT,
            'deleted_at' => now()
        ]);
        
        Redis::set($redisKey, $order->id);
        
        $data = [
            'identifier' => $identifier,
            'statements' => [
                ['statement_id' => 'STMT001', 'amount' => 100.00],
                ['statement_id' => 'STMT002', 'amount' => 50.75]
            ]
        ];
        
        $result = $reader->setRow($data, $this->admin->id, $backendTask->id);
        
        $this->assertTrue($result);
        
        // 验证订单是否被更新
        $order->refresh();
        $this->assertNotNull($order->statements);
        
        // 清理 Redis
        Redis::del($redisKey);
    }

    /**
     * @test
     * @group Unit/Services
     * @group StatementRefundReader
     * 测试 setRow 方法 - 完成订单
     */
    public function testSetRowFinishOrder()
    {
        $reader = new StatementRefundReader();

        // 先创建一个订单
        $identifier = 'test_identifier_' . time();
         // 创建后端任务
         $backendTask = factory(BackendTask::class)->create([
            'user_id' => $this->admin->id,
            'user_type' => AdminUser::class,
            'type' => StatementRefundExcelReader::TYPE,
            'targets' => [
                $identifier => ['status' => BackendTask::STATUS_PROCESSING]
            ]
        ]);
        $redisKey = Helper::REDIS_KEY_PREFIX . "import:financial-transaction:refund:{$backendTask->id}:" . $identifier;
        
        $order = factory(FinancialTransaction::class)->create([
            'user_id' => 1,
            'currency' => 'USD',
            'amount' => 150.75,
            'admin_id' => $this->admin->id,
            'type' => FinancialTransaction::TYPE_REFUND,
            'refund_type' => FinancialTransaction::REFUND_TYPE_STATEMENT,
            'deleted_at' => now()
        ]);
        
        Redis::set($redisKey, $order->id);
        
        $data = [
            'identifier' => $identifier,
            'end' => true
        ];
        
        $result = $reader->setRow($data, $this->admin->id, $backendTask->id);
        
        $this->assertTrue($result);
        
        // 验证订单是否完成（软删除状态被移除）
        $order->refresh();
        $this->assertNull($order->deleted_at);
        
        // 验证 Redis 中的记录是否被删除
        $orderInfo = Redis::get($redisKey);
        $this->assertNull($orderInfo);
    }

    /**
     * @test
     * @group Unit/Services
     * @group StatementRefundReader
     * 测试 setRow 方法 - 删除订单
     */
    public function testSetRowDeleteOrder()
    {
        $reader = new StatementRefundReader();
        
        // 创建后端任务
        $backendTask = factory(BackendTask::class)->create([
            'user_id' => $this->admin->id,
            'user_type' => AdminUser::class,
            'type' => StatementRefundExcelReader::TYPE
        ]);
        
        // 先创建一个订单
        $identifier = 'test_identifier_' . time();
        $redisKey = Helper::REDIS_KEY_PREFIX . "import:financial-transaction:refund:{$backendTask->id}:" . $identifier;
        
        $order = factory(FinancialTransaction::class)->create([
            'user_id' => 1,
            'currency' => 'USD',
            'amount' => 150.75,
            'admin_id' => $this->admin->id,
            'type' => FinancialTransaction::TYPE_REFUND,
            'refund_type' => FinancialTransaction::REFUND_TYPE_STATEMENT,
            'deleted_at' => now()
        ]);
        
        Redis::set($redisKey, $order->id);
        
        $data = [
            'identifier' => $identifier,
            'delete' => true
        ];
        
        $result = $reader->setRow($data, $this->admin->id, $backendTask->id);
        
        $this->assertTrue($result);
        
        // 验证 Redis 中的记录是否被删除
        $orderInfo = Redis::get($redisKey);
        $this->assertNull($orderInfo);
    }

    /**
     * @test
     * @group Unit/Services
     * @group StatementRefundReader
     * 测试 setRow 方法 - 订单不存在异常
     */
    public function testSetRowOrderNotFound()
    {
        $reader = new StatementRefundReader();
        
        $identifier = 'test_identifier_' . time();
         // 创建后端任务
         $backendTask = factory(BackendTask::class)->create([
            'user_id' => $this->admin->id,
            'user_type' => AdminUser::class,
            'type' => StatementRefundExcelReader::TYPE,
            'targets' => [
                $identifier => ['status' => BackendTask::STATUS_PROCESSING]
            ]
        ]);
        $redisKey = Helper::REDIS_KEY_PREFIX . "import:financial-transaction:refund:{$backendTask->id}:" . $identifier;
        
        // 设置一个不存在的订单ID
        Redis::set($redisKey, 99999);
        
        $data = [
            'identifier' => $identifier,
            'statements' => [
                ['statement_id' => 'STMT001', 'amount' => 100.00]
            ]
        ];
        
        $this->expectException(LogicException::class);
        $reader->setRow($data, $this->admin->id, $backendTask->id);
        
        // 清理 Redis
        Redis::del($redisKey);
    }

    /**
     * @test
     * @group Unit/Services
     * @group StatementRefundReader
     * 测试 errorDelOrder 方法
     */
    public function testErrorDelOrder()
    {
        $reader = new StatementRefundReader();
        
        // 创建一个订单
        $order = factory(FinancialTransaction::class)->create([
            'user_id' => 1,
            'currency' => 'USD',
            'amount' => 150.75,
            'admin_id' => $this->admin->id,
            'type' => FinancialTransaction::TYPE_REFUND,
            'refund_type' => FinancialTransaction::REFUND_TYPE_STATEMENT
        ]);
        
        $redisKey = 'test_redis_key';
        Redis::set($redisKey, $order->id);
        
        $result = $reader->errorDelOrder($order->id, $redisKey);
        
        $this->assertTrue($result);
        
        // 验证订单是否被删除
        $deletedOrder = FinancialTransaction::withTrashed()->find($order->id);
        $this->assertNotNull($deletedOrder->deleted_at);
        
        // 验证 Redis 记录是否被删除
        $orderInfo = Redis::get($redisKey);
        $this->assertNull($orderInfo);
    }

    /**
     * @test
     * @group Unit/Services
     * @group StatementRefundReader
     * 测试 errorDelOrder 方法 - 无 Redis 记录
     */
    public function testErrorDelOrderWithoutRedisRecord()
    {
        $reader = new StatementRefundReader();
        
        $redisKey = 'non_existent_redis_key';
        
        $result = $reader->errorDelOrder(null, $redisKey);
        
        $this->assertFalse($result);
    }
}
// @codingStandardsIgnoreEnd
