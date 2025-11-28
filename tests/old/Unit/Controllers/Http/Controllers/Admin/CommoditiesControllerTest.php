<?php

namespace Http\Controllers\Admin;

use App\Commodity;
use App\CommodityDiscardRecord;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\TestCase;
use Tests\old\Traits\SignIn;

// @codingStandardsIgnoreStart
class CommoditiesControllerTest extends TestCase
{
    use DatabaseTransactions;
    use SignIn;

public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
        });
    }

    public function testIndexLikeName(): void
    {
        $commodity = factory(Commodity::class)->create([
            'declareChineseName' => '中文名称',
            'declareEnglishName' => 'english name',
        ]);
        // 进行登陆
        $this->adminSignIn();

        $response = $this->get('/admin/commodities');
        $this->assertCount(1, $response->json()['data']['data']);

        // 进行搜索
        $response = $this->get('/admin/commodities?' . http_build_query([
                'name' => '不相干的名称',
        ]));
        $this->assertCount(0, $response->json()['data']['data']);

        // 模糊搜索中文名称
        $response = $this->get('/admin/commodities?' . http_build_query([
            'name' => '文名',
        ]));
        $this->assertCount(1, $response->json()['data']['data']);
        // 中文全称搜索
        $response = $this->get('/admin/commodities?' . http_build_query([
                'name' => '中文名称',
            ]));
        $this->assertCount(1, $response->json()['data']['data']);

        // 英文模糊搜索
        $response = $this->get('/admin/commodities?' . http_build_query([
                'name' => 'ish na',
            ]));
        $this->assertCount(1, $response->json()['data']['data']);
        // 英文全称搜索
        $response = $this->get('/admin/commodities?' . http_build_query([
                'name' => 'english name',
            ]));
        $this->assertCount(1, $response->json()['data']['data']);
    }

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

        // 进行登陆
        $this->adminSignIn();
        /**
         * 根据barCode来查询
         */
        // 查询一个 SKU
        $response = $this->get('/admin/commodities?' . http_build_query([
                'barCode' => $arrData['commodity1']->SKU,
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(1, $content['data']['total']);

        // 批量查询 SKU
        $response = $this->get('/admin/commodities?' . http_build_query([
                'barCode' => $arrData['commodity1']->SKU . ',' . $arrData['commodity2']->SKU . ',' . $arrData['commodity3']->SKU,
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(3, $content['data']['total']);

        // 查询一个 barCode
        $response = $this->get('/admin/commodities?' . http_build_query([
                'barCode' => $arrData['commodity1']->barCode,
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(1, $content['data']['total']);

        // 批量查询 barCode
        $response = $this->get('/admin/commodities?' . http_build_query([
                'barCode' => $arrData['commodity1']->barCode . ',' . $arrData['commodity2']->barCode . ',' . $arrData['commodity3']->barCode,
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(3, $content['data']['total']);
    }

    public function testDiscardRecords()
    {
        // 测试 hasFullDataAccess
        $commodityDsicardRecord = factory(CommodityDiscardRecord::class)->create([
            'user_id' => '80000',
            'warehouse_id' => '1',
            'container' => 'rack-86;',
            'tracking' => '81224',
            'barCode' => 'test-barcode',
        ]);

        $response = $this->adminSignIn()->json('GET', route('admin.commodities.discard-records'), [
            'user_id' => $commodityDsicardRecord->user_id,
            'warehouseId' => $commodityDsicardRecord->warehouse_id,
            'container' => '86',
            'tracking' => $commodityDsicardRecord->tracking,
            'multiSkuOrBarCode' => $commodityDsicardRecord->barCode,
        ]);
        $response->assertStatus(200);
        $response->assertSee($commodityDsicardRecord->id);
    }
}
// @codingStandardsIgnoreEnd
