<?php

namespace Http\Controllers\Home;

use App\Commodity;
use App\User;
use Tests\Unit\UnitTestCase;

class CommoditiesControllerTest extends UnitTestCase
{
    /**
     * @test
     * @group zpc-0604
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
        $response->assertStatus(400)->assertJson(['message' => '重量 必须在 0.01 到 999999.99 之间']);
    }
}
