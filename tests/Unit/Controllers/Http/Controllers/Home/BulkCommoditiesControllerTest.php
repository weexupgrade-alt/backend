<?php

namespace Http\Controllers\Home;

use App\BulkCommodity;
use App\BulkWarehouseInventoryLog;
use App\Commodity;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\Traits\SignIn;

class BulkCommoditiesControllerTest extends \Tests\TestCase
{
    use DatabaseTransactions;
    use SignIn;
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
        });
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
            'commodity1' => factory(BulkCommodity::class)->create([
                'SKU' => 'SKU_001',
                'barCode' => 'BARCODE_001',
                'user_id' => 80000,
            ]),
            'commodity2' => factory(BulkCommodity::class)->create([
                'SKU' => 'SKU_002',
                'barCode' => 'BARCODE_002',
                'user_id' => 80000,
            ]),
            'commodity3' => factory(BulkCommodity::class)->create([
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
        $response = $this->get('/bulk-service/commodities?' . http_build_query([
                'barCode' => $arrData['commodity1']->SKU,
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(1, $content['data']['total']);

        // 批量查询 SKU
        $response = $this->get('/bulk-service/commodities?' . http_build_query([
                'barCode' => $arrData['commodity1']->SKU . ',' . $arrData['commodity2']->SKU . ',' . $arrData['commodity3']->SKU,
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(3, $content['data']['total']);

        // 查询一个 barCode
        $response = $this->get('/bulk-service/commodities?' . http_build_query([
                'barCode' => $arrData['commodity1']->barCode,
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(1, $content['data']['total']);

        // 批量查询 SKU
        $response = $this->get('/bulk-service/commodities?' . http_build_query([
                'barCode' => $arrData['commodity1']->barCode . ',' . $arrData['commodity2']->barCode . ',' . $arrData['commodity3']->barCode,
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(3, $content['data']['total']);
    }
    public function testStorageQuery(): void
    {
        $arrData = [
            'commodity1' => factory(BulkCommodity::class)->create([
                'SKU' => 'SKU_001',
                'barCode' => 'BARCODE_001',
                'user_id' => 80000,
            ]),
            'commodity2' => factory(BulkCommodity::class)->create([
                'SKU' => 'SKU_002',
                'barCode' => 'BARCODE_002',
                'user_id' => 80000,
            ]),
            'commodity3' => factory(BulkCommodity::class)->create([
                'SKU' => 'SKU_003',
                'barCode' => 'BARCODE_003',
                'user_id' => 80000,
            ]),
        ];
        foreach ($arrData as $key => $commodity) {
            factory(BulkWarehouseInventoryLog::class)->create([
                'commodity_id' => $commodity->id,
            ]);
        }

        $user = User::query()->where(['id' => 80000])->first();
        $this->signIn($user);

        // 不存在 SKU
        $this->get(route('bulk.commodities.storage-records', [
                'multiSkuOrBarCode' => 'NOTEXIST',
        ]))->assertStatus(200)
        ->assertJsonFragment(['total' => 0]);

        // 查询一个 SKU
        $this->get(route('bulk.commodities.storage-records', [
                'multiSkuOrBarCode' => $arrData['commodity1']->SKU,
        ]))->assertStatus(200)
        ->assertJsonFragment(['total' => 1]);

        // 批量查询 SKU
        $this->get(route('bulk.commodities.storage-records', [
            'multiSkuOrBarCode' => $arrData['commodity1']->SKU . ',' . $arrData['commodity2']->SKU . ',' . $arrData['commodity3']->SKU,
        ]))->assertStatus(200)
        ->assertJsonFragment(['total' => 3]);

        // 查询一个 barCode
        $this->get(route('bulk.commodities.storage-records', [
            'multiSkuOrBarCode' => $arrData['commodity1']->barCode,
        ]))->assertStatus(200)
        ->assertJsonFragment(['total' => 1]);

        // 批量查询 barCode
        $this->get(route('bulk.commodities.storage-records', [
            'multiSkuOrBarCode' => $arrData['commodity1']->barCode . ',' . $arrData['commodity2']->barCode . ',' . $arrData['commodity3']->barCode,
        ]))->assertStatus(200)
        ->assertJsonFragment(['total' => 3]);
    }
    public function testStoreBulkCommodityFail()
    {
        $user = User::query()->where(['id' => 80000])->first();
        $this->signIn($user);
        $validData = [
            'state' => 'enabled',
            'hasBattery' => true,
            'barCode' => 'X0021',
            'SKU' => 'TOYSTRAPS',
            'category_id' => 20,
            'declareChineseName' => '玩具链',
            'declareEnglishName' => 'toys straps',
            'declareValue' => '1',
            'weight' => '100',
            'length' => '5',
            'width' => '10',
            'height' => '8',
            'image' => null,
        ];
        $dataList = [
            ['SKU' => 'TOYS'], // SKU 长度小于5
            ['barCode' => 'X002'], // 条码长度小于5
            ['barCode' => 'FkxJXPCheQ3xqbkTsXmDnuKPDjin483GMkbntGqG'], // 条码长度大于限制
        ];
        foreach ($dataList as $data) {
            $tmp = array_merge($validData, $data);
            $this->postJson(route('bulk.commodities.store'), $tmp)
                ->assertStatus(400);
        }
    }
    /**
     * 历史数据SKU或BarCode长度小于5的，仍然可以更新
     */
    public function testUpdateBulkCommoditySuccess()
    {
        $user = User::query()->where(['id' => 80000])->first();
        $commodityShortSKU = factory(BulkCommodity::class)->create([
                'SKU' => 'SKU',
                'user_id' => $user->id,
        ]);
        $commodityShortBarCode = factory(BulkCommodity::class)->create([
                'barCode' => 'BAR',
                'user_id' => $user->id,
        ]);
        $this->signIn($user);
        foreach ([$commodityShortSKU,$commodityShortBarCode] as $commodity) {
            $declareValue = $this->faker->randomNumber(2);
            $data = $commodity->toArray();
            $data['declareValue'] = $declareValue;
            $this->patchJson(route('bulk.commodities.update', ['commodity' => $commodity->id]), $data)
                ->assertStatus(200);
            $this->assertEquals($declareValue, $commodity->fresh()->declareValue);
        }
    }
}
