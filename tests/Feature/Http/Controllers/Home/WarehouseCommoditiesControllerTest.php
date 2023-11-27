<?php

namespace Tests\Feature\Http\Controllers\Home;

use App\Commodity;
use App\Warehouse;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Home/WarehouseCommoditiesController.php
 */
class WarehouseCommoditiesControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;


    /**
     * @return void
     */
    public function testIndex()
    {
        $this->hostUserLoginBefore();
        $bodyList = array(
            0 =>
                array(
                    'exportExcel' => 'true',
                    'language' => 'zh_CN',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /home/warehouse-commodities
             * method = HEAD
             * body = [{"exportExcel":"true","token":"eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJpc3MiOiJodHRwOi8vMTcyLjMxLjM2LjE5L2xvZ2luIiwiaWF0IjoxNjgxMTExMDM4LCJleHAiOjE2ODExOTc0MzgsIm5iZiI6MTY4MTExMTAzOCwianRpIjoiZklscVh0UnR2VklXVHBNaiIsInN1YiI6IjgyMTk5IiwicHJ2IjoiODdlMGFmMWVmOWZkMTU4MTJmZGVjOTcxNTNhMTRlMGIwNDc1NDZhYSJ9.-fjHFGWjAl0LkI5uWG7zNjMwz-u6J0ARaLQQ5ZrrPs4","language":"zh_CN"}]
             */
            $response = $this->json('GET', 'home/warehouse-commodities', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @return void
     */
    public function testBatch()
    {
        $warehouse = factory(Warehouse::class)->create();
        $this->hostUserLoginBefore();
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
