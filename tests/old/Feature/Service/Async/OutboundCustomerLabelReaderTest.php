<?php

namespace Tests\Feature\Service\Async;

use App\BackendTask;
use App\Commodity;
use App\Console\Commands\Sys\AsyncTask\BackendTaskImportDel;
use App\Helper;
use App\OrderItem;
use App\OutboundOrder;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Outbound\OutboundOrderCustomerLabelExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\Client\Outbound\OutboundOrderCustomerLabelReader;
use App\User;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Queue\Queue;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Redis;
use Tests\old\FeatureTestCase;

// @codingStandardsIgnoreStart
class OutboundCustomerLabelReaderTest extends FeatureTestCase
{
    use DatabaseTransactions;

    protected int $userId;

    protected $reader;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $userInfo = User::where(['id' => 80000])->first();
        $this->userId = $userInfo->id;
        $this->reader = new OutboundOrderCustomerLabelReader();
        $this->signIn($userInfo);
    }

    /**
     * 测试导入平台自提上传成功场景
     * @group v2excel
     */
    public function testSuccess()
    {
        // 创建异步任务
        $createBackendTask = $this->reader->pushProcess(
            OutboundOrderCustomerLabelExcelReader::class,
            '',
            ['2']
        );

        // 获取一个仓库代码
        $warehouse = Warehouse::query()->first();

        // 创建一个产品
        $commodity = factory(Commodity::class)->create(
            [
                'user_id' => $this->userId,
                'weight' => 1,
                'length' => 1,
                'width' => 1,
                'height' => 1
            ]
        );$commodity2 = factory(Commodity::class)->create(
            [
                'user_id' => $this->userId,
                'weight' => 1,
                'length' => 1,
                'width' => 1,
                'height' => 1
            ]
        );

        $tracking_no = $this->faker->randomNumber(8);
        // 准备数据
        $data = [
            [
                'tracking_no'          => $tracking_no,
                'warehouse_id'         => $warehouse->id,
                'package_type'         => 'custom',
                'barCode'              => $commodity->barCode,
                'count'                => 1,
                'reference_1'          => $this->faker->randomNumber(8),
                'identifier'           => 2,
                'commodities'          => [
                    [
                        'barCode' => $commodity->barCode,
                        'count'   => 1,
                        'commodity_id' => $commodity->id,
                    ]
                ]
            ],
            [
                'tracking_no'          => $tracking_no,
                'identifier'           => 2,
                'commodities'          => [
                    [
                        'barCode' => $commodity2->barCode,
                        'count'   => 1,
                        'commodity_id' => $commodity2->id,
                    ]
                ],
                'end' => true,
            ]
        ];

        foreach ($data as $item) {
            // 异步导入插入数据库方法
            $result = $this->reader->setRow($item, $this->userId, $createBackendTask['id']);
            // 断言成功
            $this->assertTrue($result);
        }

        // 查询数据库任务是否成功
        $backendTask = BackendTask::query()->find($createBackendTask['id']);
        $this->assertEquals(BackendTask::STATUS_ENDED, $backendTask->status);
        // 查询数据库订单是否成功
        $order = OutboundOrder::query()->latest()->first();
        $this->assertEquals($warehouse->id, $order->warehouse_id);
        $this->assertEquals($this->userId, $order->user_id);
        $this->assertEquals(OutboundOrder::PACKAGE_TYPE_CUSTOM, $order->package_type);
        $this->assertEquals(OutboundOrder::TYPE_CUSTOMER_LABEL, $order->order_type);
        // 查询数据库订单发货是否成功
        $this->assertEquals($data[0]['reference_1'], $order->reference_1);
        // 查询数据库订单发货箱子是否成功
        $this->assertEquals($data[0]['tracking_no'], $order->tracking_no);
        $this->assertEquals(OutboundOrder::PACKAGE_TYPE_CUSTOM, $order->package_type);
    }

    /**
     * @return void
     * test 兜底脚本清理脏数据
     * @group v2excel2211
     */
    public function testItDeletesDirtyDataAndClearsRedis()
    {
        // 创建任务
        $task = factory(BackendTask::class)->create([
            'type' => OutboundOrderCustomerLabelExcelReader::TYPE,
            'status' => BackendTask::STATUS_ENDED,
        ]);

        $order = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_CUSTOMER_LABEL
        ]);
        $commodity = factory(Commodity::class)->create([
            'user_id' => $order->user_id,
        ]);
        factory(OrderItem::class)->create([
            'orderable_id' => $order['id'],
            'orderable_type' => OutboundOrder::class,
            'commodity_id' => $commodity['id'],
            'count' => 1,
        ]);


        // 写入 Redis key
        $redisKey = Helper::REDIS_KEY_PREFIX . "import:outbound-customer-label:{$task->id}:" . $order->id;
        Redis::set($redisKey, $order->id);
        // 执行命令
        $command = new BackendTaskImportDel();
        $command->handle(); // 直接执行 handle 方法

        // 断言已被软删
        $this->assertSoftDeleted('outbound_orders', ['id' => $order->id]);
        $this->assertSoftDeleted('order_items', ['orderable_id' => $order->id]);

        // 断言 Redis key 已被删除
        $this->assertNull(Redis::get($redisKey));
    }
}
// @codingStandardsIgnoreEnd
