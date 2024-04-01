<?php

namespace Tests\Unit\Controllers\Http\Controllers\Admin;

use App\Commodity;
use App\Warehouse;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;
use Tests\Traits\SignIn;

class WarehouseCommoditiesControllerTest extends TestCase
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
        });
    }

    /**
     * @test
     * @group zpc-0604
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

        $container1 = factory(WarehousesStorage::class)->create([
            'commodity_id' => $arrData['commodity1']->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $container2 = factory(WarehousesStorage::class)->create([
            'commodity_id' => $arrData['commodity1']->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $arrWarehouseData = [
            'ware1' => factory(WarehousesStorageCommodity::class)->create([
                'user_id' => 80000,
                'commodity_id' => $arrData['commodity1'],
                'warehouse_id' => 1,
                'container_id' => $container1->container_id,
                'storage_area' => Warehouse::AREA_RACK,
            ]),
            'ware2' => factory(WarehousesStorageCommodity::class)->create([
                'user_id' => 80000,
                'commodity_id' => $arrData['commodity2'],
                'warehouse_id' => 1,
                'container_id' => $container2->container_id,
                'storage_area' => Warehouse::AREA_RACK,
            ]),
        ];

        // 进行登陆
        $this->adminSignIn();
        // 查询一个sku
        $response = $this->get('/admin/warehouse-commodities?' . http_build_query([
                'barCode' => $arrData['commodity1']->SKU,
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(1, $content['data']['total']);

        //  查询多个sku
        $response = $this->get('/admin/warehouse-commodities?' . http_build_query([
                'barCode' => $arrData['commodity1']->SKU . ',' . $arrData['commodity2']->SKU,
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(2, $content['data']['total']);

        //  查询一个 barCode
        $response = $this->get('/admin/warehouse-commodities?' . http_build_query([
                'barCode' => $arrData['commodity1']->barCode,
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(1, $content['data']['total']);

        // 查询多个codeBar
        $response = $this->get('/admin/warehouse-commodities?' . http_build_query([
                'barCode' => $arrData['commodity1']->barCode . ',' . $arrData['commodity2']->barCode,
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(2, $content['data']['total']);
    }

    /**
     * 测试储位筛选
     */
    public function testIndexWithContainerFilter()
    {
        $commodity = factory(Commodity::class)->create([
            'SKU' => 'SKU_001',
            'barCode' => 'BARCODE_001',
            'user_id' => 80000,
        ]);
        $containerRack = factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        factory(WarehousesStorageCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $commodity->user_id,
            'commodity_id' => $commodity->id,
            'container_id' => $containerRack->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $containerStack = factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_STACK,
        ]);
        factory(WarehousesStorageCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $commodity->user_id,
            'commodity_id' => $commodity->id,
            'container_id' => $containerStack->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_STACK,
        ]);

        // 查询流通区、密集区 域，应当能查到；
        $response = $this->adminSignIn()->get('/admin/warehouse-commodities?' . http_build_query([
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
        ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(1, $content['data']['total']);

        $response = $this->adminSignIn()->get('/admin/warehouse-commodities?' . http_build_query([
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK,
        ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(1, $content['data']['total']);

        // 查询流通区 + 流通区储位，应当能查到：
        $response = $this->adminSignIn()->get('/admin/warehouse-commodities?' . http_build_query([
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => $containerRack->container_id
        ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(1, $content['data']['total']);

        // 查询流通区 + 密集区储位，应当查不到：
        $response = $this->adminSignIn()->get('/admin/warehouse-commodities?' . http_build_query([
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => $containerStack->container_id
        ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(0, $content['data']['total']);
    }
}
