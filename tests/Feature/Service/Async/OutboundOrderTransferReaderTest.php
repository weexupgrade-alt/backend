<?php

namespace Tests\Feature\Service\Async;

use App\BackendTask;
use App\BulkOutboundOrder;
use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Models\OutboundOrderDeliveryItemNewBarcode;
use App\OrderAddress;
use App\OrderItem;
use App\OutboundOrder;
use App\Services\Business\AsyncTask\ExcelReader\Manager\Client\Outbound\OutboundOrderTransferExcelReader;
use App\Services\Business\AsyncTask\ExcelReader\Service\Client\Outbound\OutboundOrderTransferReader;
use App\User;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Redis;
use Tests\FeatureTestCase;

// @codingStandardsIgnoreStart
class OutboundOrderTransferReaderTest extends FeatureTestCase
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
        $this->reader = new OutboundOrderTransferReader();
        $this->signIn($userInfo);
    }

    /**
     * 测试导入批量中转成功场景
     * @group v2excel2222
     */
    public function testSuccess()
    {
        // 创建异步任务
        $createBackendTask = $this->reader->pushProcess(
            OutboundOrderTransferExcelReader::class,
            '',
            ['2']
        );

        // 获取一个仓库代码
        $warehouse = Warehouse::query()->first();

        // 创建个产品
        $commodity = factory(Commodity::class)->create(['user_id' => $this->userId]);
        $commodity2 = factory(Commodity::class)->create(['user_id' => $this->userId]);
        $commodity3 = factory(Commodity::class)->create(['user_id' => $this->userId]);

        $data = [
            [
                'warehouse_id' => $warehouse->id,
                'shipto|company_name' => $this->faker->company,
                'warehouse_code' => $warehouse->code,
                'third_part_order_id' => null,
                'shipto|street1' => $this->faker->streetAddress,
                'shipto|street2' => $this->faker->streetAddress,
                'shipto|country' => 'US',
                'shipto|state' => 'TX',
                'shipto|city' => 'Tenaha',
                'shipto|postal_code' => '75974',
                'reference_1' => '1111111',
                'barCode' => $commodity->barCode,
                'count' => 3,
                'newBarCodes' => 'rem-new_1*2,rem_new_2*1',
                'identifier' => 2,
                'commodities' => [
                    [
                        'barCode' => $commodity2->barCode,
                        'count' => 1,
                        'newBarCodes' => 'X0019FW1UN-new*1',
                        'commodity_id' => $commodity2->id,
                        'newBarCodeDataArr' => [
                            [
                                'new_barcode' => 'X0019FW1UN',
                                'count' => 1,
                            ],
                        ],
                    ],
                    [
                        'barCode' => $commodity3->barCode,
                        'count' => 1,
                        'newBarCodes' => 'HOGA0856-new*1',
                        'commodity_id' => $commodity3->id,
                        'newBarCodeDataArr' => [
                            [
                                'new_barcode' => 'HOGA0856',
                                'count' => 1,
                            ],
                        ],
                    ]
                ]
            ],
            [
                'identifier' => 2,
                'commodities' => [
                    [
                        'barCode' => $commodity2->barCode,
                        'count' => 1,
                        'newBarCodes' => 'X0019FW1UN-new*1',
                        'commodity_id' => $commodity2->id,
                        'newBarCodeDataArr' => [
                            [
                                'new_barcode' => 'X0019FW1UN',
                                'count' => 1,
                            ],
                        ],
                    ],
                    [
                        'barCode' => $commodity3->barCode,
                        'count' => 1,
                        'newBarCodes' => 'HOGA0856-new*1',
                        'commodity_id' => $commodity3->id,
                        'newBarCodeDataArr' => [
                            [
                                'new_barcode' => 'HOGA0856',
                                'count' => 1,
                            ],
                        ],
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


        // 断言数据库中有数据
        $backendTaskRes = BackendTask::query()->where('id', $createBackendTask['id'])->first();
        $this->assertNotNull($backendTaskRes);
        // 断言状态
        $this->assertEquals(BackendTask::STATUS_ENDED, $backendTaskRes->status);
        // 断言数据
        $outboundOrder = OutboundOrder::query()->where('user_id', $this->userId)->first();
        $this->assertNotNull($outboundOrder);
        $this->assertEquals($warehouse->id, $outboundOrder->warehouse_id);
        $this->assertEquals(BulkOutboundOrder::TYPE_TRANSFER, $outboundOrder->order_type);
        $this->assertEquals($this->userId, $outboundOrder->user_id);
        // 断言发货单
        $this->assertNotNull($outboundOrder);
        $this->assertEquals('1111111', $outboundOrder->reference_1);
        $this->assertNull($outboundOrder->third_part_order_id);
        // 并且不是软删状态
        $this->assertFalse($outboundOrder->trashed());
    }

    /**
     * @return void
     * test 兜底脚本清理脏数据
     * @group v2excel
     */
    public function testItDeletesDirtyDataAndClearsRedis()
    {
        // 创建任务
        $task = factory(BackendTask::class)->create([
            'type' => OutboundOrderTransferExcelReader::TYPE,
            'status' => BackendTask::STATUS_ENDED,
        ]);

        $order = factory(OutboundOrder::class)->create([
            'order_type' => OutboundOrder::TYPE_TRANSFER,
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
        factory(OrderAddress::class)->create([
            'orderable_id' => $order->id
        ]);

        // 写入 Redis key
        $redisKey = Helper::REDIS_KEY_PREFIX . "import:outbound-transfer:{$task->id}:" . $order->id;
        Redis::set($redisKey, $order->id);
        // 执行命令
        Artisan::call('sys:backend-task-import-del');

        // 断言已被软删
        $this->assertSoftDeleted('outbound_orders', ['id' => $order->id]);
        $this->assertSoftDeleted('order_items', ['orderable_id' => $order->id]);
        $this->assertSoftDeleted('order_addresses', ['orderable_id' => $order->id]);

        // 断言 Redis key 已被删除
        $this->assertNull(Redis::get($redisKey));
    }
}
// @codingStandardsIgnoreEnd
