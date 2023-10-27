<?php

namespace Http\Controllers\Admin\WarehouseEntriesControllerTest;

use App\AdminUser;
use App\Commodity;
use App\Helper;
use App\RecommendWarehouseStorage;
use App\Services\Inventory\StorageManager\ShelvesManager;
use App\Warehouse;
use App\WarehouseEntriesStocktake;
use App\WarehouseEntriesStocktakeItem;
use App\WarehouseEntry;
use App\WarehousesStorage;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use LogicException;
use Tests\TestCase;
use Tests\Traits\SignIn;

class ShelvesStorageInfoTest extends TestCase
{
    use DatabaseTransactions;
    use SignIn;


    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
        });
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
        $this->artisan('migrate');
    }

    /**
     * @test
     * @group warehouse-entries-shelves-storage-info-params-validate-test
     * @return void
     */
    public function testShelvesStorageInfoParamsValidate()
    {
        $url = route('admin.warehouse-entries.recommend');
        // 设置错误的参数
        $requestData = [
            'warehouse_id' => 'asdasw',
            'count' => 10,
            'barCode' => 'sdas1123qqqqq',
            'source_type' => ShelvesManager::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'source_id' => '123123',
        ];
        $this->adminSignIn()->get($url . '?' . http_build_query($requestData))->assertStatus(400);
    }

    /**
     * 测试产品在后续上架的时候，推荐储位的 maxcount 和 can_count 是否正确显示
     * @test
     * @group warehouse-entries-shelves-storage-put-away-two
     * @return void
     */
    public function testShelvesStoragePutAwayTwo()
    {
        // 首先找个储位，营造一个 已上架的情况
        $commodity1 = factory(Commodity::class)->create();
        // 进一个密集区
        $storage = factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodity1->id,
            'maxcount' => 6,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK,
            'is_full' => false,
        ]);
        // 推荐一下储位看看
        $url = route('admin.warehouse-entries.recommend');
        $requestData = [
            'warehouse_id' => 1,
            'barCode' => $commodity1->barCode,
            'count' => 30,
            'source_type' => ShelvesManager::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'source_id' => '123123',
        ];
        $httpBuildQuery = http_build_query($requestData);
        // 首次上架，返回一个流通区储位，和一个密集区储位
        $response = $this->adminSignIn()->get($url . '?' . $httpBuildQuery);
        $response->assertOk();
        $content = json_decode($response->content(), true);
        $data = $content['data']['data'][1];
        $this->assertEquals(1000, $data['maxcount']);
        $this->assertEquals(6, $data['can_count']);
    }

    /**
     * 测试多次推荐储位，储位返回的是否是不一致的
     * @test
     * @group warehouse_entries-shelves-storage-stock-multiple-test
     */
    public function testShelvesStorageStockMultiple()
    {
        // 首先找个储位，营造一个 已上架的情况
        $commodity1 = factory(Commodity::class)->create();
        // 推荐一下储位看看
        $url = route('admin.warehouse-entries.recommend');
        $requestData = [
            'warehouse_id' => 1,
            'barCode' => $commodity1->barCode,
            'count' => 6,
            'source_type' => ShelvesManager::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'source_id' => '123123',
        ];
        $httpBuildQuery = http_build_query($requestData);
        // 首次上架，返回一个流通区储位，和一个密集区储位
        $response = $this->adminSignIn()->get($url . '?' . $httpBuildQuery);
        $content = json_decode($response->content(), true);
        $data1 = $content['data']['data'];
        $dataIds1 = collect($data1)->pluck('id')->toArray();
        // 同一储位继续相同推荐
        $response = $this->adminSignIn()->get($url . '?' . $httpBuildQuery);
        $content = json_decode($response->content(), true);
        $data2 = $content['data']['data'];
        $dataIds2 = collect($data2)->pluck('id')->toArray();
        foreach ($dataIds1 as $id) {
            if (in_array($id, $dataIds2)) {
                $this->assertTrue(false);
            }
        }
        $response->assertOk();
    }

    /**
     * 通过清点单来获取推荐储位
     * @test
     * @group warehouse-entries-shelves-storage-stock-info-test
     * @return void
     */
    public function testShelvesStorageStockInfo()
    {
        $stockTake = factory(WarehouseEntriesStocktake::class)->create([
            'status' => WarehouseEntriesStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = WarehouseEntriesStocktake::STATUS_PRINTED;
        $stockTake->save();

        $commodity1 = factory(Commodity::class)->create();
        factory(WarehouseEntriesStocktakeItem::class)->create([
            'commodity_id' => $commodity1,
            'count' => 10,
            'stocktake_id' => $stockTake->id,
            'warehouse_id' => 1,
        ]);

        // 走推荐储位流程
        $url = route('admin.warehouse-entries.recommend');
        $requestData = [
            'stocktake_id' => $stockTake->id,
        ];
        $httpBuildQuery = http_build_query($requestData);
        // 首次上架，返回一个流通区储位，和一个密集区储位
        $response = $this->adminSignIn()->get($url . '?' . $httpBuildQuery);
        $response->assertOk();
        $content = json_decode($response->content(), true);
        $data = $content['data']['data'][0];
        $this->assertEquals(10, $data['stock_count']);
    }

    /**
     * @test
     * @group warehouse-entries-shelves-storage-info-test
     * @return void
     */
    public function testShelvesStorageInfo()
    {
        $commodity1 = factory(Commodity::class)->create();
        $url = route('admin.warehouse-entries.recommend');

        /**
         * 首次上架相关测试
         */
        $requestData = [
            'warehouse_id' => 1,
            'barCode' => $commodity1->barCode,
            'count' => 2,
            'source_type' => ShelvesManager::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'source_id' => '123123',
        ];
        $httpBuildQuery = http_build_query($requestData);
        // 首次上架，返回一个流通区储位，和一个密集区储位
        $response = $this->adminSignIn()->get($url . '?' . $httpBuildQuery);
        $response->assertOk();
        $content = json_decode($response->content(), true);
        // 查看是否返回了2个储位
        $recommendCount = RecommendWarehouseStorage::query()->get();
        $this->assertCount(2, $recommendCount);

        // 非首次上架
        $warehouseStorage = WarehousesStorage::query()
            ->whereNull('commodity_id')
            ->first();
        $warehouseStorage->commodity_id = $commodity1->id;
        $warehouseStorage->maxcount = 10;
        $warehouseStorage->save();

        $response = $this->adminSignIn()->get($url . '?' . $httpBuildQuery);
        $content = json_decode($response->content(), true);
        $this->assertCount(1, $content['data']['data']);
    }
}
