<?php

namespace Tests\Feature\Http\Controllers\Home;

use App\Commodity;
use App\User;
use App\Warehouse;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Home/WarehouseCommoditiesController.php
 */
class WarehouseCommoditiesControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
        });
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
    }

    /**
     * @return void
     */
    public function testIndex()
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
        $container2 = factory(WarehousesStorage::class)->create([
            'commodity_id' => $arrData['commodity2']->id,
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
                'mounted_count' => 1,
                'released_at' => null,
            ]),
            'ware2' => factory(WarehousesStorageCommodity::class)->create([
                'user_id' => 80000,
                'commodity_id' => $arrData['commodity1'],
                'warehouse_id' => 1,
                'container_id' => $container1->container_id,
                'storage_area' => Warehouse::AREA_RACK,
                'mounted_count' => 2,
                'released_at' => null,
            ]),
            'ware3' => factory(WarehousesStorageCommodity::class)->create([
                'user_id' => 80000,
                'commodity_id' => $arrData['commodity2'],
                'warehouse_id' => 1,
                'container_id' => $container2->container_id,
                'storage_area' => Warehouse::AREA_RACK,
                'mounted_count' => 3,
                'released_at' => null,
            ]),
        ];

        // 进行登陆
        $user = User::query()->where(['id' => 80000])->first();
        $this->signIn($user);

        $bodyList = array(
            0 =>
                array(
                    'exportExcel' => true,
                    'language' => 'zh_CN',
                ),
        );

        // 一个没有库存的商品
        $commodityWithoutStorage = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        foreach ($bodyList as $body) {
            /**
             * url = /home/warehouse-commodities
             * method = HEAD
             * body = [{"exportExcel":"true","token":"eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwOi8vMTcyLjMxLjM2LjE5L2xvZ2luIiwiaWF0IjoxNjgxMTExMDM4LCJleHAiOjE2ODExOTc0MzgsIm5iZiI6MTY4MTExMTAzOCwianRpIjoiZklscVh0UnR2VklXVHBNaiIsInN1YiI6IjgyMTk5IiwicHJ2IjoiODdlMGFmMWVmOWZkMTU4MTJmZGVjOTcxNTNhMTRlMGIwNDc1NDZhYSJ9.-fjHFGWjAl0LkI5uWG7zNjMwz-u6J0ARaLQQ5ZrrPs4","language":"zh_CN"}]
             */
            $response = $this->json('GET', 'home/warehouse-commodities', $body);
            $response->assertStatus(200);
            $response->assertDownload();
            $expectedFileName = '80000-库存列表.csv';
            $response->assertHeader('Content-Disposition', 'attachment; filename="' . $expectedFileName . '"');
            // 应当把库存为0的产品也导出了
            $response->assertSeeText($commodityWithoutStorage->barCode);
            $response->assertSeeText($commodityWithoutStorage->SKU);
        }
    }

    /**
     * @return void
     */
    public function testBatch()
    {
        $warehouse = factory(Warehouse::class)->create();
        $user = User::query()->where(['id' => 80000])->first();
        $this->signIn($user);
        $commodity = factory(Commodity::class)->create();
        $container = factory(WarehousesStorage::class)->create([
            'warehouse_id' => $warehouse->id,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $warehousesStorageCommodity = factory(WarehousesStorageCommodity::class)->create([
            'user_id' => 80000,
            'warehouse_id' => $warehouse->id,
            'commodity_id' => $commodity->id,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => $container->container_id,
        ]);
        $bodyList = array(
            0 =>
                array(
                    'perPage' => '15',
                    'page' => '1',
                ),
            1 =>
                array(
                    'warehouseId' => $warehouse->id,
                    'perPage' => '15',
                    'page' => '1',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/warehouse-commodities/372563014131519488/batch
             * method = GET
             * body = [{"perPage":"15","page":"1"},{"warehouseId":"3","perPage":"15","page":"1"}]
             */
            $response = $this->json('GET', 'home/warehouse-commodities/' . $warehousesStorageCommodity->commodity_id . '/batch', $body);
            $response->assertStatus(200);
        }
    }
}
