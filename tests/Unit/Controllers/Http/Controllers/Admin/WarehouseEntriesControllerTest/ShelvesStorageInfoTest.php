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
use Illuminate\Support\Facades\Config;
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
        $this->artisan('migrate');
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
        });
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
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
     * 测试多次推荐储位，根据储位返回的结果来判断储位返回的结果是否正常
     * 1. 同一个商品首次上架，5分钟内多次进行推荐，那么返回的结果应该是相同的
     * 2. 不同商品首次上架， 推荐的储位应该是不同的。
     * @test
     * @group warehouse-entries-shelves-storage-stock-multiple-test
     */
    public function testShelvesStorageStockMultiple()
    {
        // 初始化出来一个商品
        $commodity1 = factory(Commodity::class)->create();
        // 首次上架， 推荐一个储位来试下
        $url = route('admin.warehouse-entries.recommend');
        $requestData = [
            'warehouse_id' => 1,
            'barCode' => $commodity1->barCode,
            'count' => 6,
            'source_type' => ShelvesManager::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'source_id' => '123123',
        ];
        // 首次上架，返回一个流通区储位，和一个密集区储位
        $response = $this->adminSignIn()->get($url . '?' . http_build_query($requestData));
        $content = json_decode($response->content(), true);
        $data1 = $content['data']['data'];
        $dataIds1 = collect($data1)->pluck('id')->toArray();
        // 同一储位继续相同推荐
        $response = $this->adminSignIn()->get($url . '?' . http_build_query($requestData));
        $content = json_decode($response->content(), true);
        $data2 = $content['data']['data'];
        $dataIds2 = collect($data2)->pluck('id')->toArray();
        foreach ($dataIds1 as $id) {
            if (!in_array($id, $dataIds2)) {
                $this->assertTrue(false);
            }
        }
        // 这时候，推荐另外一个商品上架，试试效果
        $commodity2 = factory(Commodity::class)->create();
        $requestData = [
            'warehouse_id' => 1,
            'barCode' => $commodity2->barCode,
            'count' => 6,
            'source_type' => ShelvesManager::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'source_id' => '123123',
        ];
        $response = $this->adminSignIn()->get($url . '?' . http_build_query($requestData));
        $content = json_decode($response->content(), true);
        $data3 = $content['data']['data'];
        $dataIds3 = collect($data3)->pluck('id')->toArray();
        foreach ($dataIds3 as $id) {
            if (in_array($id, $dataIds2)) {
                $this->assertTrue(false);
            }
        }
        $response->assertOk();
    }

    /**
     * 测试一下，如果推荐的储位拿取的有新储位的话，那么要返回倒计时的标记
     * @test
     * @group warehouse-entries-shelves-storage-new-storage-time
     */
    public function testShelvesStorageNewStorageTime()
    {
        $url = route('admin.warehouse-entries.recommend');

        $commodity1 = factory(Commodity::class)->create();
        $requestData = [
            'warehouse_id' => 1,
            'barCode' => $commodity1->barCode,
            'count' => 6,
            'source_type' => ShelvesManager::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'source_id' => '123123',
        ];
        $response = $this->adminSignIn()->get($url . '?' . http_build_query($requestData));
        $content = json_decode($response->content(), true);
        // 这是新推荐的储位，应该有倒计时标识
        $this->assertTrue($content['data']['isSortTime']);

        // 在创建一个商品，已经有储位了，但是后续推荐，那么这种情况，应该不会有倒计时标识
        $commodity2 = factory(Commodity::class)->create();
        $storage = WarehousesStorage::query()
            ->whereNull('commodity_id')
            ->where('storage_area', Warehouse::AREA_RACK)
            ->orderBy('id')
            ->first();
        $storage->commodity_id = $commodity2->id;
        $storage->maxcount = 100;
        $storage->save();

        $requestData = [
            'warehouse_id' => 1,
            'barCode' => $commodity2->barCode,
            'count' => 6,
            'source_type' => ShelvesManager::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'source_id' => '123123',
        ];

        // 再次推荐
        $response = $this->adminSignIn()->get($url . '?' . http_build_query($requestData));
        $content = json_decode($response->content(), true);
        $this->assertFalse($content['data']['isSortTime']);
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

        $commodity2 = factory(Commodity::class)->create();
        // 非首次上架
        $warehouseStorage = WarehousesStorage::query()
            ->whereNull('commodity_id')
            ->first();
        $warehouseStorage->commodity_id = $commodity2->id;
        $warehouseStorage->maxcount = 10;
        $warehouseStorage->save();

        $requestData = [
            'warehouse_id' => 1,
            'barCode' => $commodity2->barCode,
            'count' => 2,
            'source_type' => ShelvesManager::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'source_id' => '123123',
        ];
        $httpBuildQuery = http_build_query($requestData);
        $response = $this->adminSignIn()->get($url . '?' . $httpBuildQuery);
        $content = json_decode($response->content(), true);
        $this->assertCount(1, $content['data']['data']);
    }

    /**
     * 测试当需要密集区储位时
     * 是否按照 config/stack_storage.php 中的配置来推荐储位
     */
    public function testRecommendStackContainer()
    {
        Config::set('stack_storage', [
            'open' => true,
            '80000' => [
                1 => [
                    'start' => 13000,
                    'end' => 14000,
                ]
            ]
        ]);

        $commodity1 = factory(Commodity::class)->create([
            'user_id' => 80000
        ]);
        $url = route('admin.warehouse-entries.recommend');

        $requestData = [
            'warehouse_id' => 1,
            'barCode' => $commodity1->barCode,
            'count' => 2,
            'source_type' => ShelvesManager::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'source_id' => '123123',
        ];
        $httpBuildQuery = http_build_query($requestData);

        // 因为要限定取 13000-14000 的储位，但此时是没有这些储位的，所以会抛出异常
        $response = $this->adminSignIn()->get($url . '?' . $httpBuildQuery);
        $response->assertStatus(422);

        Config::set('stack_storage', [
            'open' => true,
            '80000' => [
                1 => [
                    'start' => 80,
                    'end' => 90,
                ]
            ]
        ]);
        $response = $this->adminSignIn()->get($url . '?' . $httpBuildQuery);
        // 因为要限定取 80-90 的储位，所以此时密集区储位应该在 80-90 之间
        $response->assertOk();
        $containers = $response->json('data.data');
        foreach ($containers as $container) {
            if ($container['storage_area'] == Warehouse::AREA_STACK) {
                $this->assertTrue($container['container_id'] >= 80 && $container['container_id'] <= 90);
            }
        }

        // 假设 51-90 都被分给了 80000，那么另一个用户，只能取到 90后面 的密集区储位
        Config::set('stack_storage', [
            'open' => true,
            '80000' => [
                1 => [
                    'start' => 51,
                    'end' => 90,
                ]
            ]
        ]);
        $commodity2 = factory(Commodity::class)->create();
        $requestData = [
            'warehouse_id' => 1,
            'barCode' => $commodity2->barCode,
            'count' => 2,
            'source_type' => ShelvesManager::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'source_id' => '123123',
        ];
        $httpBuildQuery = http_build_query($requestData);
        $response = $this->adminSignIn()->get($url . '?' . $httpBuildQuery);
        $response->assertOk();
        $containers = $response->json('data.data');
        foreach ($containers as $container) {
            if ($container['storage_area'] == Warehouse::AREA_STACK) {
                $this->assertTrue($container['container_id'] >  90);
            }
        }

        // 测试虽然有配置，但未有启用，那么还是按照顺序推荐
        Config::set('stack_storage', [
            'open' => false,
            '80000' => [
                1 => [
                    'start' => 51,
                    'end' => 90,
                ]
            ]
        ]);
        $commodity2 = factory(Commodity::class)->create();
        $requestData = [
            'warehouse_id' => 1,
            'barCode' => $commodity2->barCode,
            'count' => 2,
            'source_type' => ShelvesManager::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'source_id' => '123123',
        ];
        $httpBuildQuery = http_build_query($requestData);
        $response = $this->adminSignIn()->get($url . '?' . $httpBuildQuery);
        $response->assertOk();
        $containers = $response->json('data.data');
        foreach ($containers as $container) {
            if ($container['storage_area'] == Warehouse::AREA_STACK) {
                $this->assertEquals($container['container_id'], 51);
            }
        }
    }
}
