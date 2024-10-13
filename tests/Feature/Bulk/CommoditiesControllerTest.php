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
}
