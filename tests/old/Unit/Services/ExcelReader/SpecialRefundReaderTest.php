<?php

namespace Tests\Unit\Services\ExcelReader;

use App\AdminUser;
use App\BackendTask;
use App\Exceptions\LogicException;
use App\Helper;
use App\InboundOrder;
use App\Models\FinancialTransaction;
use App\Services\Business\AsyncTask\ExcelReader\Service\Host\FinancialTransaction\SpecialRefundReader;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Host\FinancialTransaction\SpecialRefundExcelReader;
use App\Services\Business\BackendTask\BackendTaskService;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Redis;
use Tests\old\FeatureTestCase;
use Tests\Traits\MockData;
use Tests\Traits\SignIn;

// @codingStandardsIgnoreStart
class SpecialRefundReaderTest extends FeatureTestCase
{
    use SignIn;
    use WithFaker;
    use MockData;

    private $admin = null;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $admin = AdminUser::query()->first();
        $this->admin = $admin;
    }

    /**
     * @test
     * @group Unit/Services
     * @group SpecialRefundReader
     * 测试 SpecialRefundReader 的 header 方法
     */
    public function testHeader()
    {
        $reader = new SpecialRefundReader();
        $header = $reader->header();
        
        $this->assertIsArray($header);
        $this->assertArrayHasKey(__('financial-transactions.excel-header.user-id'), $header);
        $this->assertArrayHasKey(__('financial-transactions.excel-header.currency'), $header);
        $this->assertArrayHasKey(__('financial-transactions.excel-header.refund-dimension'), $header);
        $this->assertArrayHasKey(__('financial-transactions.excel-header.refund-warehouse'), $header);
        $this->assertArrayHasKey(__('financial-transactions.excel-header.refund-inbound-order'), $header);
        $this->assertArrayHasKey(__('financial-transactions.excel-header.refund-amount'), $header);
        $this->assertArrayHasKey(__('financial-transactions.excel-header.refund-remark'), $header);
        
        $this->assertEquals('user_id', $header[__('financial-transactions.excel-header.user-id')]);
        $this->assertEquals('currency', $header[__('financial-transactions.excel-header.currency')]);
        $this->assertEquals('refund_dimension', $header[__('financial-transactions.excel-header.refund-dimension')]);
        $this->assertEquals('refund_warehouse', $header[__('financial-transactions.excel-header.refund-warehouse')]);
        $this->assertEquals('refund_inbond_order', $header[__('financial-transactions.excel-header.refund-inbound-order')]);
        $this->assertEquals('amount', $header[__('financial-transactions.excel-header.refund-amount')]);
        $this->assertEquals('remark', $header[__('financial-transactions.excel-header.refund-remark')]);
    }

    /**
     * @test
     * @group Unit/Services
     * @group SpecialRefundReader
     * 测试 newOrder 方法
     */
    public function testNewOrder()
    {
        $reader = new SpecialRefundReader();
        $orderClass = $reader->newOrder();
        
        $this->assertEquals(FinancialTransaction::class, $orderClass);
    }

    /**
     * @test
     * @group Unit/Services
     * @group SpecialRefundReader
     * 测试 checkData 方法 - 用户数据验证
     */
    public function testCheckDataWithUsers()
    {
        $reader = new SpecialRefundReader();
        
        $data = [
            'users' => [
                1,
                2
            ]
        ];
        
        $result = $reader->checkData($this->admin->id, $data);
        
        $this->assertIsArray($result);
        $this->assertArrayHasKey('users', $result);
        $this->assertArrayHasKey('warehouseList', $result);
        $this->assertArrayHasKey('inboundOrderList', $result);
        $this->assertArrayHasKey('hash', $result);
        $this->assertIsString($result['hash']);
    }

    /**
     * @test
     * @group Unit/Services
     * @group SpecialRefundReader
     * 测试 checkData 方法 - 空用户数据
     */
    public function testCheckDataWithEmptyUsers()
    {
        $reader = new SpecialRefundReader();
        
        $data = [
            'users' => []
        ];
        
        $result = $reader->checkData($this->admin->id, $data);
        
        $this->assertIsArray($result);
        $this->assertArrayHasKey('users', $result);
        $this->assertArrayHasKey('warehouseList', $result);
        $this->assertArrayHasKey('inboundOrderList', $result);
        $this->assertArrayHasKey('hash', $result);
        $this->assertEmpty($result['users']);
    }

    /**
     * @test
     * @group Unit/Services
     * @group SpecialRefundReader
     * 测试 checkData 方法 - 仓库数据验证
     */
    public function testCheckDataWithWarehouses()
    {
        $reader = new SpecialRefundReader();
        
        // 创建测试仓库
        $warehouse1 = factory(Warehouse::class)->create(['code' => 'WH001']);
        $warehouse2 = factory(Warehouse::class)->create(['code' => 'WH002']);
        
        $data = [
            'users' => [],
            'warehouses' => ['WH001', 'WH002']
        ];
        
        $result = $reader->checkData($this->admin->id, $data);
        
        $this->assertIsArray($result);
        $this->assertArrayHasKey('warehouseList', $result);
        $this->assertIsArray($result['warehouseList']);
        $this->assertArrayHasKey('WH001', $result['warehouseList']);
        $this->assertArrayHasKey('WH002', $result['warehouseList']);
        $this->assertEquals($warehouse1->id, $result['warehouseList']['WH001']);
        $this->assertEquals($warehouse2->id, $result['warehouseList']['WH002']);
    }

    /**
     * @test
     * @group Unit/Services
     * @group SpecialRefundReader
     * 测试 checkData 方法 - 空仓库数据
     */
    public function testCheckDataWithEmptyWarehouses()
    {
        $reader = new SpecialRefundReader();
        
        $data = [
            'users' => [],
            'warehouses' => []
        ];
        
        $result = $reader->checkData($this->admin->id, $data);
        
        $this->assertIsArray($result);
        $this->assertArrayHasKey('warehouseList', $result);
        $this->assertEmpty($result['warehouseList']);
    }

    /**
     * @test
     * @group Unit/Services
     * @group SpecialRefundReader
     * 测试 checkData 方法 - 入库单数据验证
     */
    public function testCheckDataWithInboundOrders()
    {
        $reader = new SpecialRefundReader();
        
        // 创建测试入库单 - entryId会自动生成，我们需要先创建再获取
        $inbound1 = factory(InboundOrder::class)->create();
        $inbound2 = factory(InboundOrder::class)->create();
        
        $data = [
            'users' => [],
            'inbounds' => [$inbound1->entryId, $inbound2->entryId]
        ];
        
        $result = $reader->checkData($this->admin->id, $data);
        
        $this->assertIsArray($result);
        $this->assertArrayHasKey('inboundOrderList', $result);
        $this->assertIsArray($result['inboundOrderList']);
        $this->assertArrayHasKey($inbound1->entryId, $result['inboundOrderList']);
        $this->assertArrayHasKey($inbound2->entryId, $result['inboundOrderList']);
        $this->assertEquals($inbound1->id, $result['inboundOrderList'][$inbound1->entryId]);
        $this->assertEquals($inbound2->id, $result['inboundOrderList'][$inbound2->entryId]);
    }

    /**
     * @test
     * @group Unit/Services
     * @group SpecialRefundReader
     * 测试 checkData 方法 - 空入库单数据
     */
    public function testCheckDataWithEmptyInboundOrders()
    {
        $reader = new SpecialRefundReader();
        
        $data = [
            'users' => [],
            'inbounds' => []
        ];
        
        $result = $reader->checkData($this->admin->id, $data);
        
        $this->assertIsArray($result);
        $this->assertArrayHasKey('inboundOrderList', $result);
        $this->assertEmpty($result['inboundOrderList']);
    }

    /**
     * @test
     * @group Unit/Services
     * @group SpecialRefundReader
     * 测试 checkData 方法 - 完整数据验证
     */
    public function testCheckDataWithAllData()
    {
        $reader = new SpecialRefundReader();
        
        // 创建测试数据
        $warehouse = factory(Warehouse::class)->create(['code' => 'WH001']);
        $inbound = factory(InboundOrder::class)->create();
        
        $data = [
            'users' => [1, 2],
            'warehouses' => ['WH001'],
            'inbounds' => [$inbound->entryId]
        ];
        
        $result = $reader->checkData($this->admin->id, $data);
        
        $this->assertIsArray($result);
        $this->assertArrayHasKey('users', $result);
        $this->assertArrayHasKey('warehouseList', $result);
        $this->assertArrayHasKey('inboundOrderList', $result);
        $this->assertArrayHasKey('hash', $result);
        
        $this->assertCount(1, $result['warehouseList']);
        $this->assertCount(1, $result['inboundOrderList']);
        $this->assertEquals($warehouse->id, $result['warehouseList']['WH001']);
        $this->assertEquals($inbound->id, $result['inboundOrderList'][$inbound->entryId]);
    }

    /**
     * @test
     * @group Unit/Services
     * @group SpecialRefundReader
     * 测试 setRow 方法 - 创建新订单
     */
    public function testSetRowCreateNewOrder()
    {
        $reader = new SpecialRefundReader();
        
        // 创建后端任务
        $backendTask = factory(BackendTask::class)->create([
            'user_id' => $this->admin->id,
            'user_type' => AdminUser::class,
            'type' => SpecialRefundExcelReader::TYPE
        ]);
        
        $data = [
            'identifier' => 'test_identifier_' . time(),
            'user_id' => 1,
            'currency' => 'USD',
            'amount' => 200.25,
            'remark' => '特殊返款测试'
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
        $this->assertEquals($data['remark'], $order->remark);
        $this->assertEquals(FinancialTransaction::REFUND_TYPE_SPECIAL, $order->refund_type);
        $this->assertEquals(FinancialTransaction::TYPE_REFUND, $order->type);
        $this->assertNotNull($order->deleted_at); // 应该是软删除状态
        
        // 清理 Redis
        Redis::del($redisKey);
    }

    /**
     * @test
     * @group Unit/Services
     * @group SpecialRefundReader
     * 测试 setRow 方法 - 更新现有订单
     */
    public function testSetRowUpdateExistingOrder()
    {
        $reader = new SpecialRefundReader();
        
        // 创建后端任务
        $backendTask = factory(BackendTask::class)->create([
            'user_id' => $this->admin->id,
            'user_type' => AdminUser::class,
            'type' => SpecialRefundExcelReader::TYPE
        ]);
        
        // 先创建一个订单
        $identifier = 'test_identifier_' . time();
        $redisKey = Helper::REDIS_KEY_PREFIX . "import:financial-transaction:refund:{$backendTask->id}:" . $identifier;
        
        $order = factory(FinancialTransaction::class)->create([
            'user_id' => 1,
            'currency' => 'USD',
            'amount' => 200.25,
            'admin_id' => $this->admin->id,
            'type' => FinancialTransaction::TYPE_REFUND,
            'refund_type' => FinancialTransaction::REFUND_TYPE_SPECIAL,
            'remark' => '原始备注',
            'deleted_at' => now()
        ]);
        
        Redis::set($redisKey, $order->id);
        
        $data = [
            'identifier' => $identifier
        ];
        
        $result = $reader->setRow($data, $this->admin->id, $backendTask->id);
        
        $this->assertTrue($result);
        
        // 验证订单仍然存在
        $order->refresh();
        $this->assertNotNull($order);
        
        // 清理 Redis
        Redis::del($redisKey);
    }

    /**
     * @test
     * @group Unit/Services
     * @group SpecialRefundReader
     * 测试 setRow 方法 - 完成订单
     */
    public function testSetRowFinishOrder()
    {
        $reader = new SpecialRefundReader();
        
        // 先创建一个订单
        $identifier = 'test_identifier_' . time();
        $backendTask = factory(BackendTask::class)->create([
            'user_id' => $this->admin->id,
            'user_type' => AdminUser::class,
            'type' => SpecialRefundExcelReader::TYPE,
            'targets' => [
                $identifier => ['status' => BackendTask::STATUS_PROCESSING]
            ]
        ]);
        $redisKey = Helper::REDIS_KEY_PREFIX . "import:financial-transaction:refund:{$backendTask->id}:" . $identifier;
        
        $order = factory(FinancialTransaction::class)->create([
            'user_id' => 1,
            'currency' => 'USD',
            'amount' => 200.25,
            'admin_id' => $this->admin->id,
            'type' => FinancialTransaction::TYPE_REFUND,
            'refund_type' => FinancialTransaction::REFUND_TYPE_SPECIAL,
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
     * @group SpecialRefundReader
     * 测试 setRow 方法 - 删除订单
     */
    public function testSetRowDeleteOrder()
    {
        $reader = new SpecialRefundReader();
        
        // 创建后端任务
        $backendTask = factory(BackendTask::class)->create([
            'user_id' => $this->admin->id,
            'user_type' => AdminUser::class,
            'type' => SpecialRefundExcelReader::TYPE
        ]);
        
        // 先创建一个订单
        $identifier = 'test_identifier_' . time();
        $redisKey = Helper::REDIS_KEY_PREFIX . "import:financial-transaction:refund:{$backendTask->id}:" . $identifier;
        
        $order = factory(FinancialTransaction::class)->create([
            'user_id' => 1,
            'currency' => 'USD',
            'amount' => 200.25,
            'admin_id' => $this->admin->id,
            'type' => FinancialTransaction::TYPE_REFUND,
            'refund_type' => FinancialTransaction::REFUND_TYPE_SPECIAL,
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
     * @group SpecialRefundReader
     * 测试 setRow 方法 - 订单不存在异常
     */
    public function testSetRowOrderNotFound()
    {
        $reader = new SpecialRefundReader();
        
        
        
        $identifier = 'test_identifier_' . time();
        // 创建后端任务
        $backendTask = factory(BackendTask::class)->create([
            'user_id' => $this->admin->id,
            'user_type' => AdminUser::class,
            'type' => SpecialRefundExcelReader::TYPE,
            'targets' => [
                $identifier => ['status' => BackendTask::STATUS_PROCESSING]
            ]
        ]);
        $redisKey = Helper::REDIS_KEY_PREFIX . "import:financial-transaction:refund:{$backendTask->id}:" . $identifier;
        
        // 设置一个不存在的订单ID
        Redis::set($redisKey, 99999);
        
        $data = [
            'identifier' => $identifier
        ];
        
        $this->expectException(LogicException::class);
        $reader->setRow($data, $this->admin->id, $backendTask->id);
        
        // 清理 Redis
        Redis::del($redisKey);
    }

    /**
     * @test
     * @group Unit/Services
     * @group SpecialRefundReader
     * 测试 setRow 方法 - 金额精度处理
     */
    public function testSetRowAmountPrecision()
    {
        $reader = new SpecialRefundReader();
        
        // 创建后端任务
        $backendTask = factory(BackendTask::class)->create([
            'user_id' => $this->admin->id,
            'user_type' => AdminUser::class,
            'type' => SpecialRefundExcelReader::TYPE
        ]);
        
        $data = [
            'identifier' => 'test_identifier_' . time(),
            'user_id' => 1,
            'currency' => 'USD',
            'amount' => 200.256789, // 测试精度处理
            'remark' => '精度测试'
        ];
        
        $result = $reader->setRow($data, $this->admin->id, $backendTask->id);
        
        $this->assertTrue($result);
        
        // 验证 Redis 中是否存储了订单信息
        $redisKey = Helper::REDIS_KEY_PREFIX . "import:financial-transaction:refund:{$backendTask->id}:" . $data['identifier'];
        $orderInfo = Redis::get($redisKey);
        $this->assertNotNull($orderInfo);
        
        // 验证数据库中金额是否正确处理精度
        $order = FinancialTransaction::withTrashed()->find($orderInfo);
        $this->assertNotNull($order);
        $this->assertEquals(200.26, $order->amount); // 应该四舍五入到2位小数
        
        // 清理 Redis
        Redis::del($redisKey);
    }

    /**
     * @test
     * @group Unit/Services
     * @group SpecialRefundReader
     * 测试 errorDelOrder 方法
     */
    public function testErrorDelOrder()
    {
        $reader = new SpecialRefundReader();
        
        // 创建一个订单
        $order = factory(FinancialTransaction::class)->create([
            'user_id' => 1,
            'currency' => 'USD',
            'amount' => 200.25,
            'admin_id' => $this->admin->id,
            'type' => FinancialTransaction::TYPE_REFUND,
            'refund_type' => FinancialTransaction::REFUND_TYPE_SPECIAL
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
     * @group SpecialRefundReader
     * 测试 errorDelOrder 方法 - 无 Redis 记录
     */
    public function testErrorDelOrderWithoutRedisRecord()
    {
        $reader = new SpecialRefundReader();
        
        $redisKey = 'non_existent_redis_key';
        
        $result = $reader->errorDelOrder(null, $redisKey);
        
        $this->assertFalse($result);
    }

    /**
     * @test
     * @group Unit/Services
     * @group SpecialRefundReader
     * 测试 errorDelOrder 方法 - 订单不存在
     */
    public function testErrorDelOrderWithNonExistentOrder()
    {
        $reader = new SpecialRefundReader();
        
        $redisKey = 'test_redis_key';
        $nonExistentOrderId = 99999;
        Redis::set($redisKey, $nonExistentOrderId);
        
        $result = $reader->errorDelOrder($nonExistentOrderId, $redisKey);
        
        $this->assertTrue($result);
        
        // 验证 Redis 记录是否被删除
        $orderInfo = Redis::get($redisKey);
        $this->assertNull($orderInfo);
    }
}
// @codingStandardsIgnoreEnd
