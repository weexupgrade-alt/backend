<?php

namespace Tests\Feature\Admin;

use App\Commodity;
use App\CommodityWarehouse;
use App\WarehouseStorageBox;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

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
        $storage1 = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'storage_area' => Warehouse::AREA_RACK,
            'warehouse_id' => 1,
        ]);
        $storageBox1 = factory(WarehouseStorageBox::class)->create([
            'container_id' => $storage1->id,
        ]);
        factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $commodity->user_id,
            'commodity_id' => $commodity->id,
            'container_id' => $storage1->container_id,
            'warehouse_id' => $storage1->warehouse_id,
            'storage_area' => $storage1->storage_area,
            'released_at' => null,
            'box_id' => $storageBox1->id,
        ]);
        $storage2 = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'storage_area' => Warehouse::AREA_RACK,
            'warehouse_id' => 1,
        ]);
        $storageBox2 = factory(WarehouseStorageBox::class)->create([
            'container_id' => $storage2->id,
        ]);
        factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $commodity->user_id,
            'commodity_id' => $commodity->id,
            'container_id' => $storage2->container_id,
            'warehouse_id' => $storage2->warehouse_id,
            'storage_area' => $storage2->storage_area,
            'released_at' => null,
            'box_id' => $storageBox2->id,
        ]);

        $response = $this->adminSignIn()->json('GET', 'admin/scattered-put-away', [
            'barCode' => $commodity->barCode,
            'commit' => 'commit',
        ]);
        $response->assertOk();
        // 看到库存总量
        $this->assertEquals(200, $response->json('data.commodity.sum_mounted_count'));
    }
}
