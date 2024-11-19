<?php

namespace Tests\Feature\Home;

use App\Commodity;
use App\BulkCommodityWarehouse;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehouseStorage;
use App\CommodityWarehouse;
use App\WarehouseStorageBox;
use App\User;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

class WarehouseCommoditiesControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;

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
        factory(Commodity::class)->createMany([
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
     * 测试查看批次信息
     */
    public function testBatch()
    {
        $user = User::find(80000);
        $commodity = factory(Commodity::class)->create([
            'user_id' => $user->id
                ]);
        $container = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $storageBox1 = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container->id,
        ]);
        for ($i = 0; $i < 10; $i++) {
            factory(WarehouseStorageBoxCommodity::class)->create([
                'user_id' => 80000,
                'warehouse_id' => $container->warehouse_id,
                'commodity_id' => $commodity->id,
                'storage_area' => Warehouse::AREA_RACK,
                'container_id' => $container->container_id,
                'mounted_count' => $this->faker->randomDigitNotNull(),
                'box_id' => $storageBox1->id,
            ]);
        }

        $resp = $this->signIn($user)->get(route('home.warehouse-commodities.batch', ['id' => $commodity->id]))
                ->assertStatus(200)->json('data.data');
        $sortedMountedCounts = $mountedCounts = array_column($resp, 'mounted_count');
        rsort($sortedMountedCounts);
        // 断言返回的数据是根据 mounted_count 逆序排序的
        $this->assertEquals($sortedMountedCounts, $mountedCounts);
    }


    /**
     * 查询大宗商品列表 - 大宗商品 multiSkuOrBarCode 筛选 - 成功
     * @test
     * @group remove-like
     */
    public function testGetWarehouseCommoditiesMultiSkuOrBarCodeFilterSuccess()
    {
        $bulkCommodities = Commodity::query()->where(["barCode" => "BARCODE008", "state" => "enabled", "user_id" => $this->user->id])->first();
        $params = [
            'barCode' => $bulkCommodities->barCode,
            'isEnabled' => 'true',
            'warehouseId' => 1,
            'name' => $bulkCommodities->declareEnglishName
        ];
        $response = $this->signIn($this->user)->get(
            route('home.warehouse-commodities.index', $params)
        );
        $response->assertStatus(200);
        $data = $response->json("data");
        $this->assertEquals(1, $data["total"]);

        //验证declareChineseName
        $params[] = $bulkCommodities->declareChineseName;
        $response = $this->signIn($this->user)->get(
            route('home.warehouse-commodities.index', $params)
        );
        $response->assertStatus(200);
        $data = $response->json("data");
        $this->assertEquals(1, $data["total"]);

        $response = $this->signIn($this->user)->get(
            route('home.warehouse-commodities.index', [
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
    public function testGetWarehouseCommoditiesCheckCount()
    {
        $bulkCommodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'barCode' => date('ymdH') . rand(1000, 9999),
        ]);

        // 初始化非转运库存 100
        factory(WarehouseStorageBoxCommodity::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => factory(WarehouseStorageBox::class)->create([
                'container_id' => factory(WarehouseStorage::class)->create([
                    'warehouse_id' => 1,
                    'type' => WarehouseStorage::TYPE_BOX,
                    'user_id' => $this->user->id,
                    'storage_area' => Warehouse::AREA_RACK,
                    'commodity_id' => $bulkCommodity->id,
                    'is_transport' => false,
                    'letter_container_id'=>'J100',
                    'container_id'=>118,
                ]),
            ]),
            'mounted_count' => 88,
            'container_id'=>118,
            'storage_area' => Warehouse::AREA_RACK,
            'warehouse_id' => 1,
            'source' => WarehouseStorage::SOURCE_WAREHOUSE_ENTRY,
        ]);

        // 初始化转运库存 200
        factory(WarehouseStorageBoxCommodity::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => factory(WarehouseStorageBox::class)->create([
                'container_id' => factory(WarehouseStorage::class)->create([
                    'warehouse_id' => 1,
                    'type' => WarehouseStorage::TYPE_TRANSPORT_BOX,
                    'user_id' => $this->user->id,
                    'storage_area' => Warehouse::AREA_RACK,
                    'commodity_id' => $bulkCommodity->id,
                    'is_transport' => true,
                    'container_id'=>218,
                ]),
            ]),
            'mounted_count' => 99,
            'container_id'=>218,
            'storage_area' => Warehouse::AREA_RACK,
            'warehouse_id' => 1,
            'source' => WarehouseStorage::SOURCE_RETURN_PLAN_ENTRY,
        ]);

        // 初始化分拣锁定库存 10
        CommodityWarehouse::updateOrCreate([
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => 1,
        ], [
            'sorting_count' => 10
        ]);

        $response = $this->signIn($this->user)->get(
            route('home.warehouse-commodities.index', [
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
