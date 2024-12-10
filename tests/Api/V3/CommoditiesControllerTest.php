<?php

namespace Tests\Http\Controllers\Api\V3;

use App\Commodity;
use App\User;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

class CommoditiesControllerTest extends FeatureTestCase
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
     * @group v3
     * 产品列表
     */
    public function testIndex()
    {
        $commodity = factory(Commodity::class)->create(['user_id' => 80000]);
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/commodities', [//Mabang
            'erpName' => User::ERP_MABANG,
            'name' => $commodity->declareChineseName
        ]);
        $response->assertStatus(200);
        $total = $response->json("total");
        $this->assertEquals(1, $total);

        //验证declareEnglishName
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/commodities', [
            'erpName' => User::ERP_MABANG,
            'name' => $commodity->declareEnglishName
        ]);
        $response->assertStatus(200);
        $total = $response->json("total");
        $this->assertEquals(1, $total);
    }

    /**
     * @group v3
     * 仓库列表
     * /api/v3/warehouses
     */
    public function testWarehouses()
    {
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/warehouses', [
            'erpName' => User::ERP_MABANG
        ]);
        $response->assertStatus(200);
    }

    /**
     * @group v3
     * 可用渠道
     * /api/v3/shipping-channels
     */
    public function testShippingChannels()
    {
        //erpName key warehouseId
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/shipping-channels', [
            'erpName' => User::ERP_MABANG,
            'warehouseId' => 1
        ]);
        $response->assertStatus(200);
        //验证返回的数据
        $response->assertJsonStructure([
            '*' => [
                'key',
                'name'
            ]
        ]);
    }

    /**
     * @group v3
     * 产品详情
     * /api/v3/commodities/{key}
     * erpName
     */
    public function testShow()
    {
        $commodity = factory(Commodity::class)
            ->create(['user_id' => 80000, 'SKU' => 'TOYTOY_11']);
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/commodities/' . $commodity->key, [
            'erpName' => User::ERP_MABANG
        ]);
        $response->assertStatus(200);
        $total = $response->json("total");
        $this->assertEquals(1, $total);
    }

    /**
     * @gourp v3
     * /api/v3/commodities/{key}/stockInfo
     * 查询库存产品详情
     * warehouseId
     * erpName
     */
    public function testStockInfo()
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
        ])->json('GET', 'api/v3/commodities/' . $commodity->barCode . '/stockInfo', [
            'erpName' => User::ERP_MABANG,
            'warehouseId' => 1
        ]);
        $response->assertStatus(200);
        $res = $response->json();
        $this->assertEquals(11, $res[0]['totalCount']);
        $this->assertFalse(isset($res[0]['availableCount']));
    }

    /**
     * @group v3
     * /api/v3/commodity-stock-infos
     * 查询库存产品列表
     * warehouseId
     * erpName
     */
    public function testStockInfoList()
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

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', 'api/v3/commodity-stock-infos', [
            'erpName' => User::ERP_MABANG,
            'warehouse_id' => 1
        ]);
        $response->assertStatus(200);
        $total = $response->json("total");
        $this->assertEquals(1, $total);
        $res = $response->json();
        $this->assertEquals(10, $res['data'][0]['totalCount']);
        $this->assertFalse(isset($res[0]['availableCount']));
    }
}
