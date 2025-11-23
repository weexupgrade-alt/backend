<?php

namespace Http\Controllers\Home;

use App\Commodity;
use App\User;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\Traits\SignIn;

// @codingStandardsIgnoreStart
class WarehouseCommoditiesControllerTest extends \Tests\old\TestCase
{
    // 重置数据
    use DatabaseTransactions;

    // 方便登陆
    use SignIn;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
        });
    }

    public function testIndexLikeName()
    {
        $commodity = factory(Commodity::class)->create([
            'declareChineseName' => '中文名称',
            'declareEnglishName' => 'english name',
            'user_id' => 80000,
        ]);
        $container1 = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $storageBox1 = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container1->id,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        factory(WarehouseStorageBoxCommodity::class)->create([
            'user_id' => 80000,
            'commodity_id' => $commodity,
            'warehouse_id' => 1,
            'container_id' => $container1->container_id,
            'storage_area' => Warehouse::AREA_RACK,
            'box_id' => $storageBox1->id,
        ]);

        // 进行登陆
        $user = User::query()->where(['id' => 80000])->first();
        $this->signIn($user);

//        $response = $this->get('/home/warehouse-commodities?');
//        $this->assertCount(1, $response->json()['data']['data']);

        // 进行搜索
        $response = $this->get('/home/warehouse-commodities?' . http_build_query([
                'name' => '不相干的名称',
            ]));
        $this->assertCount(0, $response->json()['data']['data']);

        // 模糊搜索中文名称
        $response = $this->get('/home/warehouse-commodities?' . http_build_query([
                'name' => '文名',
            ]));
        $this->assertCount(1, $response->json()['data']['data']);
        // 中文全称搜索
        $response = $this->get('/home/warehouse-commodities?' . http_build_query([
                'name' => '中文名称',
            ]));
        $this->assertCount(1, $response->json()['data']['data']);

        // 英文模糊搜索
        $response = $this->get('/home/warehouse-commodities?' . http_build_query([
                'name' => 'ish na',
            ]));
        $this->assertCount(1, $response->json()['data']['data']);
        // 英文全称搜索
        $response = $this->get('/home/warehouse-commodities??' . http_build_query([
                'name' => 'english name',
            ]));
        $this->assertCount(1, $response->json()['data']['data']);
    }

    /**
     * @test
     * @group WarehouseCommodities
     * @return void
     */
    public function testIndexBatchQuery(): void
    {
        $arrData = [
            'commodity1' => factory(Commodity::class)->create([
                'SKU' => 'SKU_001',
                'barCode' => 'BARCODE_001',
                'user_id' => 80000,
            ]),
            'commodity2' => factory(Commodity::class)->create([
                'SKU' => 'SKU_002',
                'barCode' => 'BARCODE_002',
                'user_id' => 80000,
            ]),
        ];

        $container1 = factory(WarehouseStorage::class)->create([
            'commodity_id' => $arrData['commodity1']->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $storageBox1 = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container1->id,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $container2 = factory(WarehouseStorage::class)->create([
            'commodity_id' => $arrData['commodity1']->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $storageBox2 = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container2->id,
            'storage_area' => Warehouse::AREA_RACK,
        ]);

        $arrWarehouseData = [
            'ware1' => factory(WarehouseStorageBoxCommodity::class)->create([
                'user_id' => 80000,
                'commodity_id' => $arrData['commodity1'],
                'warehouse_id' => 1,
                'container_id' => $container1->container_id,
                'storage_area' => Warehouse::AREA_RACK,
                'box_id' => $storageBox1->id,
            ]),
            'ware2' => factory(WarehouseStorageBoxCommodity::class)->create([
                'user_id' => 80000,
                'commodity_id' => $arrData['commodity2'],
                'warehouse_id' => 1,
                'container_id' => $container2->container_id,
                'storage_area' => Warehouse::AREA_RACK,
                'box_id' => $storageBox2->id,
            ]),
        ];

        // 进行登陆
        $user = User::query()->where(['id' => 80000])->first();
        $this->signIn($user);

        // 查询一个sku
        $response = $this->get('/home/warehouse-commodities?' . http_build_query([
                'multiSkuOrBarCode' => $arrData['commodity1']->SKU,
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(1, $content['data']['total']);

        //  查询多个sku
        $response = $this->get('/home/warehouse-commodities?' . http_build_query([
                'multiSkuOrBarCode' => $arrData['commodity1']->SKU . ',' . $arrData['commodity2']->SKU,
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(2, $content['data']['total']);

        //  查询一个 barCode
        $response = $this->get('/home/warehouse-commodities?' . http_build_query([
                'multiSkuOrBarCode' => $arrData['commodity1']->barCode,
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(1, $content['data']['total']);

        // 查询多个codeBar
        $response = $this->get('/home/warehouse-commodities?' . http_build_query([
                'multiSkuOrBarCode' => $arrData['commodity1']->barCode . ',' . $arrData['commodity2']->barCode,
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(2, $content['data']['total']);
    }

    /**
     * 测试CLIENT端查询用户隔离
     * @group WarehouseCommodities
     */
    public function testIndexSearchQuery(): void
    {
        $user2 = factory(User::class)->create();
        $arrData = [
            'commodity1' => factory(Commodity::class)->create([
                'SKU' => 'SKU_001',
                'barCode' => 'BARCODE_001',
                'user_id' => 80000,
            ]),
            'commodity2' => factory(Commodity::class)->create([
                'SKU' => 'SKU_002',
                'barCode' => 'BARCODE_002',
                'user_id' => $user2->id,
            ]),
        ];

        $container1 = factory(WarehouseStorage::class)->create([
            'commodity_id' => $arrData['commodity1']->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $storageBox1 = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container1->id,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $container2 = factory(WarehouseStorage::class)->create([
            'commodity_id' => $arrData['commodity1']->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $storageBox2 = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container2->id,
            'storage_area' => Warehouse::AREA_RACK,
        ]);

        $arrWarehouseData = [
            'ware1' => factory(WarehouseStorageBoxCommodity::class)->create([
                'user_id' => $arrData['commodity1']->user_id,
                'commodity_id' => $arrData['commodity1'],
                'warehouse_id' => 1,
                'container_id' => $container1->container_id,
                'storage_area' => Warehouse::AREA_RACK,
                'box_id' => $storageBox1->id,
            ]),
            'ware2' => factory(WarehouseStorageBoxCommodity::class)->create([
                'user_id' => $arrData['commodity2']->user_id,
                'commodity_id' => $arrData['commodity2'],
                'warehouse_id' => 1,
                'container_id' => $container2->container_id,
                'storage_area' => Warehouse::AREA_RACK,
                'box_id' => $storageBox2->id,
            ]),
        ];

        // 进行登陆
        $user = User::query()->where(['id' => 80000])->first();
        $this->signIn($user);

        $this->get('/home/warehouse-commodities?' . http_build_query([
                'multiSkuOrBarCode' => 'SKU',
            ]))->assertStatus(200)
            ->assertSee($arrData['commodity1']->id)
            ->assertDontSee($arrData['commodity2']->id);

        $this->get('/home/warehouse-commodities?' . http_build_query([
                'multiSkuOrBarCode' => 'BARCODE',
            ]))->assertStatus(200)
            ->assertSee($arrData['commodity1']->id)
            ->assertDontSee($arrData['commodity2']->id);
    }


    /**
     * @group WarehouseCommodities1
     */
    public function testWarehouseEntryIndex()
    {
        $user = User::query()->find(80000);
        // 整理一些数据
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);

        // 大宗储位表
        $storage = factory(WarehouseStorage::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $commodity->id,
            'is_transport' => false,
        ]);

        $box = factory(WarehouseStorageBox::class)->create([
            'container_id' => $storage->id,
        ]);

        // 大宗箱子物品表
        factory(WarehouseStorageBoxCommodity::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $box->id,
            'mounted_count' => 20,
            'storage_area' => Warehouse::AREA_RACK,
            'warehouse_id' => 1,
            'source' => WarehouseStorage::SOURCE_WAREHOUSE_ENTRY,
        ]);

        // 开始进行查询
        $baseUrl = 'home.warehouse-commodities.index';
        $response = $this->signIn($user)->get(route($baseUrl))->assertOk();
        $content = json_decode($response->content(), true);
        // 首先 应该只能查出来一条库存记录
        $this->assertEquals(1, $content['data']['total']);
        // 设置的来源是 source, 那么 source 这里应该有储位数据
        $this->assertEquals(20, $content['data']['data'][0]['in_stock_count_detail']['bulk_warehouse_entry']);

        // 加一个排序条件查看结果是否符合预期
        $response = $this->signIn($user)->get(route($baseUrl, [
            'orderBy' => 'bulk_warehouse_entry'
        ]));
        $content = json_decode($response->content(), true);
        $response->assertOk();
        // 首先 应该只能查出来一条库存记录
        $this->assertEquals(1, $content['data']['total']);
        // 设置的来源是 source, 那么 source 这里应该有储位数据
        $this->assertEquals(20, $content['data']['data'][0]['in_stock_count_detail']['bulk_warehouse_entry']);

        // 加一个禁用条件查看结果是否符合预期
        $response = $this->signIn($user)->get(route($baseUrl, [
            'orderBy' => 'bulk_warehouse_entry',
            'isEnabled' => 'false',
        ]));
        $content = json_decode($response->content(), true);
        $response->assertOk();
        // 产品禁用 应该一条数据都查询不出来
        $this->assertEquals(0, $content['data']['total']);
    }
}
// @codingStandardsIgnoreEnd
