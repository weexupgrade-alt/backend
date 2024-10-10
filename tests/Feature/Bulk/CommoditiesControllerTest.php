<?php

namespace Tests\Feature\Bulk;

use App\BackendTask;
use App\BulkCommodity;
use App\BulkCommodityWarehouse;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehouseInventoryLog;
use App\BulkWarehouseStorage;
use App\InventoryLog;
use App\ReturnPlanEntryError;
use App\User;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\FeatureTestCase;
use Tests\Traits\MockData;
use Tests\Traits\SignIn;

class CommoditiesControllerTest extends FeatureTestCase
{
    use SignIn;
    use WithFaker;
    use MockData;

    private $user = null;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $user = User::query()->first();
        $user->email_verify = 1;
        $user->confirmed_clause = true;
        $user->save();

        $this->user = $user;
        factory(BulkCommodity::class)->createMany([
            [
                'user_id' => $user->id,
                'barCode' => 'BARCODE001',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'BARCODE002',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'BARCODE003',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'BARCODE004',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'BARCODE005',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'BARCODE006',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'BARCODE007',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'BARCODE008',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'BARCODE009',
                'state' => 'disabled',
            ]
        ]);
    }

    /**
     * 查询大宗商品列表 - 成功
     * @test
     * @group feature/bulk
     */
    public function testGetBulkCommoditiesSuccess()
    {
        $response = $this->signIn($this->user)->get(
            route('bulk.commodities.index', [
                'warehouseId' => 1,
                'isEnabled' => true,
                'needStorage' => true,
            ])
        );
        $response->assertStatus(200);
    }


    /**
     * 查询大宗商品列表-带库存
     */
    public function testGetBulkCommoditiesWithStorage()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
            'barCode' => date('ymdH') . rand(1000, 9999),
        ]);

        // 初始化非转运库存 100
        factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => factory(BulkStorageBox::class)->create([
                'container_id' => factory(BulkWarehouseStorage::class)->create([
                    'warehouse_id' => 1,
                    'type' => BulkWarehouseStorage::TYPE_BOX,
                    'user_id' => $this->user->id,
                    'storage_area' => Warehouse::AREA_RACK,
                    'commodity_id' => $bulkCommodity->id,
                    'is_transport' => false,
                ]),
            ]),
            'mounted_count' => 100,
            'storage_area' => Warehouse::AREA_RACK,
            'warehouse_id' => 1,
            'source' => BulkWarehouseStorage::SOURCE_WAREHOUSE_ENTRY,
        ]);

        // 初始化转运库存 200
        factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => factory(BulkStorageBox::class)->create([
                'container_id' => factory(BulkWarehouseStorage::class)->create([
                    'warehouse_id' => 1,
                    'type' => BulkWarehouseStorage::TYPE_TRANSPORT_BOX,
                    'user_id' => $this->user->id,
                    'storage_area' => Warehouse::AREA_RACK,
                    'commodity_id' => $bulkCommodity->id,
                    'is_transport' => true,
                ]),
            ]),
            'mounted_count' => 200,
            'storage_area' => Warehouse::AREA_RACK,
            'warehouse_id' => 1,
            'source' => BulkWarehouseStorage::SOURCE_RETURN_PLAN_ENTRY,
        ]);

        // 初始化分拣锁定库存 10
        BulkCommodityWarehouse::updateOrCreate([
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => 1,
        ], [
            'sorting_count' => 10
        ]);

        $response = $this->signIn($this->user)->get(
            route('bulk.commodities.index', [
                'warehouseId' => 1,
                'isEnabled' => true,
                'needStorage' => true,
                'barCode' => $bulkCommodity->barCode,
            ])
        );
        $response->assertStatus(200);
        $data = $response->json('data.data.0');
        // 断言各个库存情况
        $this->assertEquals(300, $data['in_stock_count']);
        $this->assertEquals(100, $data['in_stock_count_detail']['bulk_warehouse_entry']);
        $this->assertEquals(0, $data['in_stock_count_detail']['from_commodity']);
        $this->assertEquals(200, $data['in_stock_count_detail']['return_plan_entry']);
        $this->assertEquals(300, $data['in_stock_count_detail']['total']);
        $this->assertEquals(10, $data['in_stock_count_detail']['sorting_count']);
        $this->assertEquals(200, $data['in_stock_count_detail']['transport']);
        $this->assertEquals(100, $data['in_stock_count_detail']['non_transport']);
        $this->assertEquals(90, $data['in_stock_count_detail']['non_transport_available']);
    }

    /**
     * 查询大宗商品列表 - 大宗商品 multiSkuOrBarCode 筛选 - 成功
     * @test
     * @group feature/bulk
     */
    public function testGetBulkCommoditiesMultiSkuOrBarCodeFilterSuccess()
    {
        $bulkCommodities = BulkCommodity::query()->where(["barCode" => "BARCODE008", "state" => "enabled", "user_id" => $this->user->id])->first();
        $params = [
            'barCode' => $bulkCommodities->barCode,
            'isEnabled' => 'true',
            'warehouseId' => 1,
            'name' => $bulkCommodities->declareEnglishName
        ];
        $response = $this->signIn($this->user)->get(
            route('bulk.commodities.index', $params)
        );
        $response->assertStatus(200);
        $data = $response->json("data");
        $this->assertEquals(1, $data["total"]);

        //验证declareChineseName
        $params[] = $bulkCommodities->declareChineseName;
        $response = $this->signIn($this->user)->get(
            route('bulk.commodities.index', $params)
        );
        $response->assertStatus(200);
        $data = $response->json("data");
        $this->assertEquals(1, $data["total"]);

        $response = $this->signIn($this->user)->get(
            route('bulk.commodities.index', [
                'multiSkuOrBarCode' => 'BARCDOE001,testss',
            ])
        );

        $response->assertStatus(200);
    }

    /**
     * 测试库存被锁住，应当无法转换为小包
     */
