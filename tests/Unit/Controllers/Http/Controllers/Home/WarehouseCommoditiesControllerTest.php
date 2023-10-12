<?php

namespace Http\Controllers\Home;

use App\Commodity;
use App\User;
use App\Warehouse;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Traits\SignIn;

class WarehouseCommoditiesControllerTest extends \Tests\TestCase
{
    // 重置数据
    use DatabaseTransactions;

    // 方便登陆
    use SignIn;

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
        ];

        // 这里的构造数据需要加上储位信息
        // 构造储位信息
        $storage1 = WarehousesStorage::query()
            ->where('warehouse_id', 1)
            ->where('storage_area', Warehouse::AREA_RACK)
            ->whereNull('commodity_id')
            ->first();
        $storage1->commodity_id = $arrData['commodity1']->id;
        $storage1->save();

        $storage2 = WarehousesStorage::query()
            ->where('warehouse_id', 1)
            ->where('storage_area', Warehouse::AREA_RACK)
            ->whereNull('commodity_id')
            ->first();
        $storage2->commodity_id = $arrData['commodity2']->id;
        $storage2->save();

        $arrWarehouseData = [
            'ware1' => factory(WarehousesStorageCommodity::class)->create([
                'user_id' => 80000,
                'commodity_id' => $arrData['commodity1']->id,
                'warehouse_id' => 1,
                'container_id' => $storage1->container_id,
                'storage_area' => Warehouse::AREA_RACK,
            ]),
            'ware2' => factory(WarehousesStorageCommodity::class)->create([
                'user_id' => 80000,
                'commodity_id' => $arrData['commodity2']->id,
                'warehouse_id' => 1,
                'container_id' => $storage2->container_id,
                'storage_area' => Warehouse::AREA_RACK,
            ]),
        ];

        // 进行登陆
        $user = User::query()->where(['id' => 80000])->first();
        $this->signIn($user);

        // 查询一个sku
        $response = $this->get('/home/warehouse-commodities?' . http_build_query([
                'barCode' => $arrData['commodity1']->SKU,
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(1, $content['data']['total']);

        //  查询多个sku
        $response = $this->get('/home/warehouse-commodities?' . http_build_query([
                'barCode' => $arrData['commodity1']->SKU . ',' . $arrData['commodity2']->SKU,
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(2, $content['data']['total']);

        //  查询一个 barCode
        $response = $this->get('/home/warehouse-commodities?' . http_build_query([
                'barCode' => $arrData['commodity1']->barCode,
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(1, $content['data']['total']);

        // 查询多个codeBar
        $response = $this->get('/home/warehouse-commodities?' . http_build_query([
                'barCode' => $arrData['commodity1']->barCode . ',' . $arrData['commodity2']->barCode,
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(2, $content['data']['total']);
    }
}
