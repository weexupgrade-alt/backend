<?php

namespace Http\Controllers\Admin\WarehouseEntriesControllerTest;

use App\AdminUser;
use App\BulkCommodity;
use App\BulkStorageBox;
use App\BulkStorageBoxMap;
use App\BulkWarehouseEntry;
use App\BulkWarehouseEntryBox;
use App\BulkWarehouseEntryBoxItem;
use App\BulkWarehouseStorage;
use App\Models\WarehouseEntriesStockTakeBox;
use App\RecommendWarehouseStorage;
use App\Services\Inventory\StorageManager\ShelvesManager;
use App\StorageBox;
use App\Warehouse;
use App\WarehouseCommoditiesArea;
use App\WarehouseEntriesStocktake;
use App\WarehouseEntriesStocktakeItem;
use App\WarehousesStorage;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;
use Tests\Traits\SignIn;

class BulkShelvesStorageInfoTest extends TestCase
{
    use DatabaseTransactions;
    use SignIn;
    use WithFaker;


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
     * @group bulk-warehouse-entries-shelves-storage
     * @return void
     */
    public function testBulkShelvesStorageInfoParamsValidate()
    {
        $url = route('admin.bulk-warehouse-entries.recommend');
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
     * @group bulk-warehouse-entries-shelves-storage
     * @return void
     */
    public function testBulkShelvesStoragePutAwayTwo()
    {
        // 首先找个储位，营造一个 已上架的情况
        $commodity1 = factory(BulkCommodity::class)->create();
        // 进一个密集区
        $storage = factory(BulkWarehouseStorage::class)->create([
            'container_id' => 123,
            'commodity_id' => $commodity1->id,
            'maxcount' => 6,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK,
            'is_full' => false,
        ]);
        // 推荐一下储位看看
        $url = route('admin.bulk-warehouse-entries.recommend');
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
     * @group bulk-warehouse-entries-shelves-storage
     */
    public function testShelvesStorageStockMultiple()
    {
        // 初始化出来一个商品
        $commodity1 = factory(BulkCommodity::class)->create();
        // 首次上架， 推荐一个储位来试下
        $url = route('admin.bulk-warehouse-entries.recommend');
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
        $commodity2 = factory(BulkCommodity::class)->create();
        $requestData = [
            'warehouse_id' => 1,
            'barCode' => $commodity2->barCode,
            'count' => 6,
            'source_type' => ShelvesManager::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'source_id' => '123321',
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
     * @group bulk-warehouse-entries-shelves-storage4
     */
    public function testBulkShelvesStorageNewStorageTime()
    {
        $warehouse = factory(Warehouse::class)->create();
        $warehouseId = $warehouse->id;

        for ($i = 1; $i < 30; $i++) {
            WarehousesStorage::withoutEvents(function () use ($warehouseId, $i) {
                $b = WarehousesStorage::create(['data_type' => 'bulk_commodity', 'container_id' => $i, 'warehouse_id' => $warehouseId, 'storage_area' => Warehouse::AREA_RACK, 'maxcount' => 1000]);
                $b->storage_area = Warehouse::AREA_RACK;
                $b->save();
            });
            WarehousesStorage::withoutEvents(function () use ($warehouseId, $i) {
                $a = WarehousesStorage::create(['data_type' => 'bulk_commodity', 'container_id' => ($i + 1), 'warehouse_id' => $warehouseId, 'storage_area' => Warehouse::AREA_STACK, 'maxcount' => 1000]);
                $a->storage_area = Warehouse::AREA_STACK;
                $a->save();
            });
        }
        $url = route('admin.bulk-warehouse-entries.recommend');

        $commodity1 = factory(BulkCommodity::class)->create();
        $redisKey = vsprintf(ShelvesManager::RECENT_SHELVES_REDIS_KEY_FOR_COMMODITY_ID_AND_WAREHOUSE_ID, [
            $commodity1->id, $warehouseId
        ]);
        $requestData = [
            'warehouse_id' => $warehouseId,
            'barCode' => $commodity1->barCode,
            'count' => 6,
            'source_type' => ShelvesManager::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'source_id' => '123123',
        ];
        $response = $this->adminSignIn()->get($url . '?' . http_build_query($requestData));
        $content = json_decode($response->content(), true);
        // 这是新推荐的储位，应该有倒计时标识
        // 查看新储位推荐的缓存时间是否是300
        $this->assertEquals(300, $content['data']['cacheStorageTime']);

        // 看下缓存的管理员是否是当前的
        $redisData = json_decode(Redis::get($redisKey), true);
        $userList = $redisData[1];
        $this->assertTrue(in_array(1, $userList));

        // 这个时候 其中一个推荐的储位被占领了，查看是否会推荐新的储位出来
        $containerId = $content['data']['data'][0];
        $storage = BulkWarehouseStorage::query()->where('id', $containerId)->first();
        $storage->commodity_id = 123123123;
        $storage->save();

        // 在此请求，看是否会刷新缓存
        $response = $this->adminSignIn()->get($url . '?' . http_build_query($requestData));
        $content = json_decode($response->content(), true);
        $this->assertTrue(($content['data']['data'][0]['id'] != $containerId));

        // 在此进行请求，看看过期时间是多少
        sleep(2);
        $response = $this->adminSignIn()->get($url . '?' . http_build_query($requestData));
        $content = json_decode($response->content(), true);
        // 时间的轮盘开始转动起来了
        $this->assertTrue(($content['data']['cacheStorageTime']) < 300);

        // 在换一个管理员同样的商品请求，看看会不会重置倒计时时间
        $admin2 = factory(AdminUser::class)->create();
        $token = auth()->login($admin2);
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $token
        ]);
        $response = $this->get($url . '?' . http_build_query($requestData));
        $content = json_decode($response->content(), true);
        // 正常来说 是重置了时间成为了 300秒
        $this->assertEquals(300, $content['data']['cacheStorageTime']);

        // 看下缓存，这个商品有几个用户同时请求了
        $redisData = json_decode(Redis::get($redisKey), true);
        $this->assertCount(2, $redisData[1]);

        // 过个两秒看看 过期情况
        sleep(2);
        $response = $this->get($url . '?' . http_build_query($requestData));
        $content = json_decode($response->content(), true);
        // 过期时间应该是要小于300的
        $this->assertTrue($content['data']['cacheStorageTime'] < 300);

        // 看下缓存，里面记录的管理员id
        $redisData = json_decode(Redis::get($redisKey), true);
        // 应该是记录的两个管理员id
        $this->assertCount(2, $redisData[1]);

        // 切换账户， 切换到账户id，在此请求看看过期时间
        $admin1 = AdminUser::query()->where('id', 1)->first();
        $token = auth()->login($admin1);
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $token
        ]);
        $response = $this->get($url . '?' . http_build_query($requestData));
        $content = json_decode($response->content(), true);
        // 没问题，两个管理员共享过期时间
        $this->assertTrue($content['data']['cacheStorageTime'] < 300);

        // 在创建一个商品，已经有储位了，但是后续推荐，那么这种情况，应该不会有倒计时标识
        $commodity2 = factory(BulkCommodity::class)->create();
        $storage = BulkWarehouseStorage::query()
            ->whereNull('commodity_id')
            ->where('storage_area', Warehouse::AREA_RACK)
            ->where('warehouse_id', $warehouseId)
            ->orderBy('id')
            ->firstOrCreate();
        $storage->commodity_id = $commodity2->id;
        $storage->maxcount = 100;
        $storage->save();

        $requestData = [
            'warehouse_id' => $warehouseId,
            'barCode' => $commodity2->barCode,
            'count' => 6,
            'source_type' => ShelvesManager::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'source_id' => '123321',
        ];

        // 再次推荐
        $response = $this->adminSignIn()->get($url . '?' . http_build_query($requestData));
        $content = json_decode($response->content(), true);
        // 查看再次推荐的缓存时间是否是0
        $this->assertEquals(0, $content['data']['cacheStorageTime']);
    }