//    public function testToCommodityWhileLockStorage()
//    {
//        $this->mockUserPanel([]);
//        $bulkCommodity = factory(BulkCommodity::class)->create([
//            'user_id' => $this->user->id,
//        ]);
//
//        $container = factory(BulkWarehouseStorage::class)->create([
//            'warehouse_id' => 1,
//            'type' => BulkWarehouseStorage::TYPE_BOX,
//            'user_id' => $bulkCommodity->user_id,
//            'source' => BulkWarehouseStorage::SOURCE_WAREHOUSE_ENTRY,
//            'storage_area' => Warehouse::AREA_RACK,
//            'commodity_id' => $bulkCommodity->id,
//        ]);
//        $bulkStorageBox = factory(BulkStorageBox::class)->create([
//            'container_id' => $container->id,
//        ]);
//        $bulkStorageBoxItem = factory(BulkStorageBoxItem::class)->create([
//            'container_id' => $container->container_id,
//            'box_id' => $bulkStorageBox->id,
//            'commodity_id' => $bulkCommodity->id,
//            'mounted_count' => 1,
//            'count' => 1,
//            'put_on_at' => now()->addDays(-1),
//            'storage_area' => Warehouse::AREA_RACK,
//        ]);
//
//        $container->take_batch_id = $bulkStorageBoxItem->id;
//        $container->take_batch_time = $bulkStorageBoxItem->put_on_at;
//        $container->save();
//
//        // 因为这里是 mock 的 BulkStorageBoxItem 需要给 BulkCommodityWarehouse 也增加对应的数量
//        $bulkCommodity->addWarehouseMountedCount(1, 1);
//
//        // 锁住库存
//        $storage = BulkCommodityWarehouse::where([
//            'commodity_id' => $bulkCommodity->id,
//            'warehouse_id' => 1,
//        ])->first();
//        $storage->sorting_count = 1;
//        $storage->save();
//        $response = $this->signIn($this->user)->patchJson(
//            route('bulk.commodities.change-type', [
//                'id' => $bulkCommodity->id,
//                'type' => 'bulk_commodity_change_type',
//            ]),
//            [
//                'warehouseId' => 1,
//                'count' => 1,
//            ]
//        );
//        $response->assertStatus(422);
//        $this->assertStringContainsString('非转运储位中未锁定库存数量不足', $response->json('message'));
//    }

    /**
     * 查询大宗商品出入库记录 - 成功
     * @test
     * @group feature/bulk
     */
    public function testStorageRecordsSuccess()
    {
        $response = $this->signIn($this->user)->get(
            route('bulk.commodities.storage-records', [
                'queryCommodityName' => 'rem',
                'changeMethod' => 'transfer',
                'queryType' => 'in',
                'warehouseId' => 1,
                'queryDateRange' => '2023-01-01 - 2023-06-08'
            ])
        );

        $response->assertStatus(200);
    }

    /**
     * 导出大宗商品出入库记录 - 三个月以内 - 成功
     * @test
     * @group feature/bulk
     * @group ExcelExport
     */
    public function testExportStorageRecordsInThressMonthsSuccess()
    {
        $response = $this->signIn($this->user)->get(
            route('bulk.commodities.storage-records', [
                'queryCommodityName' => 'rem',
                'changeMethod' => 'transfer',
                'queryType' => 'out',
                'warehouseId' => 1,
                'queryDateRange' => '2023-01-01 - 2023-04-01',
                'exportExcel' => true
            ])
        );
        $response->assertStatus(200);
        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);
        $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
        $this->assertTrue($res);
    }

    /**
     * 导出大宗商品出入库记录 - 超出三个月 - 失败
     * @test
     * @group feature/bulk
     */
    public function testExportStorageRecordsOutThressMonthsFail()
    {
        $response = $this->signIn($this->user)->get(
            route('bulk.commodities.storage-records', [
                'queryCommodityName' => 'rem',
                'changeMethod' => 'transfer',
                'warehouseId' => 1,
                'queryDateRange' => '2023-01-01 - 2023-06-31',
                'exportExcel' => true
            ])
        );

        $response->assertStatus(422)
            ->assertJsonFragment(
                [
                    'message' => '导出时间范围不能超过三个月'
                ]
            );
    }

    /**
     * 导出大宗商品出入库记录 - 不传时间范围 - 默认导出三个月 - 成功
     * @test
     * @group feature/bulk
     * @group ExcelExport
     */
    public function testExportStorageRecordsInThreeMonthsWhenWithOutQueryDateRangeSuccess()
    {
        DB::enableQueryLog();
        $response = $this->signIn($this->user)->get(
            route('bulk.commodities.storage-records', [
                'queryCommodityName' => 'rem',
                'changeMethod' => 'transfer',
                'warehouseId' => 1,
                'exportExcel' => true
            ])
        );
        $response->assertStatus(200);

        // 断言是否查询的三个月
        $to = \now()->endOfDay();
        $from = $to->copy()->addMonths(-3)->startOfDay();
        $queryDateRange = $from->format('Y-m-d') . '-' . $to->format('Y-m-d');
        $response->assertStatus(200);// 异步导出只返回状态
        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);
        $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->first();
        $queryDateRangeAssert = json_decode($res, true)['params']['taskHash'];
        $this->assertEquals($queryDateRange, $queryDateRangeAssert['isEnabled']);
    }


    /**
     * 测试异常货物认领 及其生成的出入库日志
     * @group testReturnErrorMatch
     */
    public function testReturnErrorMatch()
    {
        // 创建一条异常货物信息
        $barcode = $this->faker->regexify('A-Z\d{9}');
        $error = factory(ReturnPlanEntryError::class)->create([
            'user_id' => $this->user->id,
            'barcode' => $barcode,
            'new_barcode' => null,
            'state' => 'waiting_for_process',
            'count' => 1,
            'tracking' => function () {
                return factory(BulkStorageBox::class)->create([
                    'container_id' => function () {
                        return factory(BulkWarehouseStorage::class)->create([
                            'source' => 'return_plan_entry',
                            'warehouse_id' => 1,
                            'user_id' => $this->user->id,
                        ])->id;
                    },
                ])->tracking_no;
            },
        ]);

        $commodity = factory(BulkCommodity::class)->make([
            'user_id' => $this->user->id,
            'barCode' => $barcode,
            'state' => 'enabled',
        ]);

        $response = $this->signIn($this->user)
            ->post(route('bulk.commodities.store', $commodity->toArray()));
        $response->assertOk();

        $error->refresh();
        $this->assertEquals(ReturnPlanEntryError::CLAIM_STATE_NEW_CLAIM, $error->claim_state);
        $this->assertEquals(ReturnPlanEntryError::STATE_WAITING_FOR_PROCESS, $error->state);
    }


    /**
     * 测试大宗出入库日志列表
     */
    public function testBulkInventoryLog()
    {
        // 主要为了确保，切换新表，也能正常读到数据
        $log = factory(BulkWarehouseInventoryLog::class)->create([
            'warehouse_id' => 1,
            'change_method' => InventoryLog::CHANGE_METHOD_BULK_RETURN_ERROR_MATCHED,
            'add_quantity' => 1,
            'after_quantity' => 1,
            'commodity_id' => 1,
        ]);

        // 查询最新的储位
        $container = BulkWarehouseStorage::query()->latest()->first();
        $container->created_at = now()->addDays(-1);
        $container->save();

        // 给日志再增加一个储位
        $container1 = factory(BulkWarehouseStorage::class)->create();

        $log->container_id = $log->container_id . ',' . $container1->id;
        $log->container = $log->container . ',' . $container1->container_id;
        $log->save();

        $response = $this->signIn($this->user)
            ->get(route('bulk.commodities.storage-records', [
                'warehouseId' => 1,
            ]));
        $response->assertSee($log->id);

        // 断言是否返回拼接储位编号
        $response->assertSee($container->join_container_id . ',' . $container1->join_container_id);

        // 测试 container_id 为 json 的情况
        $log->container_id = json_encode([
            'a' => 1,
            'b' => 2,
            'c' => 3
        ]);
        $log->save();
        $response = $this->signIn($this->user)
            ->get(route('bulk.commodities.storage-records', [
                'warehouseId' => 1,
            ]));
        $response->assertSee($log->id);

        // 断言没有返回拼接储位编号
        $response->assertDontSee($container->join_container_id . ',' . $container1->join_container_id);

        // 测试 container_id 为 null 的情况
        $log->container_id = null;
        $log->save();
        $response = $this->signIn($this->user)
            ->get(route('bulk.commodities.storage-records', [
                'warehouseId' => 1,
            ]));
        $response->assertSee($log->id);

        // 断言没有返回拼接储位编号
        $response->assertDontSee($container->join_container_id . ',' . $container1->join_container_id);

        // 测试 container_id 为 空字符串的情况
        $log->container_id = '';
        $log->save();
        $response = $this->signIn($this->user)
            ->get(route('bulk.commodities.storage-records', [
                'warehouseId' => 1,
            ]));
        $response->assertSee($log->id);

        // 断言没有返回拼接储位编号
        $response->assertDontSee($container->join_container_id . ',' . $container1->join_container_id);

        // 测试 container_id 为包含字母的字符串的情况
        $log->container_id = 'A1,B3,C3';
        $log->save();
        $response = $this->signIn($this->user)
            ->get(route('bulk.commodities.storage-records', [
                'warehouseId' => 1,
            ]));
        $response->assertSee($log->id);

        // 断言没有返回拼接储位编号
        $response->assertDontSee($container->join_container_id . ',' . $container1->join_container_id);
    }

    /**
     * SKU编码规则 商品创建失败
     * @return void
     */
    public function testFailSkuErrorCommoditiesBatchStore()
    {
        $header = [
            'SKU',
            '分类(必选)',
            '条码',
            '申报中文名称',
            '申报英文名称',
            '描述',
            '申报价值($)',
            '重量(g)',
            '长(cm)',
            '宽(cm)',
            '高(cm)',
            '海关编码',
            '是否带电池',
            '平台SKU',
        ];
        $data = [
            $header,
            [
                $this->faker->numerify('####'),
                '其他',
                $this->faker->numerify('######'),
                '中文名称',
                'englishName',
                'description',
                1,
                1,
                1,
                1,
                1,
                'hsCode',
                false,
                ''
            ],
        ];
        $excel = $this->makeExcel($header, $data);
        $this->signIn($this->user)->postJson(
            route('bulk.commodities.batch-store'),
            ['file' => new UploadedFile($excel, 'test.xlsx')]
        )
            ->assertStatus(422)
            ->assertJson([
                'message' => 'Line: 2 SKU 的最小长度为 5 字符',
                'code' => 0,
            ]); // Line: 2 SKU 的最小长度为 5 字符;
    }
}
