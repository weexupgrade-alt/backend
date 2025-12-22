<?php

namespace Tests\Unit\Services\ExcelReader;

use App\AdminUser;
use App\BackendTask;
use App\Exceptions\LogicException;
use App\Helper;
use App\Models\FinancialTransaction;
use App\Services\Business\AsyncTask\ExcelReader\Service\Host\FinancialTransaction\SurchargeReader;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Host\FinancialTransaction\SurchargeExcelReader;
use App\Services\Business\BackendTask\BackendTaskService;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Redis;
use Tests\UnitTestCase;
use Tests\Traits\MockData;
use Tests\Traits\SignIn;

// @codingStandardsIgnoreStart
class SurchargeReaderTest extends UnitTestCase
{
    use SignIn;
    use WithFaker;
    use MockData;

    private $admin = null;

    public function setUp(): void
    {
        parent::setUp();
        $this->mockUserPanel([]);

        $admin = AdminUser::query()->first();
        $this->admin = $admin;
    }

    /**
     * @test
     * @group Unit/Services
     * @group SurchargeReader
     * 测试 SurchargeReader 的 header 方法
     */
    public function testHeader()
    {
        $reader = new SurchargeReader();
        $header = $reader->header();
        
        $this->assertIsArray($header);
        $this->assertArrayHasKey(__('financial-transactions.excel-header.user-id'), $header);
        $this->assertArrayHasKey(__('financial-transactions.excel-header.currency'), $header);
        $this->assertArrayHasKey(__('financial-transactions.excel-header.surcharge-amount'), $header);
        $this->assertArrayHasKey(__('financial-transactions.excel-header.surcharge-charge-item'), $header);
        
        $this->assertEquals('user_id', $header[__('financial-transactions.excel-header.user-id')]);
        $this->assertEquals('currency', $header[__('financial-transactions.excel-header.currency')]);
        $this->assertEquals('amount', $header[__('financial-transactions.excel-header.surcharge-amount')]);
        $this->assertEquals('charge_item', $header[__('financial-transactions.excel-header.surcharge-charge-item')]);
    }

    /**
     * @test
     * @group Unit/Services
     * @group SurchargeReader
     * 测试 newOrder 方法
     */
    public function testNewOrder()
    {
        $reader = new SurchargeReader();
        $orderClass = $reader->newOrder();
        
        $this->assertEquals(FinancialTransaction::class, $orderClass);
    }

    /**
     * @test
     * @group Unit/Services
     * @group SurchargeReader
     * 测试 checkData 方法 - 用户数据验证
     */
    public function testCheckDataWithUsers()
    {
        $reader = new SurchargeReader();
        
        $data = [
            'users' => [
                1,
                2
            ],
            'charge_items' => []
        ];
        
        $result = $reader->checkData($this->admin->id, $data);
        
        $this->assertIsArray($result);
        $this->assertArrayHasKey('users', $result);
        $this->assertArrayHasKey('charge_items', $result);
        $this->assertArrayHasKey('hash', $result);
        $this->assertIsString($result['hash']);
    }

    /**
     * @test
     * @group Unit/Services
     * @group SurchargeReader
     * 测试 checkData 方法 - 费用项目验证
     */
    public function testCheckDataWithChargeItems()
    {
        $reader = new SurchargeReader();
        
        $data = [
            'users' => [],
            'charge_items' => ['出库单-运费']
        ];
        
        $result = $reader->checkData($this->admin->id, $data);
        
        $this->assertIsArray($result);
        $this->assertArrayHasKey('users', $result);
        $this->assertArrayHasKey('charge_items', $result);
        $this->assertNotEmpty($result['charge_items']);
        $this->assertArrayHasKey('hash', $result);
    }

    /**
     * @test
     * @group Unit/Services
     * @group SurchargeReader
     * 测试 checkData 方法 - 费用项目验证
     */
    public function testCheckDataWithCustomChargeItems()
    {
        $reader = new SurchargeReader();

        $data = [
            'users' => [],
            'charge_items' => ['自定义计算方法-测试']
        ];

        $result = $reader->checkData($this->admin->id, $data);
        $this->assertIsArray($result);
        $this->assertArrayHasKey('users', $result);
        $this->assertArrayHasKey('charge_items', $result);
        $this->assertNotEmpty($result['charge_items']);
        $this->assertArrayHasKey('hash', $result);
    }

    /**
     * @test
     * @group Unit/Services
     * @group SurchargeReader
     * 测试 checkData 方法 - 费用项目验证
     */
    public function testCheckDataWithWrongChargeItems()
    {
        $reader = new SurchargeReader();

        $data = [
            'users' => [],
            'charge_items' => ['出库单-测试费']
        ];

        $result = $reader->checkData($this->admin->id, $data);

        $this->assertIsArray($result);
        $this->assertArrayHasKey('users', $result);
        $this->assertEmpty($result['charge_items']);
        $this->assertArrayHasKey('hash', $result);
    }

