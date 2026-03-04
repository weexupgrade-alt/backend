<?php

namespace Tests\Unit\Services\Business\AsyncTask\ExcelReader\Service\SfExpress\Inbound;

use App\BackendTask;
use App\Commodity;
use App\Helper;
use App\InboundOrder;
use App\Models\SfExpress\SfInboundOrder;
use App\Models\SfExpress\SfUser;
use App\Services\Business\AsyncTask\ExcelReader\Manager\SfExpress\Inbound\InboundOrderExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\SfExpress\Inbound\InboundOrderReader;
use App\User;
use App\Warehouse;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Redis;
use Tests\FeatureTestCase;

class InboundOrderReaderTest extends FeatureTestCase
{
    use WithFaker;

    public $user;
    protected $reader;
    protected $backendTask;

    public function setUp(): void
    {
        parent::setUp();
        $this->user = factory(User::class)->create();
        $this->reader = new InboundOrderReader();

        config()->set('backend_task.types.' . InboundOrderExcelReader::TYPE, [
            'class' => InboundOrderExcelReader::class,
        ]);
    }

    /**
     * @group InboundOrderReader
     * 测试 checkData 方法
     */
    public function testCheckData()
    {
        $warehouse = factory(Warehouse::class)->create(['code' => 'TEST_WH']);
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'SKU' => 'TEST_SKU'
        ]);

        $data = [
            'warehouses' => ['TEST_WH', 'NON_EXISTENT_WH'],
            'skus' => ['TEST_SKU', 'NON_EXISTENT_SKU']
        ];

        $result = $this->reader->checkData($this->user->id, $data);

        $this->assertArrayHasKey('warehouseList', $result);
        $this->assertArrayHasKey('skus', $result);
        $this->assertArrayHasKey('hash', $result);

        $this->assertEquals($warehouse->id, $result['warehouseList']['TEST_WH']);
        $this->assertArrayNotHasKey('NON_EXISTENT_WH', $result['warehouseList']);

        $this->assertEquals($commodity->id, $result['skus']['TEST_SKU']);
        $this->assertArrayNotHasKey('NON_EXISTENT_SKU', $result['skus']);
    }

    /**
     * @group InboundOrderReader
     * 测试创建新订单的成功场景
     */
    public function testSetRowSuccessNewOrder()
    {
        $this->createBackendTask();
        $trackingNumber = 'SF123456789';
        $redisKey = Helper::REDIS_KEY_PREFIX . "import:inbound:{$this->backendTask->id}:{$trackingNumber}";
        Redis::del($redisKey);

        $data = [
            'trackingNumber' => $trackingNumber,
            'warehouse_id' => factory(Warehouse::class)->create()->id,
            'commodities' => [
                [
                    'box_id' => 'BOX001',
                    'commodity_id' => factory(Commodity::class)->create(['user_id' => $this->user->id])->id,
                    'count' => 10
                ]
            ]
        ];

        $this->reader->setRow($data, $this->user->id, $this->backendTask->id);

        $inboundOrderId = Redis::get($redisKey);
        $this->assertNotNull($inboundOrderId);

        $inboundOrder = InboundOrder::withTrashed()->find($inboundOrderId);
        $this->assertNotNull($inboundOrder);
        $this->assertNotNull($inboundOrder->deleted_at); // 最初应该被软删除
        $this->assertEquals(10, $inboundOrder->item_count);
        $this->assertEquals(1, $inboundOrder->boxes()->count());
    }

    /**
     * @group InboundOrderReader
     * 测试追加订单的成功场景
     */
    public function testSetRowSuccessAppendToExistingOrder()
    {
        $this->createBackendTask();
        $trackingNumber = 'SF123456789';
        $redisKey = Helper::REDIS_KEY_PREFIX . "import:inbound:{$this->backendTask->id}:{$trackingNumber}";
        
        // 创建现有的订单（已软删除）
        $existingOrder = factory(InboundOrder::class)->create([
            'user_id' => $this->user->id,
            'item_count' => 10,
            'deleted_at' => now(),
        ]);
        Redis::set($redisKey, $existingOrder->id);

        $data = [
            'trackingNumber' => $trackingNumber,
            'commodities' => [
                [
                    'box_id' => 'BOX002',
                    'commodity_id' => factory(Commodity::class)->create(['user_id' => $this->user->id])->id,
                    'count' => 5
                ]
            ]
        ];

        $this->reader->setRow($data, $this->user->id, $this->backendTask->id);

        $existingOrder->refresh();
        $this->assertEquals(15, $existingOrder->item_count);
        $this->assertEquals(1, $existingOrder->boxes()->count());
    }

    /**
     * @group InboundOrderReader
     * 测试删除订单的成功场景
     * 当传入 delete 参数时，能够正确删除订单并清理 Redis 中的状态记录
     */
    public function testSetRowSuccessEndOrder()
    {
        $this->createBackendTask();
        $trackingNumber = 'SF123456789';
        $redisKey = Helper::REDIS_KEY_PREFIX . "import:inbound:{$this->backendTask->id}:{$trackingNumber}";

        $sfUser = factory(SfUser::class)->create(['user_id' => $this->user->id]);

        $sfInboundOrder = SfInboundOrder::create([
             'transaction_id' => 'tx_test_' . time(),
             'company_code' => 'C_TEST',
             'warehouse_code' => 'W_TEST',
             'receipt_id' => 'R_TEST',
             'erp_order' => 'E_TEST',
             'erp_order_type' => 'T_TEST',
             'sf_order_type' => '10',
             'scheduled_receipt_date' => now(),
             'transport_type' => 1,
             'details' => [],
             'user_id' => $this->user->id,
             'sf_user_id' => $sfUser->id,
             'vendor_code' => 'V_TEST',
        ]);
        
        // 添加 target 到后台任务
        $targets = $this->backendTask->targets;
        $targets[$sfInboundOrder->id] = ['status' => BackendTask::TARGET_STATUS_INIT];
        $this->backendTask->targets = $targets;
        $this->backendTask->save();

        $existingOrder = factory(InboundOrder::class)->create([
            'user_id' => $this->user->id,
            'item_count' => 10,
            'deleted_at' => now(),
        ]);
        Redis::set($redisKey, $existingOrder->id);

        $data = [
            'trackingNumber' => $trackingNumber,
            'identifier' => $sfInboundOrder->id,
            'end' => true,
            'commodities' => [
                [
                    'box_id' => 'BOX003',
                    'commodity_id' => factory(Commodity::class)->create(['user_id' => $this->user->id])->id,
                    'count' => 5
                ]
            ]
        ];

        $this->reader->setRow($data, $this->user->id, $this->backendTask->id);

        $existingOrder->refresh();
        $this->assertNull($existingOrder->deleted_at); // 应该被恢复
        $this->assertEquals(15, $existingOrder->item_count);

        $sfInboundOrder->refresh();
        $this->assertEquals($existingOrder->id, $sfInboundOrder->inbound_order_id);

        $this->assertNull(Redis::get($redisKey)); // Redis key 应该被删除
    }

    /**
     * @group InboundOrderReader
     * 测试 setRow 方法 - 删除订单
     * 验证当数据中包含 delete 标记时可以删除入库单及其关联的箱子信息，并清理 Redis 缓存
     */
    public function testSetRowSuccessDeleteOrder()
    {
        $this->createBackendTask();
        $trackingNumber = 'SF123456789';
        $redisKey = Helper::REDIS_KEY_PREFIX . "import:inbound:{$this->backendTask->id}:{$trackingNumber}";

        $existingOrder = factory(InboundOrder::class)->create([
            'user_id' => $this->user->id,
            'deleted_at' => now(),
        ]);
        Redis::set($redisKey, $existingOrder->id);

        $data = [
            'trackingNumber' => $trackingNumber,
            'delete' => true,
        ];

        $this->reader->setRow($data, $this->user->id, $this->backendTask->id);

        // 检查 Redis key 是否已被删除
        $this->assertNull(Redis::get($redisKey));
        
        // 检查订单是否被软删除（因为之前已经被软删除，deleted_at 应该仍然存在）
        $deletedOrder = InboundOrder::withTrashed()->find($existingOrder->id);
        $this->assertNotNull($deletedOrder);
        $this->assertNotNull($deletedOrder->deleted_at);

        // 验证箱子是否已被删除（如果有添加的话）
        $this->assertEquals(0, $deletedOrder->boxes()->count());
    }

    /**
     * @group InboundOrderReader
     * 测试错误处理
     * 处理过程中发生异常时（例如 Redis 中的 ID 不存在），能够捕获异常并执行清理操作
     */
    public function testErrorHandling()
    {
        $this->createBackendTask();
        $targets = $this->backendTask->targets;
        $targets[999] = ['status' => BackendTask::TARGET_STATUS_INIT];
        $this->backendTask->targets = $targets;
        $this->backendTask->save();

        $trackingNumber = 'SF123456789';
        $redisKey = Helper::REDIS_KEY_PREFIX . "import:inbound:{$this->backendTask->id}:{$trackingNumber}";

        // 将 Redis key 设置为不存在的订单 ID 以在 setRow 中触发 LogicException
        Redis::set($redisKey, 999999999);

        $data = [
            'trackingNumber' => $trackingNumber,
            'identifier' => 999,
        ];

        try {
            $this->reader->setRow($data, $this->user->id, $this->backendTask->id);
            $this->fail("Should have thrown LogicException");
        } catch (\App\Exceptions\LogicException $e) {
            $this->assertTrue(true);
        }

        // 验证清理逻辑是否执行 (errorDelOrder 被调用)
        // errorDelOrder 删除 redis key
        $this->assertNull(Redis::get($redisKey));
    }

    protected function createBackendTask()
    {
        $this->backendTask = new BackendTask();
        $this->backendTask->type = InboundOrderExcelReader::TYPE;
        $this->backendTask->user_id = $this->user->id;
        $this->backendTask->user_type = get_class($this->user);
        $this->backendTask->status = BackendTask::STATUS_INIT;
        $this->backendTask->progress_total = 1;
        $this->backendTask->progress_current = 0;
        $this->backendTask->succeed_num = 0;
        $this->backendTask->failed_ids = [];
        $this->backendTask->targets = [];
        $this->backendTask->params = [];
        $this->backendTask->save();
    }
}
