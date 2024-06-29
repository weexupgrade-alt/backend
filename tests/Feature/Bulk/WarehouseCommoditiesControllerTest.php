<?php

namespace Tests\Feature\Bulk;

use App\BulkCommodity;
use App\BulkCommodityWarehouse;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehouseStorage;
use App\User;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;

class WarehouseCommoditiesControllerTest extends FeatureTestCase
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
     * 查询大宗商品列表 - 大宗商品 multiSkuOrBarCode 筛选 - 成功
     * @test
     * @group remove-like
     */
    public function testGetBulkWarehouseCommoditiesMultiSkuOrBarCodeFilterSuccess()
    {
        $bulkCommodities = BulkCommodity::query()->where(["barCode" => "BARCODE008", "state" => "enabled", "user_id" => $this->user->id])->first();
        $params = [
            'barCode' => $bulkCommodities->barCode,
            'isEnabled' => 'true',
            'warehouseId' => 1,
            'name' => $bulkCommodities->declareEnglishName
        ];
        $response = $this->signIn($this->user)->get(
            route('bulk.warehouse-commodities', $params)
        );
        $response->assertStatus(200);
        $data = $response->json("data");
        $this->assertEquals(1, $data["total"]);

        //验证declareChineseName
        $params[] = $bulkCommodities->declareChineseName;
        $response = $this->signIn($this->user)->get(
            route('bulk.warehouse-commodities', $params)
        );
        $response->assertStatus(200);
        $data = $response->json("data");
        $this->assertEquals(1, $data["total"]);

        $response = $this->signIn($this->user)->get(
            route('bulk.warehouse-commodities', [
                'multiSkuOrBarCode' => 'BARCODE001,BARCODE008',
            ])
        );

        $response->assertStatus(200);
    }

    /**
     * 查询大宗库存 - 并校验各个类型的库存数量是否正确
     * @test
     * @group feature/bulk
     */
    public function testGetBulkWarehouseCommoditiesCheckCount()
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
            'mounted_count' => 88,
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
            'mounted_count' => 99,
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
            route('bulk.warehouse-commodities', [
                'multiSkuOrBarCode' => $bulkCommodity->barCode,
            ])
        );
        $response->assertStatus(200);
        $data = $response->json('data.data.0');
        // 断言各个库存情况
        $this->assertEquals(187, $data['in_stock_count']);
        $this->assertEquals(88, $data['in_stock_count_detail']['bulk_warehouse_entry']);
        $this->assertEquals(0, $data['in_stock_count_detail']['from_commodity']);
        $this->assertEquals(99, $data['in_stock_count_detail']['return_plan_entry']);
        $this->assertEquals(187, $data['in_stock_count_detail']['total']);
        $this->assertEquals(10, $data['in_stock_count_detail']['sorting_count']);
        $this->assertEquals(99, $data['in_stock_count_detail']['transport']);
        $this->assertEquals(88, $data['in_stock_count_detail']['non_transport']);
        $this->assertEquals(78, $data['in_stock_count_detail']['non_transport_available']);
    }
}
