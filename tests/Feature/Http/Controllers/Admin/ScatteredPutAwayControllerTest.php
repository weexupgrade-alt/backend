<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\Commodity;
use App\CommodityWarehouse;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

/**
 * original_file = /www/zipto/app/Http/Controllers/Admin/ScatteredPutAwayController.php
 */
class ScatteredPutAwayControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;


    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $this->mockMessageServer();
    }

    /**
     * @return void
     */
    public function testIndex()
    {
        $commodity = factory(Commodity::class)->create();
        factory(CommodityWarehouse::class)->create([
            'commodity_id' => $commodity->id,
        ]);
        factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'storage_area' => Warehouse::AREA_RACK,
            'warehouse_id' => 1,
        ]);
        $bodyList = array(
            0 =>
                array(
                    'barCode' => $commodity->barCode,
                    'commit' => 'commit',
                ),
        );
        foreach ($bodyList as $body) {
            /**
             * url = /admin/scattered-put-away
             * method = GET
             * body = [{"barCode":"8159500006","commit":"commit"}]
             */
            $response = $this->adminSignIn()->json('GET', 'admin/scattered-put-away', $body);
            $response->assertStatus(200);
        }
    }

    /**
     * @group test
     * @return void
     */
//    public function testUpdate()
//    {
//        $commodity = factory(Commodity::class)->create();
//        $warehousesStorage = factory(WarehousesStorage::class)->create([
//            'commodity_id' => $commodity->id,
//            'storage_area' => Warehouse::AREA_RACK,
//            'warehouse_id' => 1,
//        ]);
//        factory(WarehousesStorageCommodity::class)->create([
//            'count' => 1,
//            'container_id' => $warehousesStorage->container_id,
//            'commodity_id' => $commodity->id,
//            'warehouse_id' => 1,
//            'mounted_count' => 10,
//            'storage_area' => Warehouse::AREA_RACK,
//        ]);
//        $bodyList = array(
//            0 =>
//                array(
//                    'change-method' => 'deduce',
//                    'quantity' => 1,
//                ),
//        );
//        foreach ($bodyList as $body) {
//            /**
//             * url = /admin/scattered-put-away/117780
//             * method = PATCH
//             * body = [{"change-method":"deduce","quantity":1}]
//             */
//            $response = $this->adminSignIn()->json('PATCH', 'admin/scattered-put-away/' . $commodity->id, $body);
//            $response->assertStatus(200);
//        }
//    }

//    public function testUpdateWithWrongNumber()
//    {
//        $commodity = factory(Commodity::class)->create();
//        $warehousesStorage = factory(WarehousesStorage::class)->create([
//            'commodity_id' => $commodity->id,
//            'storage_area' => Warehouse::AREA_RACK,
//            'warehouse_id' => 1,
//        ]);
//        factory(WarehousesStorageCommodity::class)->create([
//            'count' => 1,
//            'container_id' => $warehousesStorage->container_id,
//            'commodity_id' => $commodity->id,
//            'warehouse_id' => 1,
//            'mounted_count' => 10,
//            'storage_area' => Warehouse::AREA_RACK,
//        ]);
//        $this->adminSignIn()->json('PATCH', 'admin/scattered-put-away/' . $commodity->id, [
//            'change-method' => 'deduce',
//            'quantity' => 0,
//        ])->assertStatus(400);
//        $this->adminSignIn()->json('PATCH', 'admin/scattered-put-away/' . $commodity->id, [
//            'change-method' => 'deduce',
//            'quantity' => 'abc',
//        ])->assertStatus(400);
//    }
}
