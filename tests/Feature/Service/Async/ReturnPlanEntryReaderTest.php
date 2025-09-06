<?php

namespace Tests\Feature\Service\Async;

use App\BackendTask;
use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryBox;
use App\ReturnPlanEntryBoxItem;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Inbound\InboundOrderExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Return\ReturnPlanEntryExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\Client\Return\ReturnPlanEntryReader;
use App\User;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Redis;
use Tests\FeatureTestCase;

// @codingStandardsIgnoreStart
class ReturnPlanEntryReaderTest extends FeatureTestCase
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
        $this->reader = new ReturnPlanEntryReader();
        $this->signIn($userInfo);
    }

    /**
     * 测试导入退仓成功场景
     * @group v2excel
     */
    public function testSuccess()
    {
        // 创建异步任务
        $createBackendTask = $this->reader->pushProcess(
            ReturnPlanEntryExcelReader::class,
            '',
            ['6']
        );

        // 获取一个仓库代码
        $warehouse = Warehouse::query()->first();

        // 创建一个产品
        $commodity = factory(Commodity::class)->create(
            ['user_id' => $this->userId]
        );
        $commodity2 = factory(Commodity::class)->create(
            ['user_id' => $this->userId]
        );

        // 准备数据
        $data = [
            [
                'warehouse_id'    => $warehouse->id,
                'is_truck'        => true,
                'is_check_repair' => false,
                'remark'          => 7890,
                'boxes_count'     => 2,
                'sender'          => '谭**',
                'address'         => 'Chicago***',
                'zipCode'         => 123456,
                'contact'         => '1869229****',
                'trackingNumber'  => 123456789,
                'barCode'         => $commodity->barCode,
                'count'           => 100,
                'identifier'      => '6',
                'commodities'     => [
                    [
                        'trackingNumber' => 123456789,
                        'barCode'        => $commodity->barCode,
                        'count'          => 100,
                        'commodity_id'   => $commodity->id,
                    ],
                ],
            ],
            [
                'warehouse_id'    => $warehouse->id,
                'is_truck'        => true,
                'is_check_repair' => false,
                'remark'          => 7890,
                'boxes_count'     => 2,
                'sender'          => '谭**',
                'address'         => 'Chicago***',
                'zipCode'         => 123456,
                'contact'         => '1869229****',
                'trackingNumber'  => 123456789,
                'barCode'         => $commodity->barCode,
                'count'           => 100,
                'identifier'      => '6',
                'commodities'     => [
                    [
                        'trackingNumber' => 123456789,
                        'barCode'        => $commodity2->barCode,
                        'count'          => 200,
                        'commodity_id'   => $commodity2->id,
                    ],
                ],
                'end' => true, // 最后一行数据标记
            ]
        ];
        // 异步导入插入数据库方法
        foreach ($data as $item) {
            // 异步导入插入数据库方法
            $result = $this->reader->setRow($item, $this->userId, $createBackendTask['id']);
            // 断言成功
            $this->assertTrue($result);
        }

        // 断言成功
        $this->assertTrue($result);

        // 查询数据库任务是否成功
        $resBackendTask = BackendTask::query()->where('id', $createBackendTask['id'])->first();
        $this->assertNotNull($resBackendTask);
        $this->assertEquals(500, $resBackendTask->status);
        // 查询退仓订单是否成功
        $resReturnOrder = ReturnPlanEntry::query()->latest()->first();
        $this->assertNotNull($resReturnOrder);
        $this->assertEquals($resReturnOrder->warehouse_id, $warehouse->id);
        $this->assertEquals($resReturnOrder->is_truck, $data[0]['is_truck'] == '是');
        $this->assertEquals($resReturnOrder->is_check_repair, $data[0]['is_check_repair'] == '是');
        $this->assertEquals($resReturnOrder->remark, $data[0]['remark']);
        $this->assertEquals($resReturnOrder->boxes_count, $data[0]['boxes_count']);
        // 查询退仓 item
        $resReturnOrderItem = $resReturnOrder->items;
        $this->assertNotNull($resReturnOrderItem);
        $this->assertEquals($resReturnOrderItem->count(), 2);
    }

    /**
     * @return void
     * test 兜底脚本清理脏数据
     * @group v2excel22
     */
    public function testItDeletesDirtyDataAndClearsRedis()
    {
        // 创建任务
        $task = factory(BackendTask::class)->create([
            'type' => ReturnPlanEntryExcelReader::TYPE,
            'status' => BackendTask::STATUS_ENDED,
        ]);

        // 创建主单
        $order = factory(ReturnPlanEntry::class)->create();

        // 创建箱子及商品
        $box = factory(ReturnPlanEntryBox::class)->create(['entry_id' => $order->id]);
        // 两个箱子详情
        $returnPlanBoxItem1 = factory(ReturnPlanEntryBoxItem::class)->create([
            'count' => 1,
            'commodity_id' => 1,
            'box_id' => $box->id,
        ]);

        // 写入 Redis key
        $redisKey = Helper::REDIS_KEY_PREFIX . "import:return-plan:{$task->id}:" . 555;
        Redis::set($redisKey, $order->id);
        // 执行命令
        Artisan::call('sys:backend-task-import-del');

        // 断言主单已被软删
        $this->assertSoftDeleted('return_plan_entries', ['id' => $order->id]);
        $this->assertSoftDeleted('return_plan_entry_boxes', ['id' => $box->id]);
        $this->assertSoftDeleted('return_plan_entry_box_items', ['box_id' => $box->id]);

        // 断言 Redis key 已被删除
        $this->assertNull(Redis::get($redisKey));
    }

}
// @codingStandardsIgnoreEnd
