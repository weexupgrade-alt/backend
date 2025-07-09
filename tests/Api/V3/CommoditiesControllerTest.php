<?php

namespace Tests\Http\Controllers\Api\V3;

use App\Commodity;
use App\User;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use Database\Seeders\TestingSeeder;
use Database\Seeders\UsersERPNamesSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

// @codingStandardsIgnoreStart
class CommoditiesControllerTest extends FeatureTestCase
{
    use WithFaker;

    protected string $commoditiesUrl = 'api/v3/commodities';
    protected string $commoditiesPutUrl = 'api/v3/commodities/';
    protected string $warehousesUrl = 'api/v3/warehouses';
    protected string $shippingUrl = 'api/v3/shipping-channels';
    protected string $stockInfoUrl = '/api/v3/warehouse-storages/stocks';
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $this->user = User::find(80000);
        $this->user->api_token = str_random(10);
        $this->user->erp_names = UsersERPNamesSeeder::userERPList('testing')['80000'];
        $this->user->save();
    }

    /**
     * @group v3
     * 产品列表
     */
    public function testIndex()
    {
        $commodity = factory(Commodity::class)->create(['user_id' => 80000,'state' => 'enabled']);
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', $this->commoditiesUrl, [
            'erpName'   => 'Other',
            'name'      => $commodity->declareChineseName,
            'barCodeOrSKU'   => (string)$commodity->barCode,
            'isEnabled' => 'enabled',
        ]);
        $response->assertStatus(200);
        $responseData = json_decode($response->content(), true);
        $this->assertEquals(1, $responseData['data']['total']);

        //验证declareEnglishName
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', $this->commoditiesUrl, [
            'erpName' => 'Other',
            'name' => $commodity->declareEnglishName
        ]);
        $response->assertStatus(200);
        $responseData = json_decode($response->content(), true);
        $this->assertEquals(1, $responseData['data']['total']);
        //不传erpName
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', $this->commoditiesUrl, [
            'name' => $commodity->declareEnglishName
        ]);
        $response->assertStatus(400);
        //客户 80000 未开通该ERP, 请联系客服
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', $this->commoditiesUrl, [
            'erpName' => 'test',
            'name' => $commodity->declareEnglishName
        ]);
        $response->assertStatus(400);
        $responseData = json_decode($response->content(), true);
        $this->assertEquals('客户 80000 未开通该ERP, 请联系客服', $responseData['message']);
    }

    /**
     * @group v3
     * 产品列表查询 limit 不能超过 100
     */
    public function testIndexLimit()
    {
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', $this->commoditiesUrl, [
            'erpName' => 'Other',
            'limit' => 101
        ]);
        $response->assertStatus(400);
        $responseData = json_decode($response->content(), true);
        $this->assertEquals('limit参数最大值为100', $responseData['message']);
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
        ])->json('GET', $this->warehousesUrl, [
            'erpName' => 'Other',
        ]);
        $response->assertStatus(200);
        //不传erpName
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', $this->warehousesUrl);
        $response->assertStatus(400);
        //客户 80000 未开通该ERP, 请联系客服
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', $this->warehousesUrl, [
            'erpName' => 'test',
        ]);
        $response->assertStatus(400);
        $responseData = json_decode($response->content(), true);
        $this->assertEquals('客户 80000 未开通该ERP, 请联系客服', $responseData['message']);
    }

    /**
     * @group v3
     * 仓库列表查询 limit 不能超过 100
     */
    public function testWarehousesLimit()
    {
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', $this->warehousesUrl, [
            'erpName' => 'Other',
            'limit' => 101
        ]);
        $response->assertStatus(400);
        $responseData = json_decode($response->content(), true);
        $this->assertEquals('limit参数最大值为100', $responseData['message']);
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
        ])->json('GET', $this->shippingUrl, [
            'erpName' => 'Other',
            'warehouseId' => 1,
            'shippingChannelKey' => 'ZIPTO_EXP'
        ]);
        $response->assertStatus(200);
        //不传erpName
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', $this->shippingUrl, [
            'warehouseId' => 1
        ]);
        $response->assertStatus(400);
        //客户 80000 未开通该ERP, 请联系客服
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', $this->shippingUrl, [
            'erpName' => 'test',
            'warehouseId' => 1
        ]);
        $response->assertStatus(400);
        $responseData = json_decode($response->content(), true);
        $this->assertEquals('客户 80000 未开通该ERP, 请联系客服', $responseData['message']);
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
        ])->json('GET', $this->commoditiesPutUrl . $commodity->SKU, [
            'erpName' => 'Other'
        ]);
        $response->assertStatus(200);
        $resData = $response->json('data');
        $this->assertEquals($commodity->SKU, $resData['SKU']);
        //不传erpName
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', $this->commoditiesPutUrl . $commodity->SKU);
        $response->assertStatus(400);
        $resMessage = $response->json('message');
        $this->assertEquals('ERP名称必须填写', $resMessage);
        //客户 80000 未开通该ERP, 请联系客服
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', $this->commoditiesPutUrl . $commodity->SKU, [
            'erpName' => 'test'
        ]);
        $response->assertStatus(400);
        $resMessage = $response->json('message');
        $this->assertEquals('客户 80000 未开通该ERP, 请联系客服', $resMessage);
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
        ])->json('GET', $this->stockInfoUrl . '/' . $commodity->barCode, [
            'erpName' => 'Other',
            'warehouseId' => 1
        ]);
        $response->assertStatus(200);
        $responseData = json_decode($response->content(), true);
        $this->assertEquals($commodity->barCode, $responseData['data']['barCode']);
        //查一个不存在的商品
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', $this->stockInfoUrl . '/123456', [
            'erpName' => 'Other',
            'warehouseId' => 1
        ]);
        $response->assertStatus(422);
        $responseData = $response->json('message');
        $this->assertEquals('未找到产品', $responseData);
        //不传erpName
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', $this->stockInfoUrl . '/' . $commodity->barCode, [
            'warehouseId' => 1
        ]);
        $response->assertStatus(400);
        //客户 80000 未开通该ERP, 请联系客服
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', $this->stockInfoUrl . '/' . $commodity->barCode, [
            'erpName' => 'test',
            'warehouseId' => 1
        ]);
        $response->assertStatus(400);
        $responseData = json_decode($response->content(), true);
        $this->assertEquals('客户 80000 未开通该ERP, 请联系客服', $responseData['message']);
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
        $commodity2 = factory(Commodity::class)->create(['user_id' => 80000]);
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
        ])->json('GET', $this->stockInfoUrl, [
            'erpName' => 'Other',
            'warehouseId' => 1,
            'isEnabled' => 'enabled',
            'multiSkuOrBarCode' => "$commodity->barCode,$commodity2->barCode",
            "name" => $commodity->declareChineseName,
        ]);
        $response->assertStatus(200);
        $responseData = $response->json('data');
        $this->assertEquals(1, $responseData['total']);
        //不传erpName
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', $this->stockInfoUrl, [
            'warehouseId' => 1
        ]);
        $response->assertStatus(400);
        //客户 80000 未开通该ERP, 请联系客服
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', $this->stockInfoUrl, [
            'erpName' => 'test',
            'warehouseId' => 1
        ]);
        $response->assertStatus(400);
        $responseData = json_decode($response->content(), true);
        $this->assertEquals('客户 80000 未开通该ERP, 请联系客服', $responseData['message']);
    }

    /**
     * @group v3
     * 库存产品列表查询 limit 不能超过 100
     */
    public function testStockInfoListLimit()
    {
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('GET', $this->stockInfoUrl, [
            'erpName' => 'Other',
            'warehouseId' => 1,
            'limit' => 101
        ]);
        $response->assertStatus(400);
        $responseData = json_decode($response->content(), true);
        $this->assertEquals('limit参数最大值为100', $responseData['message']);
    }

    /**
     * @return void
     * @group v3
     * 设置用户的默认仓库
     */
    public function testSetDefault()
    {
        $warehouseId = factory(Warehouse::class)->create()->id;
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('PUT', 'api/v3/warehouses/set-default', [
            'erpName' => 'Other',
            'warehouseId' => $warehouseId
        ]);
        $response->assertStatus(200);
        //不传erpName
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('PUT', 'api/v3/warehouses/set-default', [
            'warehouseId' => 1
        ]);
        $response->assertStatus(400);
        //客户 80000 未开通该ERP, 请联系客服
        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('PUT', 'api/v3/warehouses/set-default', [
            'erpName' => 'test',
            'warehouseId' => 1
        ]);
        $response->assertStatus(400);
        $responseData = json_decode($response->content(), true);
        $this->assertEquals('客户 80000 未开通该ERP, 请联系客服', $responseData['message']);
    }
}
// @codingStandardsIgnoreEnd
