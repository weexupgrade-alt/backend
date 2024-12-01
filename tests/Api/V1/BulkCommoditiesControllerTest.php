<?php

namespace Tests\Http\Controllers\Api\V1;

use App\Commodity;
use App\WarehouseStorageBox;
use App\User;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

class BulkCommoditiesControllerTest extends FeatureTestCase
{
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $this->user = User::find(80000);
        $this->user->api_token = str_random(10);
        $this->user->save();
    }

    /**
     * @group remove-like
     */
    public function testIndex()
    {
        $commodity = factory(Commodity::class)->create(['user_id' => 80000]);
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v1/bulk-commodities', [
            'erp_name' => User::ERP_MABANG,
            'name' => $commodity->declareChineseName
        ]);
        $response->assertStatus(200);
        $total = $response->json("total");
        $this->assertEquals(1, $total);

        //验证declareEnglishName
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v1/bulk-commodities', [
            'erp_name' => User::ERP_MABANG,
            'name' => $commodity->declareEnglishName
        ]);
        $response->assertStatus(200);
        $total = $response->json("total");
        $this->assertEquals(1, $total);
    }


    /**
     * @return void
     * @group testStockInfoSuccess
     */
    public function testStockInfoSuccess()
    {
        $commodity = factory(Commodity::class)->create(['user_id' => 80000]);
        $container = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $commodity->id,
        ]);
        $storageBox = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container->id,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        factory(WarehouseStorageBoxCommodity::class)->create([
            'user_id' => $commodity->user_id,
            'warehouse_id' => $container->warehouse_id,
            'commodity_id' => $commodity->id,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => $container->container_id,
            'mounted_count' => 11,
            'box_id' => $storageBox->id,
        ]);
        $commodity->addWarehouseMountedCount(11, 1);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v2/commodities/' . $commodity->barCode . '/stockInfo', [
            'erp_name' => User::ERP_MABANG,
            'warehouse_id' => 1
        ]);
        $response->assertStatus(200);
        $res = $response->json();
        $this->assertEquals(11, $res[0]['totalCount']);
        $this->assertFalse(isset($res[0]['availableCount']));

        //验证大宗的接口有保留
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v2/bulk-commodities/' . $commodity->barCode . '/stockInfo', [
            'erp_name' => User::ERP_MABANG,
            'warehouse_id' => 1
        ]);
        $response->assertStatus(200);
        $res = $response->json();
        $this->assertEquals(11, $res[0]['totalCount']);
        $this->assertEquals(11, $res[0]['availableCount']);
    }

    /**
     * @return void
     * @group testStockInfoListSuccess
     */
    public function testStockInfoListSuccess()
    {
        $commodity = factory(Commodity::class)->create(['user_id' => 80000]);
        $container = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $commodity->id,
        ]);
        $storageBox = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container->id,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        factory(WarehouseStorageBoxCommodity::class)->create([
            'user_id' => $commodity->user_id,
            'warehouse_id' => $container->warehouse_id,
            'commodity_id' => $commodity->id,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => $container->container_id,
            'mounted_count' => 10,
            'box_id' => $storageBox->id,
        ]);
        $commodity->addWarehouseMountedCount(10, 1);

        //验证大宗的接口有保留
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v2/commodity-stock-infos', [
            'erp_name' => User::ERP_MABANG,
            'warehouse_id' => 1
        ]);
        $response->assertStatus(200);
        $total = $response->json("total");
        $this->assertEquals(1, $total);
        $res = $response->json();
        $this->assertEquals(10, $res['data'][0]['totalCount']);
        $this->assertFalse(isset($res[0]['availableCount']));


        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v2/bulk-commodity-stock-infos', [
            'erp_name' => User::ERP_MABANG,
            'warehouse_id' => 1
        ]);
        $response->assertStatus(200);
        $total = $response->json("total");
        $this->assertEquals(1, $total);
        $res = $response->json();
        $this->assertEquals(10, $res['data'][0]['totalCount']);
        $this->assertEquals(10, $res['data'][0]['availableCount']);
    }
}
