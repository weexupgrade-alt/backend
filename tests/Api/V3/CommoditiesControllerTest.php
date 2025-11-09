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
use Illuminate\Support\Str;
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

    /**
     * test 创建成功产品
     */
    public function testCreateCommoditySuccessfully()
    {
        $postJson = [
            "erpName" => "Other",
            "state" => "enabled",
            "hasBattery" => true,
            "barCode" => Str::random(6),
            "SKU" => Str::random(6),
            "categoryId" => 3,
            "declareChineseName" => "中文名称",
            "declareEnglishName" => "English名称",
            "description" => "描述",
            "declareValue" => "8.88",
            "weight" => "1.01",
            "length" => "2",
            "width" => "3",
            "height" => "4",
            "platformSKU" => "pingtai-sku",
            "hsCode" => "hsCode",
            "provenance" => "中国产",
            "imageBase64" => base64_encode(file_get_contents(base_path('tests/files/test.png'))),
            "url" => "https://zipto.cn",
            "lowerThan" => "888"
        ];

        $response = $this->withHeaders([
            'Authorization' => 'Bearer ' . $this->user->api_token
        ])->json('POST', $this->commoditiesUrl, $postJson);

        $response->assertStatus(200);
        // 查询是否创建成功
        $commodity = Commodity::where('SKU', $postJson['SKU'])
            ->where('user_id', $this->user->id)
            ->first();
        $this->assertEquals($postJson['SKU'], $commodity->SKU);
        $this->assertEquals($postJson['barCode'], $commodity->barCode);
        $this->assertEquals($postJson['declareChineseName'], $commodity->declareChineseName);
        $this->assertEquals($postJson['declareEnglishName'], $commodity->declareEnglishName);
        $this->assertEquals($postJson['declareValue'], $commodity->declareValue);
        $this->assertEquals($postJson['weight'], $commodity->weight);
        $this->assertEquals(bcadd($postJson['height'], '0', 2), $commodity->length);
        $this->assertEquals(bcadd($postJson['width'], '0', 2), $commodity->width);
        $this->assertEquals(bcadd($postJson['length'], '0', 2), $commodity->height);
        $this->assertEquals($postJson['state'], $commodity->state);
        $this->assertEquals($postJson['hasBattery'], $commodity->hasBattery);
        $this->assertEquals($postJson['description'], $commodity->description);
        $this->assertEquals($postJson['platformSKU'], $commodity->platformSKU);
        $this->assertEquals($postJson['hsCode'], $commodity->hsCode);
        $this->assertEquals($postJson['provenance'], $commodity->provenance);
        $this->assertEquals($postJson['url'], $commodity->url);
        $this->assertEquals($postJson['lowerThan'], $commodity->lower_than);
        $this->assertEquals($this->user->id, $commodity->user_id);
        $this->assertEquals($postJson['categoryId'], $commodity->category_id);
        $this->assertTrue(Str::startsWith($commodity->image, 'commodities/'));
    }

    /**
     * test 创建产品时字段校验失败
     *
     * @group v331
     */
    public function testCreateCommodityValidationError()
    {
        $postJsonError = [
            // 故意遗漏必填项，比如 SKU、declareChineseName 等
            "state" => [
                'value' => "invalid_state", // 非法值
                'message' => '状态必须是 enabled 或 disabled'
            ],
            "hasBattery" => [
                'value' => "invalid_hasBattery", // 非法值
                'message' => '选定的 是否带电池 是无效的'
            ],
            "declareValue" => [
                'value' => "99999999999999", // 非法值
                'message' => '申报价值必须在 0.01 到 999999.99 之间'
            ],
            "weight" => [
                'value' => "invalid_weight", // 非法值
                'message' =>'重量必须是数值'
            ],
            "categoryId" => [
                'value' => "invalid_categoryId", // 非法值
                'message' => 'category id 必须是个整数'
            ],
            "declareChineseName" => [
                'value' => "invalid\ndeclareChineseName", // 含非法字符
                'message' => '中文申报名称不能包含特殊字符'
            ],
            "declareEnglishName" => [
                'value' => "invalid\ndeclareEnglishName", // 含非法字符
                'message' => '英文申报名称不能包含特殊字符'
            ],
            "url" => [
                'value' => "invalid_url", // 非法 URL
                'message' => '网络地址 无效的格式'
            ],
            "imageBase64" => [
                'value' => "invalid_imageBase64", // 含非法字符
                'message' => '图片必须是 jpg、jpeg、gif、bmp、png 或 pdf 文件的合法 Base64 编码，允许合法范围（ [A–Z], [a–z], [0–9], +, /、可选末尾最多两个 =、字符串总长度必须是 4 的倍数）'
            ],
            "lowerThan" =>  [
                'value' => "invalid_lowerThan", // 含非法字符
                'message' => 'lower than 必须是个整数'
            ]
        ];
        // 正确的
        $postJson = [
            "erpName" => "Other",
            "state" => "enabled",
            "hasBattery" => true,
            "barCode" => Str::random(6),
            "SKU" => Str::random(6),
            "categoryId" => 3,
            "declareChineseName" => "中文名称",
            "declareEnglishName" => "English名称",
            "description" => "描述",
            "declareValue" => "8.88",
            "weight" => "1.01",
            "length" => "2",
            "width" => "3",
            "height" => "4",
            "platformSKU" => "pingtai-sku",
            "hsCode" => "hsCode",
            "provenance" => "中国产",
            "imageBase64" => base64_encode(file_get_contents(base_path('tests/files/test.png'))),
            "url" => "https://zipto.cn",
            "lowerThan" => "888"
        ];
        foreach ($postJsonError as $key => $value)
        {
            // 将错误的值赋给正确的字段
            $postJsonArr = $postJson;
            $postJsonArr[$key] = $value['value'];
            $response = $this->withHeaders([
                'Authorization' => 'Bearer ' . $this->user->api_token
            ])->json('POST', $this->commoditiesUrl, $postJsonArr);
            $response->assertStatus(400);
            // 断言 message
            $this->assertEquals($value['message'], $response->json('message'));
        }
    }
}
// @codingStandardsIgnoreEnd
