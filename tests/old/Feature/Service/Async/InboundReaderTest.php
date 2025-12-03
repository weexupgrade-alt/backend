<?php

namespace Tests\Feature\Service\Async;

use App\BackendTask;
use App\Commodity;
use App\Console\Commands\Sys\AsyncTask\BackendTaskImportDel;
use App\Helper;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Inbound\InboundOrderExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\Client\Inbound\InboundOrderReader;
use App\User;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Redis;
use Tests\old\FeatureTestCase;

// @codingStandardsIgnoreStart
class InboundReaderTest extends FeatureTestCase
{
    use RefreshDatabase;

    protected int $userId;

    protected $reader;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $userInfo = User::where(['id' => 80000])->first();
        $this->userId = $userInfo->id;
        $this->reader = new InboundOrderReader();
        $this->signIn($userInfo);
    }

    /**
     * 测试导入入库单成功场景
     * @group v2excel
     */
    public function testSuccess()
    {
        // 创建异步任务
        $createBackendTask = $this->reader->pushProcess(
            InboundOrderExcelReader::class,
            '',
            ['2']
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
            'trackingNumber'      => $this->faker->randomNumber(8),
            'warehouse_id'        => $warehouse->id,
            'is_official_shipper' => false,
            'entry_type'          => 'express',
            'load_type'           => 'floor',
            'remark'              => 44,
            'SKU'                 => '202506081',
            'count'               => 50,
            'identifier'          => 2,
            'boxes'         => [
                [
                    'box_count'     => 2,
                    'items' => [
                        [
                            'SKU'         => $commodity->SKU,
                            'count'       => 50,
                            'commodity_id' => $commodity->id,
                        ],
                    ],
                ],
                [
                    'box_count'     => 2,
                    'items' => [
                        [
                            'SKU'         => $commodity2->SKU,
                            'count'       => 60,
                            'commodity_id' => $commodity2->id,
                        ],
                    ],
                ]
            ],
            'user_id'             => '80000',
            'end'                 => true
        ];

        // 异步导入插入数据库方法
        $result = $this->reader->setRow($data, $this->userId, $createBackendTask['id']);

        // 断言成功
        $this->assertTrue($result);

        // 查询数据库任务是否成功
        $backendTask = BackendTask::query()->find($createBackendTask['id']);
        $this->assertEquals(BackendTask::STATUS_ENDED, $backendTask->status);
        $inboundOrder = InboundOrder::query()
            ->where('trackingNumber', $data['trackingNumber'])
            ->latest()
            ->first();
        $this->assertNotNull($inboundOrder);
        $this->assertEquals($data['trackingNumber'], $inboundOrder->trackingNumber);
        $this->assertEquals($data['boxes'][0]['box_count'] * $data['boxes'][0]['items'][0]['count'] + $data['boxes'][1]['box_count'] * $data['boxes'][1]['items'][0]['count'], $inboundOrder->item_count);
        $this->assertEquals(false, $inboundOrder->is_transport);
        $this->assertEquals($data['remark'], $inboundOrder->remark);
        $this->assertEquals($inboundOrder->items->count(), 4);

        $trackingNumber = $this->faker->randomNumber(8);
        // 准备「整柜」数据
        $data = [
            [
                'trackingNumber'      => $trackingNumber,
                'warehouse_id'        => $warehouse->id,
                'is_official_shipper' => true,
                'entry_type'          => 'full',
                'load_type'           => 'floor',
                'remark'              => '备注',
                'SKU'                 => 3998318,
                'count'               => 50,
                'is_transport'        => false,
                'identifier'          => 2,
                'boxes'         => [
                    [
                        'box_count'     => 2,
                        'items' => [
                            [
                                'SKU'         => $commodity->SKU,
                                'count'       => 50,
                                'commodity_id' => $commodity->id,
                            ],
                        ],
                    ],
                    [
                        'box_count'     => 2,
                        'items' => [
                            [
                                'SKU'         => $commodity2->SKU,
                                'count'       => 60,
                                'commodity_id' => $commodity2->id,
                            ],
                        ],
                    ]
                ],
                'user_id'             => '80000',
            ], [
                'trackingNumber'      => $trackingNumber,
                'warehouse_id'        => $warehouse->id,
                'is_official_shipper' => true,
                'entry_type'          => 'full',
                'load_type'           => 'floor',
                'remark'              => '备注',
                'SKU'                 => 3998318,
                'count'               => 50,
                'is_transport'        => false,
                'identifier'          => 2,
                'boxes'               => [
                    [
                        'box_count'     => 2,
                        'items' => [
                            [
                                'SKU'         => $commodity->SKU,
                                'count'       => 50,
                                'commodity_id' => $commodity->id,
                            ],
                        ],
                    ],
                    [
                        'box_count'     => 2,
                        'items' => [
                            [
                                'SKU'         => $commodity2->SKU,
                                'count'       => 60,
                                'commodity_id' => $commodity2->id,
                            ],
                        ],
                    ]
                ],
                'user_id'             => '80000',
                'end'                 => true
            ]
        ];

        // 异步导入插入数据库方法
        $this->reader = new InboundOrderReader();
        foreach ($data as $item){
            $result = $this->reader->setRow($item, $this->userId, $createBackendTask['id']);
        }

        // 断言成功
        $this->assertTrue($result);

        // 查询数据库任务是否成功
        $backendTask = BackendTask::query()->find($createBackendTask['id']);
        $this->assertEquals(BackendTask::STATUS_ENDED, $backendTask->status);
        $inboundOrder = InboundOrder::query()
            ->where('trackingNumber', $trackingNumber)
            ->latest()
            ->first();
        $this->assertNotNull($inboundOrder);
        $this->assertEquals(InboundOrder::TYPE_FULL, $inboundOrder->entry_type);
        $this->assertEquals(InboundOrder::LOAD_TYPE_FLOOR, $inboundOrder->load_type);
        $this->assertEquals($trackingNumber, $inboundOrder->trackingNumber);
        $this->assertEquals($data[0]['is_transport'], $inboundOrder->is_transport);
        $this->assertEquals($data[0]['remark'], $inboundOrder->remark);
        $this->assertEquals($inboundOrder->items->count(), 4);
    }

    /**
     * @return void
     * test 兜底脚本清理脏数据
     * @group v2excel
     */
    public function testItDeletesDirtyDataAndClearsRedis()
    {
        $task = factory(BackendTask::class)->create([
            'type' => InboundOrderExcelReader::TYPE,
            'status' => BackendTask::STATUS_ENDED,
        ]);

        $inboundOrder = factory(InboundOrder::class)->create();
        $box = factory(InboundOrderBox::class)->create(['entry_id' => $inboundOrder->id]);
        $item = factory(InboundOrderBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => 1,
            'count' => 10,
        ]);

        $redisKey = Helper::REDIS_KEY_PREFIX . "import:inbound:{$task->id}:" . $inboundOrder->trackingNumber;
        Redis::del($redisKey);
        Redis::set($redisKey, $inboundOrder->id);

        \DB::commit(); // 确保命令能看到数据
        // 执行命令
        $command = new BackendTaskImportDel();
        $command->handle(); // 直接执行 handle 方法

        $this->assertSoftDeleted('inbound_orders', ['id' => $inboundOrder->id]);
        $this->assertSoftDeleted('inbound_order_boxes', ['entry_id' => $inboundOrder->id]);
        $this->assertSoftDeleted('inbound_order_box_items', ['box_id' => $box->id]);
        $this->assertNull(Redis::get($redisKey));
    }

    /**
     * @return void
     * test 异步导入入库单异常情况 清理脏数据流程
     * @throws \Throwable
     */
    public function testErrorDel()
    {
        // 创建异步任务
        $createBackendTask = $this->reader->pushProcess(
            InboundOrderExcelReader::class,
            '',
            ['2']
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
            'trackingNumber'      => $this->faker->randomNumber(8),
            'warehouse_id'        => $warehouse->id,
            'is_official_shipper' => false,
            'entry_type'          => 'express',
            'load_type'           => 'floor',
            'remark'              => 44,
            'SKU'                 => '202506081',
            'count'               => 50,
            'box_id'              => 'box1',
            'identifier'          => 2,
            'box_count'           => 1,
            'box_identifier'      => 1,
            'boxes'         => [
                [
                    'box_count'     => 2,
                    'items' => [
                        [
                            'SKU'         => $commodity->SKU,
                            'count'       => 50,
                            'commodity_id' => $commodity->id,
                        ],
                    ],
                ],
                [
                    'box_count'     => 2,
                    'items' => [
                        [
                            'SKU'         => $commodity2->SKU,
                            'count'       => 60,
                            'commodity_id' => $commodity2->id,
                        ],
                    ],
                ]
            ],
            'user_id'             => '80000',
            'end'                 => false,
        ];

        // 异步导入插入数据库方法
        $result = $this->reader->setRow($data, $this->userId, $createBackendTask['id']);
        // 插入清理
        $data['delete'] = true;
        $this->reader->setRow($data, $this->userId, $createBackendTask['id']);
        // 断言成功
        $this->assertTrue($result);

        $inboundOrder = InboundOrder::withTrashed()
            ->where('trackingNumber', $data['trackingNumber'])
            ->first();
        // 软删状态
        $this->assertTrue($inboundOrder->trashed());
        foreach ($inboundOrder->items as $item) {
            $this->assertTrue($item->trashed());
        }
        foreach ($inboundOrder->boxes as $box) {
            $this->assertTrue($box->trashed());
        }
    }
}
// @codingStandardsIgnoreEnd