    /**
     * @test
     * @group Unit/Services
     * @group SurchargeReader
     * 测试 setRow 方法 - 创建新订单
     */
    public function testSetRowCreateNewOrder()
    {
        $reader = new SurchargeReader();
        
        // 创建后端任务
        $backendTask = factory(BackendTask::class)->create([
            'user_id' => $this->admin->id,
            'user_type' => AdminUser::class,
            'type' => SurchargeExcelReader::TYPE
        ]);
        
        $data = [
            'identifier' => 'test_identifier_' . time(),
            'user_id' => 1,
            'currency' => 'USD',
            'total_amount' => 100.50,
            'amount' => 100.50,
            'type' => FinancialTransaction::TYPE_SURCHARGE,
            'admin_id' => $this->admin->id,
            'charge_items' => [
                ['name' => '测试费用', 'amount' => 100.50]
            ]
        ];
        
        $result = $reader->setRow($data, $this->admin->id, $backendTask->id);
        
        $this->assertTrue($result);
        
        // 验证 Redis 中是否存储了订单信息
        $redisKey = Helper::REDIS_KEY_PREFIX . "import:financial-transaction:surcharge:{$backendTask->id}:" . $data['identifier'];
        $orderInfo = Redis::get($redisKey);
        $this->assertNotNull($orderInfo);
        
        // 验证数据库中是否创建了订单
        $order = FinancialTransaction::withTrashed()->find($orderInfo);
        $this->assertNotNull($order);
        $this->assertEquals($data['user_id'], $order->user_id);
        $this->assertEquals($data['currency'], $order->currency);
        $this->assertEquals($data['amount'], $order->amount);
        $this->assertNotNull($order->deleted_at); // 应该是软删除状态
        
        // 清理 Redis
        Redis::del($redisKey);
    }

    /**
     * @test
     * @group Unit/Services
     * @group SurchargeReader
     * 测试 setRow 方法 - 更新现有订单
     */
    public function testSetRowUpdateExistingOrder()
    {
        $reader = new SurchargeReader();
        
        // 创建后端任务
        $backendTask = factory(BackendTask::class)->create([
            'user_id' => $this->admin->id,
            'user_type' => AdminUser::class,
            'type' => SurchargeExcelReader::TYPE
        ]);
        
        // 先创建一个订单
        $identifier = 'test_identifier_' . time();
        $redisKey = Helper::REDIS_KEY_PREFIX . "import:financial-transaction:surcharge:{$backendTask->id}:" . $identifier;
        
        $order = factory(FinancialTransaction::class)->create([
            'user_id' => 1,
            'currency' => 'USD',
            'amount' => 100.50,
            'admin_id' => $this->admin->id,
            'deleted_at' => now()
        ]);
        
        Redis::set($redisKey, $order->id);
        
        $data = [
            'identifier' => $identifier,
            'charge_items' => [
                ['name' => '更新费用', 'amount' => 200.00]
            ]
        ];
        
        $result = $reader->setRow($data, $this->admin->id, $backendTask->id);
        
        $this->assertTrue($result);
        
        // 验证订单是否被更新
        $order->refresh();
        $this->assertNotNull($order->charge_items);
        
        // 清理 Redis
        Redis::del($redisKey);
    }

    /**
     * @test
     * @group Unit/Services
     * @group SurchargeReader
     * 测试 setRow 方法 - 完成订单
     */
    public function testSetRowFinishOrder()
    {
        $reader = new SurchargeReader();
        

        
        // 先创建一个订单
        $identifier = 'test_identifier_' . time();
        // 创建后端任务
        $backendTask = factory(BackendTask::class)->create([
            'user_id' => $this->admin->id,
            'user_type' => AdminUser::class,
            'type' => SurchargeExcelReader::TYPE,
            'targets' => [
                $identifier => ['status' => BackendTask::STATUS_PROCESSING]
            ]
        ]);
        $redisKey = Helper::REDIS_KEY_PREFIX . "import:financial-transaction:surcharge:{$backendTask->id}:" . $identifier;
        
        $order = factory(FinancialTransaction::class)->create([
            'user_id' => 1,
            'currency' => 'USD',
            'amount' => 100.50,
            'admin_id' => $this->admin->id,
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
     * @group SurchargeReader
     * 测试 setRow 方法 - 删除订单
     */
    public function testSetRowDeleteOrder()
    {
        $reader = new SurchargeReader();
        
        // 创建后端任务
        $backendTask = factory(BackendTask::class)->create([
            'user_id' => $this->admin->id,
            'user_type' => AdminUser::class,
            'type' => SurchargeExcelReader::TYPE
        ]);
        
        // 先创建一个订单
        $identifier = 'test_identifier_' . time();
        $redisKey = Helper::REDIS_KEY_PREFIX . "import:financial-transaction:surcharge:{$backendTask->id}:" . $identifier;
        
        $order = factory(FinancialTransaction::class)->create([
            'user_id' => 1,
            'currency' => 'USD',
            'amount' => 100.50,
            'admin_id' => $this->admin->id,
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
     * @group SurchargeReader
     * 测试 errorDelOrder 方法
     */
    public function testErrorDelOrder()
    {
        $reader = new SurchargeReader();
        
        // 创建一个订单
        $order = factory(FinancialTransaction::class)->create([
            'user_id' => 1,
            'currency' => 'USD',
            'amount' => 100.50,
            'admin_id' => $this->admin->id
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
     * @group SurchargeReader
     * 测试 errorDelOrder 方法 - 无 Redis 记录
     */
    public function testErrorDelOrderWithoutRedisRecord()
    {
        $reader = new SurchargeReader();
        
        $redisKey = 'non_existent_redis_key';
        
        $result = $reader->errorDelOrder(null, $redisKey);
        
        $this->assertFalse($result);
    }
}
// @codingStandardsIgnoreEnd