    /**
     * 通过清点单来获取推荐储位
     * @test
     * @group bulk-warehouse-entries-shelves-storage
     * @return void
     */
    public function testBulkShelvesStorageStockInfo()
    {
        $stockTake = factory(WarehouseEntriesStocktake::class)->create([
            'status' => WarehouseEntriesStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = WarehouseEntriesStocktake::STATUS_PRINTED;
        $stockTake->save();

        $commodity1 = factory(BulkCommodity::class)->create();
        factory(WarehouseEntriesStocktakeItem::class)->create([
            'commodity_id' => $commodity1,
            'count' => 10,
            'stocktake_id' => $stockTake->id,
            'warehouse_id' => 1,
        ]);

        // 走推荐储位流程
        $url = route('admin.bulk-warehouse-entries.recommend');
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
     * 测试一下通过清点推荐储位的时候，是否能够返回对应的 stocktake_item_id
     * @group bulk-warehouse-entries-shelves-storage
     * @return void
     */
    public function testBulkShelvesStorageStockInfoResponse()
    {
        $stockTake = factory(WarehouseEntriesStocktake::class)->create([
            'status' => WarehouseEntriesStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = WarehouseEntriesStocktake::STATUS_PRINTED;
        $stockTake->save();

        $commodity1 = factory(BulkCommodity::class)->create();
        $item1 = factory(WarehouseEntriesStocktakeItem::class)->create([
            'commodity_id' => $commodity1,
            'count' => 10,
            'stocktake_id' => $stockTake->id,
            'warehouse_id' => 1,
        ]);
        $commodity2 = factory(BulkCommodity::class)->create();
        $item2 = factory(WarehouseEntriesStocktakeItem::class)->create([
            'commodity_id' => $commodity2,
            'count' => 10,
            'stocktake_id' => $stockTake->id,
            'warehouse_id' => 1,
        ]);

        // 走推荐储位流程
        $url = route('admin.bulk-warehouse-entries.recommend');
        $requestData = [
            'stocktake_id' => $stockTake->id,
        ];
        $httpBuildQuery = http_build_query($requestData);
        // 首次上架，返回一个流通区储位，和一个密集区储位
        $response = $this->adminSignIn()->get($url . '?' . $httpBuildQuery);
        $response->assertOk();
        $content = json_decode($response->content(), true);
        $data = collect($content['data']['data']);
        $stockTakeItemIds = $data->pluck('stocktake_item_id')->unique()->toArray();
        $this->assertCount(2, $stockTakeItemIds);
        if (!in_array($item1->id, $stockTakeItemIds)) {
            $this->fail('清点id 不存在返回列表');
        }
        if (!in_array($item2->id, $stockTakeItemIds)) {
            $this->fail('清点id 不存在返回列表');
        }
    }

    /**
     * 测试一下通过清点推荐储位的时候，count=0时不用给对应产品推荐储位
     * @group bulk-warehouse-entries-shelves-storage3
     * @return void
     */
    public function testBulkShelvesStorageStockInfoZeroResponse()
    {
        $stockTake = factory(WarehouseEntriesStocktake::class)->create([
            'status' => WarehouseEntriesStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = WarehouseEntriesStocktake::STATUS_PRINTED;
        $stockTake->save();

        $commodity1 = factory(BulkCommodity::class)->create();
        $item1 = factory(WarehouseEntriesStocktakeItem::class)->create([
            'commodity_id' => $commodity1,
            'count' => 0,
            'stocktake_id' => $stockTake->id,
            'warehouse_id' => 1,
        ]);
        $commodity2 = factory(BulkCommodity::class)->create();
        $item2 = factory(WarehouseEntriesStocktakeItem::class)->create([
            'commodity_id' => $commodity2,
            'count' => 10,
            'stocktake_id' => $stockTake->id,
            'warehouse_id' => 1,
        ]);

        // 走推荐储位流程
        $url = route('admin.bulk-warehouse-entries.recommend');
        $requestData = [
            'stocktake_id' => $stockTake->id,
        ];
        $httpBuildQuery = http_build_query($requestData);
        // 首次上架，返回一个流通区储位，和一个密集区储位
        $response = $this->adminSignIn()->get($url . '?' . $httpBuildQuery);
        $response->assertOk();
        $content = json_decode($response->content(), true);
        $data = collect($content['data']['data']);
        $stockTakeItemIds = $data->pluck('stocktake_item_id')->unique()->toArray();
        $this->assertCount(1, $stockTakeItemIds);
        if (!in_array($item2->id, $stockTakeItemIds)) {
            $this->fail('清点id 不存在返回列表');
        }
    }

    /**
     * @test
     * @group bulk-warehouse-entries-shelves-storage
     * @return void
     */
    public function testBulkShelvesStorageInfo()
    {
        $commodity1 = factory(BulkCommodity::class)->create();
        $url = route('admin.bulk-warehouse-entries.recommend');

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
        // 查看是否返回了1个储位，大宗暂时只会返回1个密集区储位
        $recommendCount = RecommendWarehouseStorage::query()->get();
        $this->assertCount(1, $recommendCount);

        $commodity2 = factory(BulkCommodity::class)->create();
        // 非首次上架
        $warehouseStorage = WarehousesStorage::query()
            ->whereNull('commodity_id')
            ->first();
        $warehouseStorage->data_type = 'bulk_commodity';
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
     * 发货区域为密集区，则只推荐密集区储位
     * @group bulk-warehouse-entries-shelves-storage
     */
    public function testBulkRecommendStackContainerWhenAreaIsStack()
    {
        $url = route('admin.bulk-warehouse-entries.recommend');
        $commodity = factory(BulkCommodity::class)->create([
            'user_id' => 80000,
        ]);
        factory(WarehouseCommoditiesArea::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK,
        ]);
        $requestData = [
            'warehouse_id' => 1,
            'barCode' => $commodity->barCode,
            'count' => 2,
            'source_type' => ShelvesManager::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'source_id' => '123123',
        ];
        $httpBuildQuery = http_build_query($requestData);
        $response = $this->adminSignIn()->get($url . '?' . $httpBuildQuery);
        $response->assertOk();
        $containers = $response->json('data.data');
        $this->assertCount(1, $containers);
        $this->assertEquals($containers[0]['storage_area'], Warehouse::AREA_STACK);
    }

    /**
     * 转运首次上架
     * @group bulk-warehouse-entries-shelves-storage2
     * @return void
     */
    public function testBulkTransportShelvesStorageInfoFirtst()
    {
        $url = route('admin.bulk-warehouse-entries.recommend');
        $commodity1 = factory(BulkCommodity::class)->create([
            'user_id' => 80000,
        ]);
        $entry = factory(BulkWarehouseEntry::class)->create([
            'warehouse_id' => 1,
        ]);
        factory(BulkWarehouseEntryBox::class, 5)->create([
            'entry_id' => $entry->id,
        ]);
        $entryList = BulkWarehouseEntryBox::query()->where('entry_id', $entry->id)->get();
        foreach ($entryList as $info) {
            factory(BulkWarehouseEntryBoxItem::class)->create([
                'commodity_id' => $commodity1->id,
                'box_id' => $info->id,
            ]);
        }
        $stockTake = factory(WarehouseEntriesStocktake::class)->create([
            'user_id' => $commodity1->user_id,
            'status' => WarehouseEntriesStocktake::STATUS_PRINTED,
            'is_transport' => true,
            'source_id' => $entry->id,
            'source' => WarehouseEntriesStocktake::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT
        ]);
        $stockTake->status = WarehouseEntriesStocktake::STATUS_PRINTED;
        $stockTake->save();
        foreach ($entryList as $info) {
            factory(WarehouseEntriesStockTakeBox::class)->create([
                'user_id' => $commodity1->user_id,
                'stocktake_id' => $stockTake->id,
                'box_id' => $info->id,
            ]);
        }
        $requestData = [
            'stocktake_id' => $stockTake->id,
        ];
        $httpBuildQuery = http_build_query($requestData);
        $response = $this->adminSignIn()->get($url . '?' . $httpBuildQuery);
        //推荐一个储位密集区
        $response->assertOk();
        $containers = $response->json('data.data');
        $this->assertCount(1, $containers);
        $this->assertEquals($containers[0]['storage_area'], Warehouse::AREA_STACK);
    }

    /**
     * 转运非首次上架
     * @group bulk-warehouse-entries-shelves-storage7
     * @return void
     */
    public function testBulkTransportShelvesStorageInfoNotFirtst()
    {
        $warehouseId = 1;
        $url = route('admin.bulk-warehouse-entries.recommend');
        $commodity1 = factory(BulkCommodity::class)->create([
            'user_id' => 80000,
        ]);
        $entry = factory(BulkWarehouseEntry::class)->create([
            'warehouse_id' => $warehouseId,
        ]);
        factory(BulkWarehouseEntryBox::class, 5)->create([
            'entry_id' => $entry->id,
            'order_id' => null,
        ]);
        $entryBoxList = BulkWarehouseEntryBox::query()->where('entry_id', $entry->id)->get();
        foreach ($entryBoxList as $info) {
            factory(BulkWarehouseEntryBoxItem::class)->create([
                'commodity_id' => $commodity1->id,
                'box_id' => $info->id,
            ]);
        }
        $stockTake = factory(WarehouseEntriesStocktake::class)->create([
            'user_id' => $commodity1->user_id,
            'status' => WarehouseEntriesStocktake::STATUS_PRINTED,
            'is_transport' => true,
            'source_id' => $entry->id,
            'source' => WarehouseEntriesStocktake::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT
        ]);
        $stockTake->status = WarehouseEntriesStocktake::STATUS_PRINTED;
        $stockTake->save();
        foreach ($entryBoxList as $info) {
            factory(WarehouseEntriesStockTakeBox::class)->create([
                'user_id' => $commodity1->user_id,
                'stocktake_id' => $stockTake->id,
                'box_id' => $info->id,
            ]);
        }
        //占据1个储位已满，2个储位未满
        $storageBoxMap = [];
        $storageList = WarehousesStorage::query()
            ->whereNull('commodity_id')
            ->where('warehouse_id', $warehouseId)
            ->where("storage_area", Warehouse::AREA_STACK)
            ->limit(3)->get();
        foreach ($storageList as $info) {
            $storageBoxInfo = factory(BulkStorageBox::class)->create([
                'container_id' => $info->id,
                'storage_area' => Warehouse::AREA_STACK
            ]);
            $storageBoxMap[$info->id] = $storageBoxInfo->id;
        }

        foreach ($storageList as $k => $info) {
            $info->commodity_id = 0;
            if ($k > 0) {
                $info->is_full = false;
            } else {
                $info->is_full = true;
            }
            $info->data_type = 'bulk_commodity';
            $info->is_transport = true;
            $info->save();
            factory(BulkStorageBoxMap::class)->create([
                'bulk_storage_box_id' => $storageBoxMap[$info->id],
                'bulk_warehouse_entry_box_id' => $entryBoxList[$k]->id
            ]);
        }
        //总共返回3个储位,2个未满储位和1个全部储位
        $requestData = [
            'stocktake_id' => $stockTake->id,
        ];
        $httpBuildQuery = http_build_query($requestData);
        $response = $this->adminSignIn()->get($url . '?' . $httpBuildQuery);
        //推荐一个储位密集区
        $response->assertOk();
        $containers = $response->json('data.data');
        $this->assertCount(3, $containers);
        foreach ($containers as $info) {
            $this->assertEquals($info['storage_area'], Warehouse::AREA_STACK);
        }
    }
}
