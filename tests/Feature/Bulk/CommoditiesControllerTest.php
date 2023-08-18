<?php

namespace Tests\Feature\Bulk;

use App\BulkCommodity;
use App\BulkCommodityWarehouse;
use App\BulkStorageBox;
use App\BulkWarehouseInventoryLog;
use App\BulkWarehouseStorage;
use App\InventoryLog;
use App\ReturnPlanEntryError;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Traits\SignIn;
use Tests\FeatureTestCase;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\DB;

class CommoditiesControllerTest extends FeatureTestCase
{
    use SignIn;
    use WithFaker;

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
                'barCode' => 'rem',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'et',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'ea',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'blanditiis',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'aliquam',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'mollitia',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'aut',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'fuga',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'fuga1',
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
     * 查询大宗商品列表 - 大宗商品 multiSkuOrBarCode 筛选 - 成功
     * @test
     * @group feature/bulk
     */
    public function testGetBulkCommoditiesMultiSkuOrBarCodeFilterSuccess()
    {
        $response = $this->signIn($this->user)->get(
            route('bulk.commodities.index', [
                'multiSkuOrBarCode' => 'rem,testss',
            ])
        );

        $response->assertStatus(200);
    }

    /**
     * 测试库存被锁住，应当无法转换为小包
     */
    public function testToCommodityWhileLockStorage()
    {
        $this->mockUserPanel([]);
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        //构建一个空储位
        $container = factory(BulkWarehouseStorage::class)->create([
            'type' => 'box',
            'warehouse_id' => 1,
            'user_id' => null,
            'source' => null,
        ]);

        $this->mock("dispatch_service", function ($mock) use ($container) {
            $mock->shouldReceive('getBulkStorage')->withAnyArgs()->andReturn([
                [
                    'id' => 1,
                    'type' => 'box',
                    'warehouse_id' => 1,
                    'container_id' => $container->container_id
                ]
            ]);
            $mock->shouldReceive('bulkStorageHold')->withAnyArgs();
        });

        BulkWarehouseStorage::scatterPutawayWithNewContainer($bulkCommodity->id, 1, 1, [
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => 1,
            'count' => 1,
            'from' => 'special_admin_scatter_putaway',
        ]);

        // 锁住库存
        $storage = BulkCommodityWarehouse::where([
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => 1,
        ])->first();
        $storage->sorting_count = 1;
        $storage->save();
        $response = $this->signIn($this->user)->patchJson(
            route('bulk.commodities.change-type', [
                'id' => $bulkCommodity->id,
            ]),
            [
                'warehouseId' => 1,
                'count' => 1,
            ]
        );
        $response->assertStatus(400)->assertSee('只能从非转运储位,且未锁定部分扣减库存');
    }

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
                'queryType' => 'transfer',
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
     */
    public function testExportStorageRecordsInThressMonthsSuccess()
    {
        $response = $this->signIn($this->user)->get(
            route('bulk.commodities.storage-records', [
                'queryCommodityName' => 'rem',
                'queryType' => 'transfer',
                'warehouseId' => 1,
                'queryDateRange' => '2023-01-01 - 2023-04-01',
                'exportExcel' => true
            ])
        );

        $response->assertStatus(200);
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
                'queryType' => 'transfer',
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
     */
    public function testExportStorageRecordsInThreeMonthsWhenWithOutQueryDateRangeSuccess()
    {
        DB::enableQueryLog();
        $response = $this->signIn($this->user)->get(
            route('bulk.commodities.storage-records', [
                'queryCommodityName' => 'rem',
                'queryType' => 'transfer',
                'warehouseId' => 1,
                'exportExcel' => true
            ])
        );
        $response->assertStatus(200);

        // 断言是否查询的三个月
        $to = \now()->endOfDay();
        $from = $to->copy()->addMonths(-3)->startOfDay();
        $queryDateRange = $from->format('Y-m-d') . '-' . $to->format('Y-m-d');
        $response->assertHeader('content-disposition', 'attachment; filename="80000-1-' . $queryDateRange . '-大宗商品出入库记录.csv"');
    }


    /**
     * 测试异常货物认领 及其生成的出入库日志
     */
    public function testReturnErrorMatch()
    {
        // 创建一条异常货物信息
        $barcode = 'bulk_fetch_error_' . date('Y-m-d');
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

        $this->signIn($this->user)
            ->post(route('bulk.commodities.store', $commodity->toArray()));

        // 断言有一条出入库日志， 且出入库日志各项字段都能对上：
        $this->assertDatabaseHas('bulk_warehouse_inventory_logs', [
            'warehouse_id' => 1,
            'change_method' => InventoryLog::CHANGE_METHOD_BULK_RETURN_ERROR_MATCHED,
            'add_quantity' => 1,
            'after_quantity' => 1,
        ]);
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

        $this->signIn($this->user)
            ->get(route('bulk.commodities.storage-records', [
                'warehouseId' => 1,
                'commodityId' => $log->commodity_id,
            ]))
            ->assertSee($log->id);
    }
}
