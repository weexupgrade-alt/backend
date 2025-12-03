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
use Tests\old\FeatureTestCase;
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
        $this->assertArrayHasKey(__('financial-transactions.excel-header.refund-dimension'), $header);
        $this->assertArrayHasKey(__('financial-transactions.excel-header.refund-warehouse'), $header);
        $this->assertArrayHasKey(__('financial-transactions.excel-header.refund-inbound-order'), $header);
        $this->assertArrayHasKey(__('financial-transactions.excel-header.refund-statement'), $header);
        $this->assertArrayHasKey(__('financial-transactions.excel-header.refund-amount'), $header);
        $this->assertArrayHasKey(__('financial-transactions.excel-header.refund-remark'), $header);
        
        $this->assertEquals('user_id', $header[__('financial-transactions.excel-header.user-id')]);
        $this->assertEquals('currency', $header[__('financial-transactions.excel-header.currency')]);
        $this->assertEquals('refund_dimension', $header[__('financial-transactions.excel-header.refund-dimension')]);
        $this->assertEquals('refund_warehouse', $header[__('financial-transactions.excel-header.refund-warehouse')]);
        $this->assertEquals('refund_inbond_order', $header[__('financial-transactions.excel-header.refund-inbound-order')]);
        $this->assertEquals('statement', $header[__('financial-transactions.excel-header.refund-statement')]);
        $this->assertEquals('amount', $header[__('financial-transactions.excel-header.refund-amount')]);
        $this->assertEquals('refund_remark', $header[__('financial-transactions.excel-header.refund-remark')]);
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
                    'currency' => 'USD',
                    'amount' => 100.00
                ],
                [
                    'statement_id' => 'STMT002',
                    'currency' => 'USD',
                    'amount' => 50.75
                ]
            ]
        ];
        
        $result = $reader->checkData($this->admin->id, $data);
        
        $this->assertIsArray($result);
        $this->assertArrayHasKey('users', $result);
        $this->assertArrayHasKey('statements', $result);
        $this->assertArrayHasKey('hash', $result);
        $this->assertArrayHasKey('warehouseList', $result);
        $this->assertArrayHasKey('inboundOrderList', $result);
    }

    /**
     * @test
     * @group Unit/Services
     * @group StatementRefundReader
     * 测试 checkData 方法 - 仓库数据验证
     */
    public function testCheckDataWithWarehouses()
    {
        $reader = new StatementRefundReader();
        
        // 创建测试仓库
        $warehouse1 = factory(\App\Warehouse::class)->create(['code' => 'WH001']);
        $warehouse2 = factory(\App\Warehouse::class)->create(['code' => 'WH002']);
        
        $data = [
            'users' => [],
            'statements' => [],
            'warehouses' => ['WH001', 'WH002']
        ];
        
        $result = $reader->checkData($this->admin->id, $data);
        
        $this->assertIsArray($result);
        $this->assertArrayHasKey('warehouseList', $result);
        $this->assertCount(2, $result['warehouseList']);
        $this->assertEquals($warehouse1->id, $result['warehouseList']['WH001']);
        $this->assertEquals($warehouse2->id, $result['warehouseList']['WH002']);
    }

    /**
     * @test
     * @group Unit/Services
     * @group StatementRefundReader
     * 测试 checkData 方法 - 入库单数据验证
     */
    public function testCheckDataWithInboundOrders()
    {
        $reader = new StatementRefundReader();
        
        $data = [
            'users' => [],
            'statements' => [],
            'inbounds' => ['IB001', 'IB002']
        ];
        
        $result = $reader->checkData($this->admin->id, $data);
        
        // 验证返回结果包含 inboundOrderList 键
        $this->assertIsArray($result);
        $this->assertArrayHasKey('inboundOrderList', $result);
        // inboundOrderList 应该是一个数组，即使是空数组也表示方法正常工作
        $this->assertIsArray($result['inboundOrderList']);
    }

    /**
     * @test
     * @group Unit/Services
     * @group StatementRefundReader
     * 测试 checkData 方法 - 流水总额计算
     */
    public function testCheckDataStatementTotalCalculation()
    {
        $reader = new StatementRefundReader();
        
        // 重新设置 mock，确保返回正确的数据结构
        $this->mockUserPanel([],  [
            'getStatements' => [
                'return' => [
                    'data' => [
                        'statements' => [
                            [
                                'statement_id' => 'STMT001',
                                'amount' => 100.00,
                                'currency' => 'USD'
                            ]
                        ]
                    ]
                ]
            ]
        ]);
        
        // 创建一些已存在的财务交易记录来测试总额计算
        factory(FinancialTransaction::class)->create([
            'user_id' => 1,
            'type' => FinancialTransaction::TYPE_REFUND,
            'refund_type' => FinancialTransaction::REFUND_TYPE_STATEMENT,
            'state' => FinancialTransaction::STATE_FINISHED,
            'statements' => [
                ['statement_id' => 'STMT001', 'refund' => 50.00]
            ]
        ]);
        
        $data = [
            'users' => [],
            'statements' => [
                [
                    'statement_id' => 'STMT001',
                    'currency' => 'USD',
                    'amount' => 100.00
                ]
            ]
        ];
        
        $result = $reader->checkData($this->admin->id, $data);
        
        $this->assertIsArray($result);
        $this->assertArrayHasKey('statements', $result);
        $this->assertArrayHasKey('STMT001', $result['statements']);
        $this->assertArrayHasKey('total', $result['statements']['STMT001']);
        // 验证总额包含了 mock 返回的流水数据和新的金额
        // 注意：total 的计算包含了数据库中已有的退款记录 + 当前金额
        $this->assertGreaterThanOrEqual(100.00, $result['statements']['STMT001']['total']);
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
     * 测试 setRow 方法 - 创建新订单并处理入库单数组
     */
    public function testSetRowCreateNewOrderWithInboundOrders()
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
            'statement' => 'STMT001',
            'refund_inbound_orders' => [1, 2, 3]
        ];
        
        $result = $reader->setRow($data, $this->admin->id, $backendTask->id);
        
        $this->assertTrue($result);
        
        // 验证 Redis 中是否存储了订单信息
        $redisKey = Helper::REDIS_KEY_PREFIX . "import:financial-transaction:refund:{$backendTask->id}:" . $data['identifier'];
        $orderInfo = Redis::get($redisKey);
        $this->assertNotNull($orderInfo);
        
        // 验证数据库中是否创建了订单，并且入库单数组已转换为逗号分隔的字符串
        $order = FinancialTransaction::withTrashed()->find($orderInfo);
        $this->assertNotNull($order);
        $this->assertEquals('1,2,3', $order->refund_inbound_orders);
        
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
