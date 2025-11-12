<?php

namespace Http\Controllers\Home;

use App\Commodity;
use App\User;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use Tests\old\Unit\UnitTestCase;

// @codingStandardsIgnoreStart
class CommoditiesControllerTest extends UnitTestCase
{
    public function testIndexLikeName(): void
    {
        factory(Commodity::class)->create([
            'declareChineseName' => '中文名称',
            'declareEnglishName' => 'english name',
            'user_id' => 80000,
        ]);
        // 进行登陆
        $user = User::query()->where(['id' => 80000])->first();
        $this->signIn($user);

        $response = $this->get('/home/commodities');
        $this->assertCount(1, $response->json()['data']['data']);

        // 进行搜索
        $response = $this->get('/home/commodities?' . http_build_query([
                'name' => '不相干的名称',
            ]));
        $this->assertCount(0, $response->json()['data']['data']);

        // 模糊搜索中文名称
        $response = $this->get('/home/commodities?' . http_build_query([
                'name' => '文名',
            ]));
        $this->assertCount(1, $response->json()['data']['data']);
        // 中文全称搜索
        $response = $this->get('/home/commodities?' . http_build_query([
                'name' => '中文名称',
            ]));
        $this->assertCount(1, $response->json()['data']['data']);

        // 英文模糊搜索
        $response = $this->get('/home/commodities?' . http_build_query([
                'name' => 'ish na',
            ]));
        $this->assertCount(1, $response->json()['data']['data']);
        // 英文全称搜索
        $response = $this->get('/home/commodities?' . http_build_query([
                'name' => 'english name',
            ]));
        $this->assertCount(1, $response->json()['data']['data']);
    }

    /**
     * @test
     * @group zpc-060411
     * @return void
     */
    public function testIndexBatchQuery(): void
    {
        // 在这里构造一些warehouse_entries表的数据用来测试，数据加上后使用admin来请求对应的接口加上批量查询的参数，然后断言返回的数据是否正确
        // 1. 构造数据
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
            'commodity3' => factory(Commodity::class)->create([
                'SKU' => 'SKU_003',
                'barCode' => 'BARCODE_003',
                'user_id' => 80000,
            ]),
        ];

        $commodity = $arrData['commodity1'];
        //对commodity1产品增加库存 10个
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

        $user = User::query()->where(['id' => 80000])->first();
        $this->signIn($user);
        /**
         * 根据barCode来查询
         */
        // 查询一个 SKU
        $response = $this->get('/home/commodities?' . http_build_query([
                'barCode' => $arrData['commodity1']->SKU,
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(1, $content['data']['total']);
        //验证返回的total_mounted_count是否一致
        $this->assertEquals(10, $content['data']['data'][0]['total_mounted_count']);
        $this->assertEquals($commodity->totalCountByWarehouse(1), $content['data']['data'][0]['total_mounted_count']);

        $response = $this->get('/home/commodities?' . http_build_query([
                'barCode' => $arrData['commodity2']->SKU,
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(1, $content['data']['total']);
        $this->assertEquals(0, $content['data']['data'][0]['total_mounted_count']);

        // 批量查询 SKU
        $response = $this->get('/home/commodities?' . http_build_query([
                'barCode' => $arrData['commodity1']->SKU . ',' . $arrData['commodity2']->SKU . ',' . $arrData['commodity3']->SKU,
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(3, $content['data']['total']);

        // 查询一个 barCode
        $response = $this->get('/home/commodities?' . http_build_query([
                'barCode' => $arrData['commodity1']->barCode,
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(1, $content['data']['total']);

        // 批量查询 SKU
        $response = $this->get('/home/commodities?' . http_build_query([
                'barCode' => $arrData['commodity1']->barCode . ',' . $arrData['commodity2']->barCode . ',' . $arrData['commodity3']->barCode,
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(3, $content['data']['total']);
    }

    public function testWidthErrorCommoditiesStore()
    {
        $user = User::query()->find(80000);
        $params = [
            "SKU" => $this->faker->regexify('/^\w{5}\d{2}(\_-){2}$/'),
            'declareEnglishName' => $this->faker->realText(20),
            'declareChineseName' => $this->faker->realText(20),
            'declareValue' => $this->faker->numerify('##'),
            'weight' => 9999999.99,
            'length' => $this->faker->numberBetween(1, 100),
            'height' => $this->faker->numberBetween(1, 1000),
            'width' => $this->faker->numberBetween(1, 1000),
            'category_id' => $this->faker->numberBetween(1, 100),
        ];
        $response = $this->signIn($user)->postJson("home/commodities", $params);
        $response->assertStatus(400)->assertJson(['message' => '重量必须在 0.01 到 999999.99 之间']);
    }
}
// @codingStandardsIgnoreEnd
