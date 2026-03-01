<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\Commodity;
use App\CommodityWarehouse;
use App\InboundOrder;
use App\InboundOrderBox;
use App\AdminUser;
use App\InboundOrderBoxItem;
use App\InboundOrderStocktake;
use App\InboundOrderStocktakeItem;
use App\InboundOrderWarehouseStorageBoxMap;
use App\InventoryLog;
use App\Message;
use App\Models\InboundOrderStocktakeBox;
use App\PutawayWarehouseCommodityBatch;
use App\PutawayWarehouseStorageBatch;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryBox;
use App\ReturnPlanEntryBoxItem;
use App\Services\Business\AsyncTask\ExcelWriter\Service\Inbound\InboundOrderWriter;
use App\Services\Business\Inventory\StorageManager\ShelvesManager;
use App\Services\Business\Inventory\StorageManager\StorageManager;
use App\Warehouse;
use App\WarehouseInventoryLog;
use App\WarehouseStocktakeRecommendStorageLog;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use App\WarehouseStorageHistory;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Redis;
use Mockery\MockInterface;
use Tests\FeatureTestCase;

// @codingStandardsIgnoreStart
class WarehouseEntriesControllerTest extends FeatureTestCase
{
    protected Commodity $commodity1;

    public function setUp(): void
    {
        parent::setUp();

        $this->commodity1 = factory(Commodity::class)->create();
    }

    public function testReceivedBoxesWhenNoFilterThenLimited3Months(): void
    {
        $recentBox = $this->createInboundOrderBoxRecord([], [
            'tracking_no' => 'TRACK-RECENT',
            'tracking_at' => now()->subWeeks(1),
        ]);
        $oldBox = $this->createInboundOrderBoxRecord([], [
            'tracking_no' => 'TRACK-OLD',
            'tracking_at' => now()->subMonths(4),
        ]);

        $response = $this->adminSignIn()
            ->get(route('admin.warehouse-entries.received-boxes', [
                'warehouseId' => 1,
            ]));

        $response->assertOk();
        $ids = collect($response->json('data.data'))
            ->pluck('id')
            ->map(fn($id) => (string)$id)
            ->all();
        $this->assertContains((string)$recentBox->id, $ids);
        $this->assertNotContains((string)$oldBox->id, $ids);
    }

    public function testReceivedBoxesWhenTrackingFilterThenNotLimited3Months(): void
    {
        $oldBox = $this->createInboundOrderBoxRecord([], [
            'tracking_no' => 'TRACK-NOLIMIT',
            'tracking_at' => now()->subMonths(5),
        ]);

        $response = $this->adminSignIn()
            ->get(route('admin.warehouse-entries.received-boxes', [
                'warehouseId' => 1,
                'trackingNo' => 'TRACK-NOLIMIT',
            ]));

        $response->assertOk();
        $ids = collect($response->json('data.data'))
            ->pluck('id')
            ->map(fn($id) => (string)$id)
            ->all();
        $this->assertContains((string)$oldBox->id, $ids);
    }

    public function testReceivedBoxesWhenEntryFilterThenNotLimited3Months(): void
    {
        $entryIdentifier = 'ENTRY-NOLIMIT';
        $oldBox = $this->createInboundOrderBoxRecord([
            'entryId' => $entryIdentifier,
        ], [
            'tracking_no' => 'TRACK-ENTRY',
            'tracking_at' => now()->subMonths(5),
        ]);

        $response = $this->adminSignIn()
            ->get(route('admin.warehouse-entries.received-boxes', [
                'warehouseId' => 1,
                'entryId' => $entryIdentifier,
            ]));

        $response->assertOk();
        $ids = collect($response->json('data.data'))
            ->pluck('id')
            ->map(fn($id) => (string)$id)
            ->all();
        $this->assertContains((string)$oldBox->id, $ids);
    }

    private function createInboundOrderBoxRecord(array $entryOverrides = [], array $boxOverrides = []): InboundOrderBox
    {
        $forcedEntryId = $entryOverrides['entryId'] ?? null;
        if (isset($entryOverrides['entryId'])) {
            unset($entryOverrides['entryId']);
        }

        $entry = factory(InboundOrder::class)->create(array_merge([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
        ], $entryOverrides));

        if ($forcedEntryId) {
            $entry->entryId = $forcedEntryId;
            $entry->save();
        }

        return factory(InboundOrderBox::class)->create(array_merge([
            'entry_id' => $entry->id,
            'tracking_no' => $boxOverrides['tracking_no'] ?? ('TRACK-' . uniqid()),
            'tracking_at' => $boxOverrides['tracking_at'] ?? now(),
        ], $boxOverrides));
    }

    /**
     * @test
     * @group warehouse-entries-shelves-storage-info-params-validate-test
     * @return void
     */
    public function testShelvesStorageInfoWhenInvalidParams()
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
    public function testShelvesStorageInfoWhenSubsequentPutaway()
    {
        // 首先找个储位，营造一个 已上架的情况
        $commodity1 = factory(Commodity::class)->create();
        // 进一个密集区
        $storage = factory(WarehouseStorage::class)->create([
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
    public function testShelvesStorageInfoWhenMultipleRecommendations()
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
     * @group warehouse-entries-shelves-storage-new-storage-time
     */
    public function testShelvesStorageInfoWhenNewStorageWithCountdown()
    {
        $warehouse = factory(Warehouse::class)->create();
        $warehouseId = $warehouse->id;

        for ($i = 1; $i < 30; $i++) {
            WarehouseStorage::withoutEvents(function () use ($warehouseId, $i) {
                $b = WarehouseStorage::create(['container_id' => $i, 'warehouse_id' => $warehouseId, 'storage_area' => Warehouse::AREA_RACK, 'maxcount' => 1000]);
                $b->storage_area = Warehouse::AREA_RACK;
                $b->save();
            });
            WarehouseStorage::withoutEvents(function () use ($warehouseId, $i) {
                $a = WarehouseStorage::create(['container_id' => ($i + 1), 'warehouse_id' => $warehouseId, 'storage_area' => Warehouse::AREA_STACK, 'maxcount' => 1000]);
                $a->storage_area = Warehouse::AREA_STACK;
                $a->save();
            });
        }

        $url = route('admin.warehouse-entries.recommend');

        $commodity1 = factory(Commodity::class)->create();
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
        $storage = WarehouseStorage::query()->where('id', $containerId)->first();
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
        $admin1 = AdminUser::query()->where('id', 1)->firstOrFail();
        $token = auth()->login($admin1);
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $token
        ]);
        $response = $this->get($url . '?' . http_build_query($requestData));
        $content = json_decode($response->content(), true);
        // 没问题，两个管理员共享过期时间
        $this->assertTrue($content['data']['cacheStorageTime'] < 300);

        // 在创建一个商品，已经有储位了，但是后续推荐，那么这种情况，应该不会有倒计时标识
        $commodity2 = factory(Commodity::class)->create();
        $storage = WarehouseStorage::query()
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
     * @group warehouse-entries-shelves-storage-stock-info-test
     * @return void
     */
    public function testShelvesStorageInfoWhenFromStocktake()
    {
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();

        $commodity1 = factory(Commodity::class)->create();
        factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity1,
            'count' => 10,
            'stocktake_id' => $stockTake->id,
            'warehouse_id' => 1,
            'put_item_count' => 0,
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
     * 测试一下通过清点推荐储位的时候，是否能够返回对应的 stocktake_item_id
     * @group warehouse-entries-shelves-storage-stock-info-response-test
     * @return void
     */
    public function testShelvesStorageInfoWhenStocktakeReturnsItemId()
    {
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();

        $commodity1 = factory(Commodity::class)->create();
        $item1 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity1,
            'count' => 10,
            'stocktake_id' => $stockTake->id,
            'warehouse_id' => 1,
            'put_item_count' => 0,
        ]);
        $commodity2 = factory(Commodity::class)->create();
        $item2 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity2,
            'count' => 10,
            'stocktake_id' => $stockTake->id,
            'warehouse_id' => 1,
            'put_item_count' => 0,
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
     * @test
     * @group warehouse-entries-shelves-storage-info-test
     * @return void
     */
    public function testShelvesStorageInfoWhenFirstAndSubsequentPutaway()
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
        $recommendCount = WarehouseStocktakeRecommendStorageLog::query()->get();
        $this->assertCount(2, $recommendCount);

        $commodity2 = factory(Commodity::class)->create();
        // 非首次上架
        $warehouseStorage = WarehouseStorage::query()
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
     * 发货区域为密集区，则只推荐密集区储位
     */
    public function testShelvesStorageInfoWhenAreaIsStack()
    {
        $url = route('admin.warehouse-entries.recommend');
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $this->commodityWarehouseCreateOrUpdate([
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
     * 如果一个密集区储位没有标记commodity_id，但是标记了user_id 这种情况也不能推荐出来
     */
    public function testShelvesStorageInfoWhenStackContainerHasUserId()
    {
        $url = route('admin.warehouse-entries.recommend');
        $storage = WarehouseStorage::query()
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->where('storage_area', 'stack')
            ->whereIn('allow_type', ['all', 'putaway'])
            ->first();
        $storage->user_id = 80001;
        $storage->commodity_id = null;
        $storage->is_transport = true;
        $storage->save();

        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $this->commodityWarehouseCreateOrUpdate([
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
        $container = $containers[0];
        $this->assertTrue($container['container_id'] != $storage->container_id);
    }

    /**
     * 用户独占了密集区，但是密集区储位不够了，应当抛出异常
     */
    public function testShelvesStorageInfoWhenStackNotEnough()
    {
        $url = route('admin.warehouse-entries.recommend');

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
    }

    /**
     * 用户独占了一段密集区，则只会推荐密集区储位，且在这个区间内
     */
    public function testShelvesStorageInfoWhenUserHasExclusiveStackConfig()
    {
        $url = route('admin.warehouse-entries.recommend');
        Config::set('stack_storage', [
            'open' => true,
            '80000' => [
                1 => [
                    'start' => 80,
                    'end' => 90,
                ]
            ]
        ]);
        $requestData = [
            'warehouse_id' => 1,
            'barCode' => factory(Commodity::class)->create([
                'user_id' => 80000
            ])->barCode,
            'count' => 2,
            'source_type' => ShelvesManager::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'source_id' => '123123',
        ];
        $httpBuildQuery = http_build_query($requestData);
        $response = $this->adminSignIn()->get($url . '?' . $httpBuildQuery);
        // 因为要限定取 80-90 的储位，所以此时密集区储位应该在 80-90 之间
        $response->assertOk();
        $containers = $response->json('data.data');
        // 此时应当不推荐流通区储位，推荐的密集区储位在 80 - 90 之间
        $this->assertCount(1, $containers);
        $this->assertTrue($containers[0]['container_id'] >= 80 && $containers[0]['container_id'] <= 90);
        $this->assertEquals($containers[0]['storage_area'], Warehouse::AREA_STACK);
    }

    /**
     * 非独占用户，只能推荐独占用户的密集区储位 之外的 密集区储位
     */
    public function testShelvesStorageInfoWhenNormalUserExcludesReservedStack()
    {
        $url = route('admin.warehouse-entries.recommend');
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
                $this->assertTrue($container['container_id'] > 90);
            }
        }
    }

    /**
     * 测试推荐储位，若被机器人上架锁定，则提示被锁定
     * @group warehouse-entries-shelves-storage-stock-multiple-test
     */
    public function testShelvesStorageInfoWhenStorageLockedByRobot()
    {
        // 初始化出来一个商品
        $commodity1 = factory(Commodity::class)->create();
        // 流通区储位
        $storage1 = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity1->id,
            'maxcount' => 10,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'is_full' => false,
        ]);
        // 请求推荐储位
        $requestData = [
            'warehouse_id' => 1,
            'barCode' => $commodity1->barCode,
            'count' => 6,
            'source_type' => ShelvesManager::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'source_id' => '123123',
        ];
        // 推荐时，默认推荐已有的储位
        $resp = $this->adminSignIn()->get(route('admin.warehouse-entries.recommend', $requestData));
        $this->assertEquals($storage1->container_id, $resp->json('data.data.0.container_id'));
        // 机器人锁定储位
        $manager = new StorageManager();
        $manager->exclusiveBatchStorageLock(
            StorageManager::SOURCE_TYPE_ROBOT_PUTAWAY,
            1,
            InboundOrder::class,
            1,
            1,
            [[
                'container_id' => $storage1->container_id,
                'storage_area' => $storage1->storage_area,
                'commodity_id' => $storage1->commodity_id,
                'count' => 1
            ]]
        );
        // 推荐时，提示储位被机器人锁定
        $this->adminSignIn()->get(route('admin.warehouse-entries.recommend', $requestData))
            ->assertStatus(422) // 该产品的储位已被机器人上架任务锁定，请稍后再试
            ->assertSee("\u8be5\u4ea7\u54c1\u7684\u50a8\u4f4d\u5df2\u88ab\u673a\u5668\u4eba\u4e0a\u67b6\u4efb\u52a1\u9501\u5b9a\uff0c\u8bf7\u7a0d\u540e\u518d\u8bd5");
    }

    /**
     * 测试储位层级推荐情况
     * @return void
     */
    public function testShelvesStorageInfoWhenRecommendingLayer1()
    {
        $commodity1 = factory(Commodity::class)->create();
        // 进一个密集区
        $storage = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity1->id,
            'maxcount' => 20,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK,
            'is_full' => false,
            'layer' => 1,
        ]);
        $storageBoxCommodity = factory(WarehouseStorageBoxCommodity::class)->create([
            'warehouse_id' => 1,
            'container_id' => $storage->container_id,
            'storage_area' => Warehouse::AREA_STACK,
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
        // 应该推荐出来了两个储位，都是层级1的储位
        $content = $response->json();
        $this->assertEquals(2, $content['data']['total']);
        foreach ($content['data']['data'] as $storage) {
            $this->assertEquals(1, $storage['layer']);
        }
    }

    /**
     * 后续储位推荐，推荐上次上架的储位层级
     * @return void
     */
    public function testShelvesStorageInfoWhenSubsequentPutawayRecommendsLastLayer()
    {
        $commodity1 = factory(Commodity::class)->create();
        // 进一个密集区
        $storage = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity1->id,
            'maxcount' => 20,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK,
            'is_full' => false,
            'layer' => 2,
        ]);
        $storageBoxCommodity = factory(WarehouseStorageBoxCommodity::class)->create([
            'warehouse_id' => 1,
            'container_id' => $storage->container_id,
            'storage_area' => Warehouse::AREA_STACK,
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
        // 注意，此时系统内应该是没有2层的储位了，那么这里应该要按照默认规则，还是去推荐1层的储位
        $response = $this->adminSignIn()->get($url . '?' . $httpBuildQuery);
        $response->assertOk();
        $content = $response->json();
        $this->assertEquals(2, $content['data']['total']);
        $storage1 = $content['data']['data'][0];
        $this->assertEquals(2, $storage1['layer']);
        $storage2 = $content['data']['data'][1];
        $this->assertEquals(1, $storage2['layer']);
    }

    /**
     * 尝试一下，后续上架，推荐一个同一楼层的储位
     */
    public function testShelvesStorageInfoWhenSubsequentPutawayRecommendsSameLayer()
    {
        $commodity1 = factory(Commodity::class)->create();
        // 进一个密集区
        $storage1 = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity1->id,
            'maxcount' => 20,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK,
            'is_full' => false,
            'layer' => 2,
        ]);
        $storageBoxCommodity = factory(WarehouseStorageBoxCommodity::class)->create([
            'warehouse_id' => 1,
            'container_id' => $storage1->container_id,
            'storage_area' => Warehouse::AREA_STACK,
        ]);
        // 创建一个同一楼的储位
        $storage2 = factory(WarehouseStorage::class)->create([
            'commodity_id' => null,
            'maxcount' => 20,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK,
            'is_full' => false,
            'layer' => 2,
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
        // 注意，此时系统内应该是没有2层的储位了，那么这里应该要按照默认规则，还是去推荐1层的储位
        $response = $this->adminSignIn()->get($url . '?' . $httpBuildQuery);
        $content = $response->json();
        $response->assertOk();
        $this->assertEquals(2, $content['data']['total']);
        $s1 = $content['data']['data'][0];
        $this->assertEquals($storage1->container_id, $s1['container_id']);
        $this->assertEquals(2, $storage1['layer']);
        $s2 = $content['data']['data'][1];
        $this->assertEquals($storage2->container_id, $s2['container_id']);
        $this->assertEquals(2, $storage2['layer']);
    }

    public function testUploadFileCompleteStockTakeWhenSuccess1()
    {
        $url = 'admin.warehouse-entries.upload-file-complete-stock-take';
        // 整理测试数据
        $commodity1 = factory(Commodity::class)->create([
            'SKU' => 'UT-K80-0201-AC',
        ]);
        $commodity2 = factory(Commodity::class)->create([
            'SKU' => 'UT-K80-0201-CC',
        ]);
        $commodity3 = factory(Commodity::class)->create([
            'SKU' => 'UT-P59-0207',
        ]);
        $inbound = factory(InboundOrder::class)->create([
            'entryId' => 'A8445325071000001',
            'warehouse_id' => 1,
        ]);
        $inbound->entryId = 'A8445325071000001';
        $inbound->state = InboundOrder::STATE_SHIPPING;
        $inbound->save();
        $box1 = factory(InboundOrderBox::class)->create([
            'entry_id' => $inbound->id,
        ]);
        $box2 = factory(InboundOrderBox::class)->create([
            'entry_id' => $inbound->id,
        ]);
        $item1 = factory(InboundOrderBoxItem::class)->create([
            'box_id' => $box1->id,
            'commodity_id' => $commodity1->id,
            'count' => 3
        ]);
        $item2 = factory(InboundOrderBoxItem::class)->create([
            'box_id' => $box1->id,
            'commodity_id' => $commodity2->id,
            'count' => 3
        ]);
        $item3 = factory(InboundOrderBoxItem::class)->create([
            'box_id' => $box1->id,
            'commodity_id' => $commodity3->id,
            'count' => 3
        ]);
        $item4 = factory(InboundOrderBoxItem::class)->create([
            'box_id' => $box2->id,
            'commodity_id' => $commodity1->id,
            'count' => 2
        ]);

        // 拿取需要上传的文件
        $path = 'tests/files/upload_file_complete_stock_take.xlsx';
//        $path = 'tests/files/default.xlsx';
        $this->assertFileExists($path);
        $file = new UploadedFile(
            $path,
            'upload_file_complete_stock_take.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true // 重要：测试模式
        );

        $response = $this->adminSignIn()->postJson(route($url), [
            'file' => $file
        ]);
        $response->assertOk();
        $content = $response->json();
        $this->assertEquals('A8445325071000001', $content['data']);


        // 查询下清点单数据
        $url = route('admin.warehouse-storage.get-stock-take');
        $requestData = [
            'source_id' => $inbound->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
        ];
        $response = $this->adminSignIn()->get($url . '?' . http_build_query($requestData));
        $content = $response->json();
        $response->assertOk();
        $data = $content['data'][0];

        foreach ($data['items'] as $item) {
            if ($item['commodity_id'] == $commodity1->id) {
                $this->assertEquals($box1->boxId . ',' . $box2->boxId, $item['box_id']);
            } else {
                $this->assertEquals($box1->boxId, $item['box_id']);
            }
        }
        $stockTake = InboundOrderStocktake::query()
            ->where('source', InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES)
            ->where('source_id', $inbound->id)
            ->with([
                'items.commodity'
            ])
            ->first();
        // 验证状态是否正常
        $this->assertEquals(InboundOrderStocktake::STATUS_WAIT_PUT, $stockTake->status);

        $commodityIds = collect($stockTake->items)->pluck('commodity_id')->toArray();
        $this->assertTrue(in_array($commodity1->id, $commodityIds));
        $this->assertTrue(in_array($commodity2->id, $commodityIds));
        $this->assertTrue(in_array($commodity3->id, $commodityIds));

        foreach ($stockTake->items as $item) {
            if ($item->commodity_id == $commodity1->id) {
                $this->assertEquals(5, $item->count);
            } else {
                $this->assertEquals(3, $item->count);
            }
        }
    }
    public function testUploadFileCompleteStockTakeWhenSuccess2()
    {
        $url = 'admin.warehouse-entries.upload-file-complete-stock-take';
        // 整理测试数据
        $commodity1 = factory(Commodity::class)->create([
            'SKU' => 'UT-K80-0201-AC',
        ]);
        $inbound = factory(InboundOrder::class)->create([
            'entryId' => 'A8445325071000001',
            'warehouse_id' => 1,
        ]);
        $inbound->entryId = 'A8445325071000001';
        $inbound->state = InboundOrder::STATE_SHIPPING;
        $inbound->save();
        $box1 = factory(InboundOrderBox::class)->create([
            'entry_id' => $inbound->id,
        ]);
        $item1 = factory(InboundOrderBoxItem::class)->create([
            'box_id' => $box1->id,
            'commodity_id' => $commodity1->id,
            'count' => 3
        ]);

        // 拿取需要上传的文件
        $path = 'tests/files/upload_file_complete_stock_take2.xlsx';
//        $path = 'tests/files/default.xlsx';
        $this->assertFileExists($path);
        $file = new UploadedFile(
            $path,
            'upload_file_complete_stock_take2.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true // 重要：测试模式
        );

        $response = $this->adminSignIn()->postJson(route($url), [
            'file' => $file
        ]);
        $response->assertOk();
        $content = $response->json();
        $this->assertEquals('A8445325071000001', $content['data']);

        // 这次改成了卡车类型， 查看头程单是否有变化
        $inbound->refresh();
        $this->assertEquals(3, $inbound->arrived_truck_count);
        $this->assertTrue($inbound->is_truck);
    }
    public function testUploadFileCompleteStockTakeWhenSuccess3()
    {
        $url = 'admin.warehouse-entries.upload-file-complete-stock-take';
        // 整理测试数据
        $commodity1 = factory(Commodity::class)->create([
            'SKU' => 'UT-K80-0201-AC',
        ]);
        $inbound = factory(InboundOrder::class)->create([
            'entryId' => 'A8445325071000001',
            'warehouse_id' => 1,
        ]);
        $inbound->entryId = 'A8445325071000001';
        $inbound->state = InboundOrder::STATE_SHIPPING;
        $inbound->save();
        $box1 = factory(InboundOrderBox::class)->create([
            'entry_id' => $inbound->id,
        ]);
        $item1 = factory(InboundOrderBoxItem::class)->create([
            'box_id' => $box1->id,
            'commodity_id' => $commodity1->id,
            'count' => 3
        ]);

        // 拿取需要上传的文件
        $path = 'tests/files/upload_file_complete_stock_take3.xlsx';
//        $path = 'tests/files/default.xlsx';
        $this->assertFileExists($path);
        $file = new UploadedFile(
            $path,
            'upload_file_complete_stock_take3.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true // 重要：测试模式
        );

        $response = $this->adminSignIn()->postJson(route($url), [
            'file' => $file
        ]);
        $response->assertOk();
        $content = $response->json();
        $this->assertEquals('A8445325071000001', $content['data']);

        // 这次改成了卡车类型， 查看头程单是否有变化
        $inbound->refresh();
        $this->assertEquals('45HQ', $inbound->container_standard);
    }
    public function testUploadFileCompleteStockTakeWhenSuccess4()
    {
        $url = 'admin.warehouse-entries.upload-file-complete-stock-take';
        // 整理测试数据
        $commodity1 = factory(Commodity::class)->create([
            'SKU' => 'UT-K80-0201-AC',
        ]);
        $inbound = factory(InboundOrder::class)->create([
            'entryId' => 'A8445325071000001',
            'warehouse_id' => 1,
        ]);
        $inbound->entryId = 'A8445325071000001';
        $inbound->state = InboundOrder::STATE_SHIPPING;
        $inbound->entry_type = InboundOrder::TYPE_FULL;
        $inbound->save();
        $box1 = factory(InboundOrderBox::class)->create([
            'entry_id' => $inbound->id,
        ]);
        $item1 = factory(InboundOrderBoxItem::class)->create([
            'box_id' => $box1->id,
            'commodity_id' => $commodity1->id,
            'count' => 3
        ]);

        // 拿取需要上传的文件
        $path = 'tests/files/upload_file_complete_stock_take4.xlsx';
//        $path = 'tests/files/default.xlsx';
        $this->assertFileExists($path);
        $file = new UploadedFile(
            $path,
            'upload_file_complete_stock_take4.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true // 重要：测试模式
        );

        $response = $this->adminSignIn()->postJson(route($url), [
            'file' => $file
        ]);
        $response->assertOk();
        $content = $response->json();
        $this->assertEquals('A8445325071000001', $content['data']);

        // 这次改成了卡车类型， 查看头程单是否有变化
        $inbound->refresh();
        $this->assertTrue($inbound->has_live_unloading_charge);
    }

    public function testShelvesStorageLargeVolumeInfoSuccess()
    {
        // 创建一个超大储位
        factory(WarehouseStorage::class)->create([
            'container_id' => 1000001,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK,
            'allow_type' => 'all',
            'commodity_id' => null
        ]);

        $warehouse = WarehouseStorage::query()
            ->whereRaw('container_id::int >= 1000000')
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->where('storage_area', Warehouse::AREA_STACK)
            ->first();
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();

        $commodity1 = factory(Commodity::class)->create();
        factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity1,
            'count' => 10,
            'stocktake_id' => $stockTake->id,
            'warehouse_id' => 1,
        ]);

        // 走推荐储位流程
        $url = route('admin.warehouse-entries.shelves-storage-large-volume');
        $requestData = [
            'stocktake_id' => $stockTake->id,
        ];
        $httpBuildQuery = http_build_query($requestData);
        // 首次上架，返回一个流通区储位，和一个密集区储位
        $response = $this->adminSignIn()->get($url . '?' . $httpBuildQuery);
        $response->assertOk();
        $content = $response->json();
        $data = $content['data']['data'][0];
        $this->assertEquals(10, $data['stock_count']);
        $this->assertEquals(1000001, $data['container_id']);
    }
    /**
     * 退仓批量上架，单个商品上架多个储位出现问题
     * @test
     * @group batch-return-plan-shelves-error
     */
    public function testDoPutAwayWhenBatchReturnPlanShelvesError()
    {
        $this->artisan('migrate');
        $this->mock('message_server', function (MockInterface $mock) {
            $mock->shouldReceive('createMessage')->withAnyArgs()->andReturn([]);
        });
        // 整理一下数据
        $userId = 80000;
        $warehouseId = 1;
        // 一个产品
        $commodity1 = factory(Commodity::class)->create([
            'user_id' => $userId,
        ]);

        // 两个退仓计划
        $returnPlan1 = factory(ReturnPlanEntry::class)->create([
            'user_id' => $userId,
            'warehouse_id' => $warehouseId,
        ]);
        $returnPlan2 = factory(ReturnPlanEntry::class)->create([
            'user_id' => $userId,
            'warehouse_id' => $warehouseId,
        ]);

        // 两个退仓箱子
        $returnPlanBox1 = factory(ReturnPlanEntryBox::class)->create([
            'entry_id' => $returnPlan1->id,
            'trackingNumber' => 'returnPlanBox1',
        ]);
        $returnPlanBox2 = factory(ReturnPlanEntryBox::class)->create([
            'entry_id' => $returnPlan2->id,
            'trackingNumber' => 'returnPlanBox2',
        ]);

        // 两个箱子详情
        $returnPlanBoxItem1 = factory(ReturnPlanEntryBoxItem::class)->create([
            'count' => 1,
            'commodity_id' => $commodity1->id,
            'box_id' => $returnPlanBox1->id,
        ]);

        $returnPlanBoxItem2 = factory(ReturnPlanEntryBoxItem::class)->create([
            'count' => 10,
            'commodity_id' => $commodity1->id,
            'box_id' => $returnPlanBox2->id,
        ]);

        // 两个清点单
        $stockTake1 = factory(InboundOrderStocktake::class)->create([
            'status' => 'printed',
            'source' => InboundOrderStocktake::SOURCE_TYPE_RETURN_PLAN,
            'source_id' => $returnPlan1->id,
            'user_id' => $userId,
            'is_robot_job' => false,
        ]);
        $stockTake2 = factory(InboundOrderStocktake::class)->create([
            'status' => 'printed',
            'source' => InboundOrderStocktake::SOURCE_TYPE_RETURN_PLAN,
            'source_id' => $returnPlan2->id,
            'user_id' => $userId,
            'is_robot_job' => false,
        ]);

        // 两个清点详情
        $stockTakeItem1 = factory(InboundOrderStocktakeItem::class)->create([
            'stocktake_id' => $stockTake1->id,
            'commodity_id' => $returnPlanBoxItem1->commodity_id,
            'warehouse_id' => $warehouseId,
            'count' => $returnPlanBoxItem1->count,
            'user_id' => $userId,
            'box_id' => $returnPlanBoxItem1->box_id,
            'put_item_count' => 0,
        ]);
        $stockTakeItem2 = factory(InboundOrderStocktakeItem::class)->create([
            'stocktake_id' => $stockTake2->id,
            'commodity_id' => $returnPlanBoxItem2->commodity_id,
            'warehouse_id' => $warehouseId,
            'count' => $returnPlanBoxItem2->count,
            'user_id' => $userId,
            'box_id' => $returnPlanBoxItem2->box_id,
            'put_item_count' => 0,
        ]);

        // 整理出来两个储位 来进行上架
        $storage = WarehouseStorage::query()
            ->where([
                'warehouse_id' => $warehouseId,
                'storage_area' => Warehouse::AREA_STACK,
            ])->whereNull('commodity_id')
            ->limit(2)
            ->get();

        // 整理上架数据
        $requestData = [
            'shelves_data' => [
                [
                    'commodity_id' => $commodity1->id,
                    'container_id' => $storage[0]->container_id,
                    'count' => 1,
                    'maxcount' => 1,
                    'SKU' => $commodity1->SKU,
                    'storage_area' => Warehouse::AREA_STACK,
                ],
                [
                    'commodity_id' => $commodity1->id,
                    'container_id' => $storage[1]->container_id,
                    'count' => 10,
                    'maxcount' => 10,
                    'SKU' => $commodity1->SKU,
                    'storage_area' => Warehouse::AREA_STACK,
                ]
            ],
            'stocktake_id' => "{$stockTake1->id},{$stockTake2->id}",
        ];

        // 开始上架
        $batchUrl = 'admin.return-plan-entries.put-away-batch-shelves';
        $response = $this->adminSignIn()->post(route($batchUrl), $requestData);
        $response->assertOk();
    }

    /**
     * @test
     * @group batch-return-plan-shelves-test
     * 多个退仓单进行清点， 然后多个退仓单进行批量推荐
     * 尝试推荐三个清点单的三个不同商品来进行上架
     * A清点单：a，b两个商品
     * B请点单：b，c两个商品
     * C清点单：c，a两个商品
     */
    public function testShelvesStorageInfoWhenBatchReturnPlanShelves()
    {
        $this->artisan('migrate');
        $this->mock('message_server', function (MockInterface $mock) {
            $mock->shouldReceive('createMessage')->withAnyArgs()->andReturn([]);
        });
        // 整理下基础数据内容
        $userId = 80000;
        $warehouseId = 1;
        $url = 'admin.warehouse-entries.recommend';
        // 三个商品
        $commodity1 = factory(Commodity::class)->create([
            'user_id' => $userId,
        ]);
        $commodity2 = factory(Commodity::class)->create([
            'user_id' => $userId,
        ]);
        $commodity3 = factory(Commodity::class)->create([
            'user_id' => $userId,
        ]);

        $returnPlan1 = factory(ReturnPlanEntry::class)->create([
            'user_id' => $userId,
            'warehouse_id' => $warehouseId,
        ]);
        $returnPlan2 = factory(ReturnPlanEntry::class)->create([
            'user_id' => $userId,
            'warehouse_id' => $warehouseId,
        ]);
        $returnPlan3 = factory(ReturnPlanEntry::class)->create([
            'user_id' => $userId,
            'warehouse_id' => $warehouseId,
        ]);

        // 退仓箱子，每个退仓清点都设置一个箱子，每个箱子内设置两个产品
        $returnPlanBox1 = factory(ReturnPlanEntryBox::class)->create([
            'entry_id' => $returnPlan1->id,
            'trackingNumber' => 'returnPlanBox1',
        ]);
        $returnPlanBox2 = factory(ReturnPlanEntryBox::class)->create([
            'entry_id' => $returnPlan2->id,
            'trackingNumber' => 'returnPlanBox2',
        ]);
        $returnPlanBox3 = factory(ReturnPlanEntryBox::class)->create([
            'entry_id' => $returnPlan3->id,
            'trackingNumber' => 'returnPlanBox3',
        ]);

        // 创建退仓箱子物品详情
        // 箱子1 两个产品
        $returnPlanBoxItem1 = factory(ReturnPlanEntryBoxItem::class)->create([
            'count' => 1,
            'commodity_id' => $commodity1->id,
            'box_id' => $returnPlanBox1->id,
        ]);

        $returnPlanBoxItem2 = factory(ReturnPlanEntryBoxItem::class)->create([
            'count' => 2,
            'commodity_id' => $commodity2->id,
            'box_id' => $returnPlanBox1->id,
        ]);

        // 箱子2 两个产品
        $returnPlanBoxItem3 = factory(ReturnPlanEntryBoxItem::class)->create([
            'count' => 3,
            'commodity_id' => $commodity2->id,
            'box_id' => $returnPlanBox2->id,
        ]);
        $returnPlanBoxItem4 = factory(ReturnPlanEntryBoxItem::class)->create([
            'count' => 4,
            'commodity_id' => $commodity3->id,
            'box_id' => $returnPlanBox2->id,
        ]);

        // 箱子3 两个产品
        $returnPlanBoxItem5 = factory(ReturnPlanEntryBoxItem::class)->create([
            'count' => 5,
            'commodity_id' => $commodity3->id,
            'box_id' => $returnPlanBox3->id,
        ]);
        $returnPlanBoxItem6 = factory(ReturnPlanEntryBoxItem::class)->create([
            'count' => 6,
            'commodity_id' => $commodity1->id,
            'box_id' => $returnPlanBox3->id,
        ]);

        // 开始制作清点数据，每个箱子对应一个清点单，每个清点单有两个产品
        $stockTake1 = factory(InboundOrderStocktake::class)->create([
            'status' => 'printed',
            'source' => InboundOrderStocktake::SOURCE_TYPE_RETURN_PLAN,
            'source_id' => $returnPlan1->id,
            'user_id' => $userId,
            'is_robot_job' => false,
        ]);
        $stockTake2 = factory(InboundOrderStocktake::class)->create([
            'status' => 'printed',
            'source' => InboundOrderStocktake::SOURCE_TYPE_RETURN_PLAN,
            'source_id' => $returnPlan2->id,
            'user_id' => $userId,
            'is_robot_job' => false,
        ]);
        $stockTake3 = factory(InboundOrderStocktake::class)->create([
            'status' => 'printed',
            'source' => InboundOrderStocktake::SOURCE_TYPE_RETURN_PLAN,
            'source_id' => $returnPlan3->id,
            'user_id' => $userId,
            'is_robot_job' => false,
        ]);

        // 制作清点单详情数据
        $stockTakeItem1 = factory(InboundOrderStocktakeItem::class)->create([
            'stocktake_id' => $stockTake1->id,
            'commodity_id' => $returnPlanBoxItem1->commodity_id,
            'warehouse_id' => $warehouseId,
            'count' => $returnPlanBoxItem1->count,
            'user_id' => $userId,
            'box_id' => $returnPlanBoxItem1->box_id,
            'put_item_count' => 0,
        ]);
        $stockTakeItem2 = factory(InboundOrderStocktakeItem::class)->create([
            'stocktake_id' => $stockTake1->id,
            'commodity_id' => $returnPlanBoxItem2->commodity_id,
            'warehouse_id' => $warehouseId,
            'count' => $returnPlanBoxItem2->count,
            'user_id' => $userId,
            'box_id' => $returnPlanBoxItem2->box_id,
            'put_item_count' => 0,
        ]);

        $stockTakeItem3 = factory(InboundOrderStocktakeItem::class)->create([
            'stocktake_id' => $stockTake2->id,
            'commodity_id' => $returnPlanBoxItem3->commodity_id,
            'warehouse_id' => $warehouseId,
            'count' => $returnPlanBoxItem3->count,
            'user_id' => $userId,
            'box_id' => $returnPlanBoxItem3->box_id,
            'put_item_count' => 0,
        ]);
        $stockTakeItem4 = factory(InboundOrderStocktakeItem::class)->create([
            'stocktake_id' => $stockTake2->id,
            'commodity_id' => $returnPlanBoxItem4->commodity_id,
            'warehouse_id' => $warehouseId,
            'count' => $returnPlanBoxItem4->count,
            'user_id' => $userId,
            'box_id' => $returnPlanBoxItem4->box_id,
            'put_item_count' => 0,
        ]);

        $stockTakeItem5 = factory(InboundOrderStocktakeItem::class)->create([
            'stocktake_id' => $stockTake3->id,
            'commodity_id' => $returnPlanBoxItem5->commodity_id,
            'warehouse_id' => $warehouseId,
            'count' => $returnPlanBoxItem5->count,
            'user_id' => $userId,
            'box_id' => $returnPlanBoxItem5->box_id,
            'put_item_count' => 0,
        ]);
        $stockTakeItem6 = factory(InboundOrderStocktakeItem::class)->create([
            'stocktake_id' => $stockTake3->id,
            'commodity_id' => $returnPlanBoxItem6->commodity_id,
            'warehouse_id' => $warehouseId,
            'count' => $returnPlanBoxItem6->count,
            'user_id' => $userId,
            'box_id' => $returnPlanBoxItem6->box_id,
            'put_item_count' => 0,
        ]);

        // 触发下错误
        $stockTakeItem6->warehouse_id = 2;
        $stockTakeItem6->save();

        // 走批量查询清点数据接口，看下能否批量拿到清点数据
        $stockTakeUrl = 'admin.warehouse-storage.get-stock-take';
        $requestData = [
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_RETURN_PLAN,
            'tracking' => "{$returnPlanBox1->trackingNumber},{$returnPlanBox2->trackingNumber}",
        ];
        $response = $this->adminSignIn()->get(route($stockTakeUrl, $requestData));
        $response->assertOk();

        // 整理下数据，开始走批量储位推荐
        $requestData = [
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_RETURN_PLAN,
            'is_batch_stocktake' => true,
            'stocktake_id' => "{$stockTake1->id},{$stockTake2->id},{$stockTake3->id}",
        ];

        $response = $this->adminSignIn()->get(route($url, $requestData));
        $response->assertStatus(422);
        $content = json_decode($response->content(), true);
        $this->assertEquals('不可以同时推荐多个仓库仓库的清点单', $content['message']);

        // 修正数据
        $stockTakeItem6->warehouse_id = $warehouseId;
        $stockTakeItem6->save();

        // 再次请求
        $response = $this->adminSignIn()->get(route($url, $requestData));
        $response->assertOk();
        $content = json_decode($response->content(), true);

//        print_r($content['data']['data']);die;

        $batchUrl = 'admin.return-plan-entries.put-away-batch-shelves';
        // 根据推荐回来的储位，开始整理上架数据
        $shelvesData = $content['data']['data'];
        foreach ($shelvesData as $k => &$datum) {
            if ($datum['storage_area'] != Warehouse::AREA_STACK) {
                unset($shelvesData[$k]);
            }
            $datum['count'] = $datum['stock_count'];
            $datum['maxcount'] = $datum['stock_count'];
        }
        $requestData = [
            'shelves_data' => $shelvesData,
            'stocktake_id' => "{$stockTake1->id},{$stockTake2->id},{$stockTake3->id}",
        ];
        $response = $this->adminSignIn()->post(route($batchUrl), $requestData);
        $response->assertOk();

        // 上架成功， 看下出入库日志
        $log = WarehouseInventoryLog::query()->orderByDesc('id')->get()->toArray();
        $this->assertCount(6, $log);
        // 看下批次
        $batch = PutawayWarehouseStorageBatch::query()->orderByDesc('id')->get()->toArray();
        // 应该是6个批次
        $this->assertCount(6, $batch);

        // 看下储位箱子
        $box = WarehouseStorageBox::query()->orderByDesc('id')->get()->toArray();
        // 占据了3个储位，应该三个箱子
        $this->assertCount(3, $box);

        // 看下上架批次
        $boxItem = WarehouseStorageBoxCommodity::query()->orderByDesc('id')->get()->toArray();
        // 应该有6个上架批次
        $this->assertCount(6, $boxItem);
    }

    public function testBindBoxTrackingRequest()
    {
        $url = 'admin.warehouse-entries.bind-box-tracking';
        $this->adminSignIn();

        $this->patch(route($url))
            ->assertStatus(400)
            ->assertJson([
                'message' => 'box id 字段必须填写'
            ]);

        $this->patch(route($url), [
            'boxId' => '1234567890'
        ])
            ->assertStatus(400)
            ->assertJson([
                'message' => 'boxId 参数不合法。'
            ]);

        $box = factory(InboundOrderBox::class)->create();
        $this->patch(route($url), [
            'boxId' => $box->id
        ])
            ->assertStatus(400)
            ->assertJson([
                'message' => '箱子还未进行签收，不能绑定tracking',
            ]);

        $box->state = InboundOrderBox::STATE_RECEIVED;
        $box->save();

        $this->patch(route($url), [
            'boxId' => $box->id
        ])
            ->assertStatus(400)
            ->assertJson([
                'message' => 'tracking no 字段必须填写'
            ]);

        // 尝试一下追踪号重复的情况
        $this->patch(route($url), [
            'boxId' => $box->id,
            'tracking_no' => $box->tracking_no
        ])
            ->assertStatus(422)
            ->assertJson([
                'message' => '该追踪号在半年内已经绑定过，请更换一个'
            ]);

        $response = $this->patch(route($url), [
            'boxId' => $box->id,
            'tracking_no' => '1234567890'
        ]);
        $response->assertOk();

        // 查看数据是否正确
        $box->refresh();
        $this->assertEquals('1234567890', $box->tracking_no);
        $this->assertNotNull($box->tracking_at);

        // 查看站内信数据
        $message = Message::query()->latest('id')->first()->toArray();

        $inbound = $box->entry;
        $this->assertEquals('binding_box_tracking_success', $message['template']);
        $this->assertEquals($inbound->user_id, $message['recipient_id']);
        $this->assertEquals('user', $message['recipient_type']);
        $this->assertEquals($inbound->warehouse_id, $message['warehouse_id']);
        $this->assertEquals($box->boxId, $message['content']['box']);
        $this->assertEquals($inbound->entryId, $message['content']['order_no']);
        $this->assertEquals('1234567890', $message['content']['tracking_no']);
    }

    public function testDoPutAwayWhenExpressDoPut()
    {
        // 测试一下快递类型的入库单，上架的时候，箱子状态是否改变， 以及在上架之前的数量判断
        $entry = factory(InboundOrder::class)->create([
            'entry_type' => InboundOrder::TYPE_EXPRESS,
            'warehouse_id' => 1,
        ]);
        $commodity = factory(Commodity::class)->create();
        $box = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
            'boxId' => 1,
        ]);
        $item = factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $box->id,
            'count' => 30,
        ]);
        $box->state = InboundOrderBox::STATE_STOCKTAKE;
        $box->save();

        // 整理上架数据
        // 拿出来一个储位，整理上架数据
        $storage = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->where('allow_type', 'all')
            ->orderBy('id')
            ->first();
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();
        $item1 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity->id,
            'count' => 30,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
        ]);

//        $requestData = [
//            'id' => $entry->id,
//            'stocktake_id' => $stockTake->id,
//            'shelves_data' => [
//                [
//                    'commodity_id' => $commodity->id,
//                    'SKU' => $commodity->SKU,
//                    'barCode' => $commodity->barCode,
//                    'storage_area' => Warehouse::AREA_STACK,
//                    'container_id' => $storage->container_id,
//                    'container_type' => $storage->container_type,
//                    'count' => 40,
//                    'maxcount' => '100',
//                    'stocktake_item_id' => $item1->id,
//                ],
//            ],
//        ];
//        $response = $this->adminSignIn()->post(route('admin.warehouse-entries.do-put-away'), $requestData);
//        $response->assertStatus(422)
//            ->assertJson([
//                'message' => '本次清点需要上架的数量，加上此入库单已经上架的数量，已经超过了已签收箱子内产品的数量'
//            ]);

        // 在正常上架一次试试
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    'commodity_id' => $commodity->id,
                    'SKU' => $commodity->SKU,
                    'barCode' => $commodity->barCode,
                    'storage_area' => Warehouse::AREA_STACK,
                    'container_id' => $storage->container_id,
                    'container_type' => $storage->container_type,
                    'count' => 30,
                    'maxcount' => '100',
                    'stocktake_item_id' => $item1->id,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post(route('admin.warehouse-entries.do-put-away'), $requestData);
        $response->assertOk();

        // 查看一下箱子状态，
        $box->refresh();
        $this->assertEquals(InboundOrderBox::STATE_CHECKED, $box->state);

//        $requestData = [
//            'id' => $entry->id,
//            'stocktake_id' => $stockTake->id,
//            'shelves_data' => [
//                [
//                    'commodity_id' => $commodity->id,
//                    'SKU' => $commodity->SKU,
//                    'barCode' => $commodity->barCode,
//                    'storage_area' => Warehouse::AREA_STACK,
//                    'container_id' => $storage->container_id,
//                    'container_type' => $storage->container_type,
//                    'count' => 30,
//                    'maxcount' => '100',
//                    'stocktake_item_id' => $item1->id,
//                ],
//            ],
//        ];
//        $response = $this->adminSignIn()->post(route('admin.warehouse-entries.do-put-away'), $requestData);
//        $response->assertStatus(422)
//            ->assertJson([
//                'message' => '箱子 1 已经上架过，不能再次上架'
//            ]);

        // 修改1号箱子的状态，再试一次
//        $box->state = InboundOrderBox::STATE_STOCKTAKE;
//        $box->save();
//        $response = $this->adminSignIn()->post(route('admin.warehouse-entries.do-put-away'), $requestData);
//        $response->assertStatus(422)
//            ->assertJson([
//                'message' => '本次清点需要上架的数量，加上此入库单已经上架的数量，已经超过了已签收箱子内产品的数量'
//            ]);
    }

    /**
     * 测试一下，一个商品先上架一次，然后第二次上架两个储位，查看第二个储位的上架数量是否会收到第一个储位的牵连
     * @test
     * @group test-put-away-one-commodity-two-put
     */
    public function testDoPutAwayWhenPutAwayOneComodityTwoPut()
    {
        $url = route('admin.warehouse-entries.do-put-away');
        $commodity1 = factory(Commodity::class)->create();
        // 整理第一次上架数据
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();
        $item1 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity1->id,
            'count' => 20,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
        ]);
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        // 查找一个流通区储位
        $storageRack = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_RACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->first();

        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    'commodity_id' => $commodity1->id,
                    'SKU' => $commodity1->SKU,
                    'storage_area' => $storageRack->storage_area,
                    'container_id' => $storageRack->container_id,
                    'count' => 20,
                    'maxcount' => '100',
                    'stocktake_item_id' => $item1->id
                ],
            ]
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();

        // 查看储位情况
        $storageRack->fresh();
        $this->assertEquals(20, $storageRack->total_mounted_count);

        // --------------------- 开始第二次上架
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();
        $item1 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity1->id,
            'count' => 100,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
        ]);
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        // 查找一个 密集区储位
        $storageStack = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->first();

        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                // 上架一个流通区，在上架一个密集区
                [
                    'commodity_id' => $commodity1->id,
                    'SKU' => $commodity1->SKU,
                    'storage_area' => $storageRack->storage_area,
                    'container_id' => $storageRack->container_id,
                    'count' => 80,
                    'maxcount' => '100',
                    'stocktake_item_id' => $item1->id
                ],
                [
                    'commodity_id' => $commodity1->id,
                    'SKU' => $commodity1->SKU,
                    'storage_area' => $storageStack->storage_area,
                    'container_id' => $storageStack->container_id,
                    'count' => 20,
                    'maxcount' => '20',
                    'stocktake_item_id' => $item1->id
                ],
            ]
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();

        $storageStack->refresh();
        $storageRack->fresh();
        $this->assertEquals(20, $storageStack->total_mounted_count);
        $this->assertEquals(100, $storageRack->total_mounted_count);
    }

    /**
     * 1. 后续上架，流通区没放满就去放了密集区，查看是否会报错
     * @test
     * @group test-not-full-do-put-away-two
     * @return void
     */
    public function testDoPutAwayWhenNotFullDoPutAwayTwo()
    {
        $url = route('admin.warehouse-entries.do-put-away');
        // 先测试第一种情况
        $commodity1 = factory(Commodity::class)->create();
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();

        $item1 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity1->id,
            'count' => 5,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
        ]);
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        // 查找一个流通区储位
        $storageRack = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_RACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->first();
        // 先给流通区上架5个, 最大数量填 10
        // 整理需要上架的商品数据
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    'commodity_id' => $commodity1->id,
                    'SKU' => $commodity1->SKU,
                    'storage_area' => $storageRack->storage_area,
                    'container_id' => $storageRack->container_id,
                    'count' => 5,
                    'maxcount' => '10',
                    'stocktake_item_id' => $item1->id,
                ],
            ]
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();

        // ok 上架成功，现在流通区不满，同一个商品直接上架密集区，查看是否会报错
        // 查找一个密集区储位
        $storageStack = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->first();
        $item3 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity1->id,
            'count' => 5,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
        ]);
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    'commodity_id' => $commodity1->id,
                    'SKU' => $commodity1->SKU,
                    'storage_area' => $storageStack->storage_area,
                    'container_id' => $storageStack->container_id,
                    'count' => 5,
                    'maxcount' => '10',
                    'stocktake_item_id' => $item3->id,
                ],
            ]
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        // ok 正常报错，捕获一下错误
        $response->assertStatus(422);
        $content = json_decode($response->content(), true);
        $this->assertEquals('商品：' . $commodity1->SKU . ' 发货区域为流通区首次上架流通区储位时必须放满', $content['message']);
        // 再试一下， 极端情况，上架的有流通和密集，加起来流通区方面，看下这种情况能否上架
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();

        $item2 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity1->id,
            'count' => 10,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
        ]);
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    'commodity_id' => $commodity1->id,
                    'SKU' => $commodity1->SKU,
                    'storage_area' => $storageStack->storage_area,
                    'container_id' => $storageStack->container_id,
                    'count' => 5,
                    'maxcount' => '10',
                    'stocktake_item_id' => $item2->id,
                ],
                [
                    'commodity_id' => $commodity1->id,
                    'SKU' => $commodity1->SKU,
                    'storage_area' => $storageRack->storage_area,
                    'container_id' => $storageRack->container_id,
                    'count' => 5,
                    'maxcount' => '10',
                    'stocktake_item_id' => $item2->id,
                ],
            ]
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        // ok 成功上架
        $response->assertOk();
    }

    /**
     * 2. 首次上架， 同时上架了流通区和密集区，流通区没放满是否会报错
     * @test
     * @group test-not-full-do-put-away
     * @return void
     */
    public function testDoPutAwayWhenNotFullDoPutAway()
    {
        $url = route('admin.warehouse-entries.do-put-away');
        // 先测试第一种情况
        $commodity1 = factory(Commodity::class)->create();
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();

        $item1 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity1->id,
            'count' => 10,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
        ]);
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        // 清点10个, 上 5个流通，5个密集，流通区设置最大数量10
        // 查找一个流通区储位
        $storageRack = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_RACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->first();
        // 查找一个密集区储位
        $storageStack = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->first();

        // 进行头程上架操作
        // 整理需要上架的商品数据
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
        ];
        $shelvesData = [
            [
                'commodity_id' => $commodity1->id,
                'SKU' => $commodity1->SKU,
                'storage_area' => $storageRack->storage_area,
                'container_id' => $storageRack->container_id,
                'count' => 5,
                'maxcount' => '10',
                'stocktake_item_id' => $item1->id,
            ],
            [
                'commodity_id' => $commodity1->id,
                'SKU' => $commodity1->SKU,
                'storage_area' => $storageStack->storage_area,
                'container_id' => $storageStack->container_id,
                'count' => 5,
                'maxcount' => '5',
                'stocktake_item_id' => $item1->id,
            ],
        ];
        $requestData['shelves_data'] = $shelvesData;

        // 开始上架，查看是否报错
        $response = $this->adminSignIn()->post($url, $requestData);
        // ok 正常报出来了错误, 验证下错误
        $response->assertStatus(422);
        $content = json_decode($response->content(), true);
        $this->assertEquals('商品：' . $commodity1->SKU . ' 发货区域为流通区首次上架流通区储位时必须放满', $content['message']);

        // 再试下正确上架情况，看下是否影响到了 正常的上架流程
        $requestData['shelves_data'] = [
            [
                'commodity_id' => $commodity1->id,
                'SKU' => $commodity1->SKU,
                'storage_area' => $storageRack->storage_area,
                'container_id' => $storageRack->container_id,
                'count' => 5,
                'maxcount' => '5',
                'stocktake_item_id' => $item1->id,
            ],
            [
                'commodity_id' => $commodity1->id,
                'SKU' => $commodity1->SKU,
                'storage_area' => $storageStack->storage_area,
                'container_id' => $storageStack->container_id,
                'count' => 5,
                'maxcount' => '5',
                'stocktake_item_id' => $item1->id,
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();
    }

    /**
     * @test
     * @group api-params-validate-query
     * @group api-params-validate-query-2
     * @return void
     */
    public function testEntryDetailSuccess()
    {
        $this->adminSignIn();

        $baseUrl = 'admin.warehouse-entries.detail';
        $warehouseEntry = factory(InboundOrder::class)->create([
            'user_id' => 80000,
        ]);
        $response = $this->get(route($baseUrl, ['id' => $warehouseEntry->id]));
        $content = json_decode($response->content(), true);
        $response->assertOk();

        $response = $this->get(route($baseUrl, ['id' => 'asdasd']));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 必须是个整数', $content['message']);

        $response = $this->get(route($baseUrl, ['id' => '-2']));
        $response->assertStatus(400);
        $content = json_decode($response->content(), true);
        $this->assertEquals('id 的最小长度为 1 位', $content['message']);
    }

    /**
     * 只有清点之前，才能修改转运属性
     * @group BulkEntryStockTakeAndPuaAwayTest
     */
    public function testUpdateWhenCanChangeTransportBeforeStockTake()
    {
        $warehouseEntry = factory(InboundOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
            'entryId' => $this->faker->word(),
            'is_transport' => false,
            'is_truck' => false,
        ]);

        // 未清点时，可以修改转运属性
        $this->adminSignIn()->patch(route('admin.warehouse-entries.update', [
            'warehouse_entry' => $warehouseEntry->id,
        ]), [
            'data' => [
                'is_transport' => true,
            ]
        ])->assertStatus(200);
        $this->assertEquals($warehouseEntry->refresh()->is_transport, true);

        // 如果已有清点，则不能修改
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'source' => InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_NON_TRANSPORT,
            'source_id' => $warehouseEntry->id,
            'status' => InboundOrderStocktake::STATUS_PRINTED,
        ]);
        $response = $this->adminSignIn()->patch(route('admin.warehouse-entries.update', [
            'warehouse_entry' => $warehouseEntry->id,
        ]), [
            'data' => [
                'is_transport' => false,
            ]
        ]);
        $response->assertStatus(400);
        $this->assertStringContainsString("当前头程已经开始清点，不可修改转运属性", $response->json('message'));
    }


    /**
     * @test
     * @group unit-http-admin-warehouse-entries-controller
     */
    public function testIndexWhenExportSku()
    {
        $this->adminSignIn();
        $commodityList = [
            'com1' => factory(Commodity::class)->create([
                'user_id' => 80000,
            ]),
            'com2' => factory(Commodity::class)->create([
                'user_id' => 80000,
            ])
        ];
        // 组织一下测试数据
        $order = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'user_id' => 80000,
        ]);
        $box = factory(InboundOrderBox::class)->create([
            'entry_id' => $order->id,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $commodityList['com1']->id,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $commodityList['com2']->id,
        ]);
        $order->load('items');
        $order = collect([$order]);
        $entries = InboundOrder::getFirstPutOnTimeBatch($order);

        $export = (new InboundOrderWriter($entries, '小包头程单导出'));
        $exportData = $export->toDataArray();
        $order = $order->first()->load('items.commodity');
        $commoditySku = '';
        foreach ($order->items as $boxItem) {
            $commoditySku .= $boxItem->commodity->SKU . '*' . $boxItem->count . ';';
        }
        // 查看到导出的数据中是否有SKU * 数量;
        $this->assertEquals($exportData[0][9], $commoditySku);
    }

    /**
     * @test
     * @group admin-filter-warehouse-entry-order-stocking-test
     * @return void
     */
    public function testIndexWhenFilterReturnOrderStocking()
    {
        $warehouseEntryOrder1 = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        $warehouseEntryOrder1->state = InboundOrder::STATE_CONFIRMED;
        $warehouseEntryOrder1->save();

        // 普通查询看下效果
        $url = '/admin/warehouse-entries';

        $response = $this->adminSignIn()->get($url);
        $content = json_decode($response->content(), true);
        $response->assertOk();
        // 数据能够正常地查找出来
        $this->assertEquals(1, $content['data']['total']);
        // 看下数据状态
        $this->assertEquals(InboundOrder::STATE_CONFIRMED, $content['data']['data'][0]['show_state']);

        // 接下来加入参数筛选，筛选一个清点中的单，看看返回结果
        $query = [
            'state' => InboundOrder::SHOW_STATE_STOCKING,
        ];
        $response = $this->adminSignIn()->get($url . '?' . http_build_query($query));
        $response->assertOk();

        $content = json_decode($response->content(), true);
        // 这个时候查询 出来0个数据是正常的
        $this->assertEquals(0, $content['data']['total']);
        // 接下来构建一个有清点状态的订单，看看能否查询的到。
        $entryOrder2 = factory(InboundOrder::class)->create([
            'state' => InboundOrder::STATE_CONFIRMED,
            'warehouse_id' => 1,
        ]);

        $stockTake2 = factory(InboundOrderStocktake::class)->create([
            'source' => InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'source_id' => $entryOrder2->id,
            'status' => InboundOrderStocktake::STATUS_PRINTED,
        ]);
        // 手动修改一些属性
        $entryOrder2->state = InboundOrder::STATE_CONFIRMED;
        $entryOrder2->save();
        $stockTake2->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake2->save();

        // 进行一次 普通查询看看是否能查出来两单
        $response = $this->adminSignIn()->get($url);
        $response->assertOk();
        $content = json_decode($response->content(), true);
        $this->assertEquals(2, $content['data']['total']);

        // 这个时候加上状态筛选,看能否查询到以清点的订单
        $response = $this->adminSignIn()->get($url . '?' . http_build_query($query));
        $response->assertOk();
        $content = json_decode($response->content(), true);
        // 检查一下数据是否正常
        $data = $content['data'];
        // 首先现在查出来的这一单肯定是刚才构造出来的这一单
        $this->assertEquals(1, $data['total']);
        $count = collect($data['data'])->filter(function ($row) use ($entryOrder2) {
            return $row['id'] == $entryOrder2->id;
        })->count();
        $this->assertEquals(1, $count);

        // 查看返回回来的状态
        $this->assertEquals(InboundOrder::SHOW_STATE_STOCKING, $data['data'][0]['show_state']);

        // 测试查询 已删除的订单
        $entryOrder3 = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        $entryOrder3->deleted_at = now();
        $entryOrder3->save();

        // 查询已删除的订单
        $query = [
            'state' => InboundOrder::SHOW_STATE_DELETED,
        ];
        $response = $this->adminSignIn()->get($url . '?' . http_build_query($query));
        $response->assertOk();
        $content = json_decode($response->content(), true);
        // 检查一下数据是否正常
        $data = $content['data'];
        $this->assertEquals(1, $data['total']);
        $this->assertEquals(InboundOrder::SHOW_STATE_DELETED, $data['data'][0]['show_state']);
    }

    /**
     * 整理一下清点数据
     */
    public function arrangeStockTakeData()
    {
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();

        $item = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $this->commodity1,
            'count' => 20,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
        ]);

        return [$stockTake->id, $item->id];
    }

    /**
     * 普通上架一个卡板区，查看能否上架成功，并且查看出入库日志是否正常
     * @group test-bulk-ordinary-tray-put-away
     */
    public function testDoPutAwayWhenOrdinaryTrayPutAway()
    {
        $url = route('admin.warehouse-entries.do-put-away');

        // 拿取清点数据
        list($stockTakeId, $itemId) = $this->arrangeStockTakeData();

        $warehouseId = 1;
        // 整理新的头程数据
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => $warehouseId,
            'is_transport' => false,
            'is_truck' => false,
        ]);
        $warehouseEntryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
        ]);
        $warehouseEntryBoxItem = factory(InboundOrderBoxItem::class)->create([
            'box_id' => $warehouseEntryBox->id,
            'commodity_id' => $this->commodity1->id,
        ]);

        // 卡板区
        factory(WarehouseStorage::class)->create([
            'commodity_id' => null,
            'storage_area' => Warehouse::AREA_STACK,
            'warehouse_id' => $warehouseId,
            'container_id' => 11,
            'container_type' => Warehouse::CONTAINER_AREA_TYPE_TRAY
        ]);

        // 查找一个密集区储位
        $storage = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', $warehouseId)
            ->where('container_id', 11)
            ->orderBy('id')
            ->first();

        // 整理需要上架的商品数据
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTakeId,
            'shelves_data' => [
                [
                    'commodity_id' => $this->commodity1->id,
                    'SKU' => $this->commodity1->SKU,
                    'storage_area' => Warehouse::AREA_STACK,
                    'container_id' => $storage->container_id,
                    'container_type' => $storage->container_type,
                    'count' => 20,
                    'maxcount' => '20',
                    'stocktake_item_id' => $itemId,
                ]
            ],
        ];

        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();

        // 查看下出入库日志
        $log = WarehouseInventoryLog::query()->orderByDesc('id')->first();
        // 出入库这里记载的应该就是卡板区了
        $this->assertEquals(Warehouse::CONTAINER_AREA_TYPE_TRAY, $log->container_type);
    }

    /**
     * 后续上架流通区相关的单元测试3
     * @test
     * @group test-bulk-follow-up-away-rack3-ok
     */
    public function testDoPutAwayWhenFollowUpAwayRack3()
    {
        // -------------- 测试异常情况 同一批上架，上了一部分流通区，一部分密集区，流通区未上满应该报错
        // 拿取清点数据
        list($stockTakeId, $itemId) = $this->arrangeStockTakeData();
        // 整理测试数据
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'is_transport' => false,
            'is_truck' => false,
        ]);
        // 拿2个密集区出来
        $storageRack = WarehouseStorage::query()
            ->whereNull('commodity_id')
            ->where([
                'warehouse_id' => 1,
                'storage_area' => Warehouse::AREA_STACK,
            ])
            ->first();

        $storageStack = WarehouseStorage::query()
            ->whereNull('commodity_id')
            ->where([
                'warehouse_id' => 1,
                'storage_area' => Warehouse::AREA_STACK,
            ])->whereNotIn('id', [$storageRack->id])
            ->first();

        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTakeId,
            'shelves_data' => [
                [
                    'commodity_id' => $this->commodity1->id,
                    'SKU' => $this->commodity1->SKU,
                    'storage_area' => Warehouse::AREA_STACK,
                    'container_id' => $storageStack->container_id,
                    'count' => 12,
                    'maxcount' => '20',
                    'stocktake_item_id' => $itemId,
                ],
                [
                    'commodity_id' => $this->commodity1->id,
                    'SKU' => $this->commodity1->SKU,
                    'storage_area' => Warehouse::AREA_STACK,
                    'container_id' => $storageRack->container_id,
                    'count' => 8,
                    'maxcount' => '20',
                    'stocktake_item_id' => $itemId,
                ],
            ],
        ];
        $url = route('admin.warehouse-entries.do-put-away');
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(200);
        //$this->assertEquals($content['message'], "商品：{$this->commodity1->SKU} 发货区域为流通区首次上架流通区储位时必须放满");
    }

    /**
     * 商品首次上架之前，发货区域就已经存在，这时候验证一系列操作是否可行
     * @test
     * @group test-bulk-first-put-but-commodity-area-not-empty
     * @return void
     */
    public function testDoPutAwayWhenFirstPutButCommodityAreaNotEmpty()
    {
        // 首先给基础数据整理一下，
        // 拿取清点数据
        $url = route('admin.warehouse-entries.do-put-away');
        list($stockTakeId, $itemId) = $this->arrangeStockTakeData();
        // 开始进行上架操作
        // 整理测试数据
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'is_transport' => false,
            'is_truck' => false,
        ]);
        // -------------- 第一种情况 -------------
        // 测试商品首次上架之前， 就已经存在发货区域，并且发货区域是密集区，那么测试一下是否会报错
        // 查找一个空的流通区储位
        $storage = WarehouseStorage::query()
            ->where('warehouse_id', 1)
            ->whereNull('commodity_id')
            ->where('storage_area', Warehouse::AREA_RACK)
            ->first();

        $commodityArea = CommodityWarehouse::query()
            ->where(["commodity_id" => $this->commodity1->id, 'warehouse_id' => 1])
            ->first();

        /*// 上架一个不存在的储位
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTakeId,
            'shelves_data' => [
                [
                    'commodity_id' => $this->commodity1->id,
                    'SKU' => $this->commodity1->SKU,
                    'storage_area' => Warehouse::AREA_RACK,
                    'container_id' => $storage->container_id,
                    'count' => 20,
                    'maxcount' => '20',
                    'stocktake_item_id' => $itemId,
                ]
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertEquals($content['message'], "SKU：{$this->commodity1->SKU} 发货区域为密集区只能上架密集区储位");*/

        // 测试另外一种情况， 如果首次上架要上架密集区， 但是发货区域是流通区，查看是否会报错
        $commodityArea->storage_area = Warehouse::AREA_RACK;
        $commodityArea->save();

        // 找一个新储位
        $storage = WarehouseStorage::query()
            ->where('warehouse_id', 1)
            ->whereNull('commodity_id')
            ->where('storage_area', Warehouse::AREA_STACK)
            ->first();
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTakeId,
            'shelves_data' => [
                [
                    'commodity_id' => $this->commodity1->id,
                    'SKU' => $this->commodity1->SKU,
                    'storage_area' => Warehouse::AREA_STACK,
                    'container_id' => $storage->container_id,
                    'count' => 20,
                    'maxcount' => '20',
                    'stocktake_item_id' => $itemId,
                ]
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertEquals($content['message'], "商品：{$this->commodity1->SKU} 发货区域为流通区首次上架流通区储位时必须放满");
    }

    /**
     * 走清点上架， 查看基本验证的情况
     * @group test-bulk-warehouse-entry-first-put-away-validate
     */
    public function testDoPutAwayWhenFirstPutAwayValidateError()
    {
        // -------------- 测试异常参数的验证情况
        // 拿取清点数据
        list($stockTakeId, $itemId) = $this->arrangeStockTakeData();
        // 整理测试数据
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'is_transport' => false,
            'is_truck' => false,
        ]);
        // 拿一个密集区出来
        $storageStack = WarehouseStorage::query()
            ->whereNull('commodity_id')
            ->where([
                'warehouse_id' => 1,
                'storage_area' => Warehouse::AREA_STACK,
            ])
            ->first();
        $url = route('admin.warehouse-entries.do-put-away');

        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTakeId,
            'shelves_data' => [
                [
                    'commodity_id' => $this->commodity1->id,
                    'SKU' => $this->commodity1->SKU,
                    'storage_area' => Warehouse::AREA_STACK,
                    'container_id' => $storageStack->container_id,
                    'count' => 12,
                    'maxcount' => '20',
                ],
            ],
        ];
        $url = route('admin.warehouse-entries.do-put-away');
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertEquals($content['message'], '清点详情字段必须填写');

        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTakeId,
            'shelves_data' => [
                [
                    'commodity_id' => $this->commodity1->id,
                    'SKU' => $this->commodity1->SKU,
                    'storage_area' => Warehouse::AREA_STACK,
                    'container_id' => $storageStack->container_id,
                    'count' => 12,
                    'maxcount' => '20',
                    'stocktake_item_id' => 333333333
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertEquals($content['message'], '清点详情 参数不合法。');

        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTakeId,
            'shelves_data' => [
                [
                    'commodity_id' => $this->commodity1->id,
                    'SKU' => $this->commodity1->SKU,
                    'storage_area' => Warehouse::AREA_STACK,
                    'container_id' => $storageStack->container_id,
                    'count' => 20,
                    'maxcount' => '20',
                    'stocktake_item_id' => 123
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertEquals($content['message'], '清点详情不存在');

        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();

        $item2 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $this->commodity1,
            'count' => 20,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
        ]);
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTakeId,
            'shelves_data' => [
                [
                    'commodity_id' => $this->commodity1->id,
                    'SKU' => $this->commodity1->SKU,
                    'storage_area' => Warehouse::AREA_STACK,
                    'container_id' => $storageStack->container_id,
                    'count' => 20,
                    'maxcount' => '20',
                    'stocktake_item_id' => $item2->id,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertEquals($content['message'], '清点详情和清点单对应不上');

        //发现清点中的商品没有进行上架
        $commodity1 = factory(Commodity::class)->create();
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTakeId,
            'shelves_data' => [
                [
                    'commodity_id' => $commodity1->id,
                    'SKU' => $commodity1->SKU,
                    'storage_area' => Warehouse::AREA_STACK,
                    'container_id' => $storageStack->container_id,
                    'count' => 20,
                    'maxcount' => '20',
                    'stocktake_item_id' => $item2->id,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertEquals($content['message'], '发现清点中的商品没有进行上架');

        //清点和上架数量不一致
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    'commodity_id' => $this->commodity1->id,
                    'SKU' => $this->commodity1->SKU,
                    'storage_area' => Warehouse::AREA_STACK,
                    'container_id' => $storageStack->container_id,
                    'count' => 10,
                    'maxcount' => '20',
                    'stocktake_item_id' => $item2->id,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertStringContainsString('商品：' . $this->commodity1->barCode . ' 清点剩余数量和预计上架数量不一致', $content['message']);
    }

    /**
     * 商品首次上架， 发货区域不存在，直接上架密集区，且会设置发货区域为密集区
     * @test
     * @group test-bulk-warehouse_entry-first-put-away-stack-test
     */
    public function testDoPutAwayWhenFirstPutAwayStack()
    {
        // 首先给基础数据整理一下，
        // 拿取清点数据
        list($stockTakeId, $itemId) = $this->arrangeStockTakeData();
        // 开始进行上架操作
        // 整理测试数据
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'is_transport' => false,
            'is_truck' => false,
        ]);
        // 找一个空的密集区储位，直接上架密集区
        $storage = WarehouseStorage::query()
            ->where('warehouse_id', 1)
            ->whereNull('commodity_id')
            ->where('storage_area', Warehouse::AREA_STACK)
            ->first();

        // 直接上架密集区
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTakeId,
            'shelves_data' => [
                [
                    'commodity_id' => $this->commodity1->id,
                    'SKU' => $this->commodity1->SKU,
                    'storage_area' => Warehouse::AREA_STACK,
                    'container_id' => $storage->container_id,
                    'count' => 20,
                    'maxcount' => '20',
                    'stocktake_item_id' => $itemId,
                ]
            ],
        ];
        $url = route('admin.warehouse-entries.do-put-away');
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertOk();
        // 查看下商品的发货区域
        $warehouseArea = CommodityWarehouse::query()
            ->where([
                'commodity_id' => $this->commodity1->id,
                'warehouse_id' => 1,
            ])->first();
        $this->assertEquals(Warehouse::AREA_STACK, $warehouseArea->storage_area);
    }

    /**
     * 非转运首次上架现只能上到密集区
     * @group test-bulk-warehouse_entry-first-put-away
     *
     */
    public function testDoPutAwayWhenFirstPutAway()
    {
        // 拿取清点数据
        list($stockTakeId, $itemId) = $this->arrangeStockTakeData();
        $stockTake = InboundOrderStocktake::query()->find($stockTakeId);
        // 开始进行上架操作
        // 整理测试数据
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'user_id' => 80000,
            'is_transport' => false,
            'is_truck' => false,
        ]);
        $url = route('admin.warehouse-entries.do-put-away');

        // 上架一个不存在的储位
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTakeId,
            'shelves_data' => [
                [
                    'commodity_id' => $this->commodity1->id,
                    'SKU' => $this->commodity1->SKU,
                    'storage_area' => Warehouse::AREA_STACK,
                    'container_id' => 10000000,
                    'count' => 20,
                    'maxcount' => '20',
                    'stocktake_item_id' => $itemId,
                ]
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertEquals('储位：10000000 不存在', $content['message']);

        // 如果要上架的储位已经有其他商品了， 那么查看会怎么报错
        // 查找一个流通区储位
        $storage = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->first();
        $storage->commodity_id = factory(Commodity::class)->create()->id;
        $storage->save();
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTakeId,
            'shelves_data' => [
                [
                    'commodity_id' => $this->commodity1->id,
                    'SKU' => $this->commodity1->SKU,
                    'storage_area' => Warehouse::AREA_STACK,
                    'container_id' => $storage->container_id,
                    'count' => 20,
                    'maxcount' => '20',
                    'stocktake_item_id' => $itemId,
                ]
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertEquals('储位：' . $storage->container_id . ' 已被其它商品占用', $content['message']);

        // 首次上架，上架数量超过储位最大容量，查看怎么报错
        // 查找一个密集区储位
        $storage = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->first();
        $storage->maxcount = 1;
        $storage->save();
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTakeId,
            'shelves_data' => [
                [
                    'commodity_id' => $this->commodity1->id,
                    'SKU' => $this->commodity1->SKU,
                    'storage_area' => Warehouse::AREA_STACK,
                    'container_id' => $storage->container_id,
                    'count' => 20,
                    'maxcount' => '1',
                    'stocktake_item_id' => $itemId,
                ]
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertEquals('储位：' . $storage->container_id . ' 当前容量已超最大容量', $content['message']);

        // 正式上架
        // 查找一个密集区储位
        $storage = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->first();
        // 整理需要上架的商品数据
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTakeId,
        ];
        $shelvesData = [
            [
                'commodity_id' => $this->commodity1->id,
                'SKU' => $this->commodity1->SKU,
                'storage_area' => $storage->storage_area,
                'container_id' => $storage->container_id,
                'count' => 20,
                'maxcount' => '20',
                'stocktake_item_id' => $itemId,
            ]
        ];
        $requestData['shelves_data'] = $shelvesData;

        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();
        // 首次上架成功，查看一些相关数据是否成功写入
        // 首先查看储位是否被占用
        $storage->refresh();
        $this->assertEquals($this->commodity1->id, $storage->commodity_id);
        $this->assertEquals(20, $storage->maxcount);
        $storage = WarehouseStorage::query()->find($storage->id);
        $this->assertEquals(20, $storage->total_mounted_count);

        // 查看出入库日志是否有问题
        $log = WarehouseInventoryLog::query()
            ->where('warehouse_id', $storage->warehouse_id)
            ->where('container_id', $storage->container_id)
            ->orderBy('id', 'desc')
            ->first();
        // 批次是否成功被创建
        $warehouseStorageCommodity = WarehouseStorageBoxCommodity::query()
            ->where('container_id', $storage->container_id)
            ->where('commodity_id', $this->commodity1->id)
            ->first();

        if (empty($warehouseStorageCommodity)) {
            throw new \Exception('批次创建失败');
        }
        // 批次数据是否正确
        $this->assertEquals(InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY, $warehouseStorageCommodity->source);
        $this->assertEquals(20, $warehouseStorageCommodity->count);
        $this->assertEquals($warehouseStorageCommodity->source_id, $entry->id);

        // 查看箱子数据是否正常写入
        $storage->refresh();
        $box = WarehouseStorageBox::query()->where('container_id', $storage->id)->first();
        if (empty($box)) {
            throw new \Exception('创建箱子失败');
        }
        $this->assertEquals($box->tracking_no, 'commodity-' . $storage->commodity_id);
        $this->assertEquals($box->tracking_no, 'commodity-' . $warehouseStorageCommodity->commodity_id);
        $this->assertEquals($box->id, $warehouseStorageCommodity->box_id);

        // 查看批次数据是否写入
        $batch = PutawayWarehouseStorageBatch::query()->where([
            'source' => InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
            'source_id' => $entry->id,
        ])->first();
        $this->assertNotNull($batch);
        $this->assertEquals('80000', $batch->user_id);
        $this->assertEquals('1', $batch->warehouse_id);

        // 老批次的 批次id查看是否插入
        $this->assertEquals($warehouseStorageCommodity->storage_batch_id, $batch->id);


        // 查看批次详情是否写入
        $batchItem = $batch->getCommodityBatch($storage->commodity_id);
        $this->assertNotNull($batchItem);
        $this->assertNotNull($batchItem->currency);

        // 查看下储位历史是否正常创建
        $history = $storage->currentHistory();
        $this->assertNotNull($history);
        $this->assertEquals(WarehouseStorage::TYPE_BOX, $history->type);
        $this->assertEquals(80000, $history->user_id);
        $this->assertEquals(InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY, $history->source);
        $this->assertEquals('USD', $history->currency);

        // 查看发货区域表是否正常创建
        $warehouseCommodityArea = CommodityWarehouse::query()
            ->where('commodity_id', $this->commodity1->id)
            ->where('warehouse_id', 1)
            ->first();
        if (empty($warehouseCommodityArea)) {
            throw new \Exception('生成发货区域失败');
        }
        $this->assertEquals(Warehouse::AREA_STACK, $warehouseCommodityArea->storage_area);

        /**
         * 首次上架成功，继续测试后续上架
         */
        // 整理新的头程数据
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'user_id' => 80000,
            'is_transport' => false,
            'is_truck' => false,
        ]);
        // 查找一个密集区储位
        $storage = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->first();
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();

        $item = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $this->commodity1,
            'count' => 20,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
        ]);
        // 整理需要上架的商品数据
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
        ];
        $shelvesData = [
            [
                'commodity_id' => $this->commodity1->id,
                'SKU' => $this->commodity1->SKU,
                'storage_area' => $storage->storage_area,
                'container_id' => $storage->container_id,
                'count' => 20,
                'maxcount' => '30',
                'stocktake_item_id' => $item->id,
            ]
        ];
        $stockTake->refresh();
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();

        $requestData['shelves_data'] = $shelvesData;

        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();
        // 首先查看储位是否被占用
        $storage = WarehouseStorage::query()->find($storage->id);
        $this->assertEquals($this->commodity1->id, $storage->commodity_id);
        $this->assertEquals(30, $storage->maxcount);
        $this->assertEquals(20, $storage->total_mounted_count);
        // 批次是否成功被创建
        $warehouseStorageCommodity = WarehouseStorageBoxCommodity::query()
            ->where('container_id', $storage->container_id)
            ->where('commodity_id', $this->commodity1->id)
            ->first();

        if (empty($warehouseStorageCommodity)) {
            throw new \Exception('批次创建失败');
        }
        // 批次数据是否正确
        $this->assertEquals(InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY, $warehouseStorageCommodity->source);
        $this->assertEquals(20, $warehouseStorageCommodity->count);
        $this->assertEquals($warehouseStorageCommodity->source_id, $entry->id);

        // 查看发货区域表是否正常创建
        $warehouseCommodityArea = CommodityWarehouse::query()
            ->where('commodity_id', $this->commodity1->id)
            ->where('warehouse_id', 1)
            ->first();
        $this->assertEquals(Warehouse::AREA_STACK, $warehouseCommodityArea->storage_area);

        /**
         * 测试同一密集区，继续上架
         */
        // 整理新的头程数据
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'user_id' => 80000,
            'is_transport' => false,
            'is_truck' => false,
        ]);
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();

        $item = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $this->commodity1,
            'count' => 20,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
        ]);
        // 沿用之前密集区储位
        // 整理需要上架的商品数据
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
        ];
        $shelvesData = [
            [
                'commodity_id' => $this->commodity1->id,
                'SKU' => $this->commodity1->SKU,
                'storage_area' => $storage->storage_area,
                'container_id' => $storage->container_id,
                'count' => 20,
                'maxcount' => '40',
                'stocktake_item_id' => $item->id,
            ]
        ];
        $requestData['shelves_data'] = $shelvesData;

        $stockTake->refresh();
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();

        $this->adminSignIn()->post($url, $requestData)->assertOk();
        // 首先查看储位是否被占用
        $storage = WarehouseStorage::query()->find($storage->id);
        $this->assertEquals($this->commodity1->id, $storage->commodity_id);
        $this->assertEquals(40, $storage->maxcount);
        $this->assertEquals(40, $storage->total_mounted_count);
        // 批次是否成功被创建
        $warehouseStorageCommodity = WarehouseStorageBoxCommodity::query()
            ->where('container_id', $storage->container_id)
            ->where('commodity_id', $this->commodity1->id)
            ->orderBy('id', 'desc')
            ->first();

        if (empty($warehouseStorageCommodity)) {
            throw new \Exception('批次创建失败');
        }
        // 批次数据是否正确
        $this->assertEquals(InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY, $warehouseStorageCommodity->source);
        $this->assertEquals(20, $warehouseStorageCommodity->count);
        $this->assertEquals($warehouseStorageCommodity->source_id, $entry->id);

        // 查看发货区域表是否正常创建
        $warehouseCommodityArea = CommodityWarehouse::query()
            ->where('commodity_id', $this->commodity1->id)
            ->where('warehouse_id', 1)
            ->first();
        $this->assertEquals(Warehouse::AREA_STACK, $warehouseCommodityArea->storage_area);
    }

    /**
     * 走清点上架流程，看下item_real_count 是否正确更新，情况2，一次清点上架多个商品
     * @test
     * @group test-bulk-warehouse-entry-item-real-count-ok
     * @group zpc-test-231227
     */
    public function testDoPutAwayWhenWarehouseEntryItemRealCount2Ok()
    {
        // 开始进行上架操作
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();

        $commodity1 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $commodity2 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $item1 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity1->id,
            'count' => 20,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
        ]);
        $item2 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity2->id,
            'count' => 20,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
        ]);

        // 整理测试数据
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'is_transport' => false,
            'is_truck' => false,
        ]);

        $containerRack = WarehouseStorage::query()->where([
            'warehouse_id' => 1,
            'commodity_id' => null,
            'storage_area' => Warehouse::AREA_STACK,
        ])->limit(2)->get();
        $containerRack1 = $containerRack[0];
        $containerRack2 = $containerRack[1];

        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    'commodity_id' => $commodity1->id,
                    'SKU' => $commodity1->SKU,
                    'storage_area' => Warehouse::AREA_STACK,
                    'container_id' => $containerRack1->container_id,
                    'count' => 20,
                    'maxcount' => '40',
                    'stocktake_item_id' => $item1->id,
                ],
                [
                    'commodity_id' => $commodity2->id,
                    'SKU' => $commodity2->SKU,
                    'storage_area' => Warehouse::AREA_STACK,
                    'container_id' => $containerRack2->container_id,
                    'count' => 20,
                    'maxcount' => '40',
                    'stocktake_item_id' => $item2->id,
                ]
            ],
        ];
        $url = route('admin.warehouse-entries.do-put-away');
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();

        // 查看下real_count 是否成功更新
        $entry->refresh();
        $this->assertEquals(40, $entry->item_real_count);
    }

    /**
     * 测试：货柜规格相关验证
     * @group NonTransportEntryStockTakeAndPuaAwayTest
     */
    public function testUpdateWhenContainerStandard()
    {
        $warehouseEntry = factory(InboundOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
            'entryId' => $this->faker->word(),
            'is_transport' => false,
            'is_truck' => $this->faker->boolean,
            'entry_type' => InboundOrder::TYPE_FULL,
            'load_type' => InboundOrder::LOAD_TYPE_FLOOR,
        ]);
        $bulkCommodity = factory(Commodity::class)->create([
            'weight' => 1,
            'length' => 2,
            'width' => 3,
            'height' => 4,
            'user_id' => $this->user->id,
        ]);
        $stockBody = [
            'commodities' => [[
                'id' => $bulkCommodity->id,
                'weight' => $bulkCommodity->weight,
                'length' => $bulkCommodity->length,
                'width' => $bulkCommodity->width,
                'height' => $bulkCommodity->height,
                'count' => 100,
                'unqualified_count' => 0,
            ]],
            'source_id' => $warehouseEntry->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_NON_TRANSPORT,
            'has_live_unloading_charge' => $this->faker->boolean,
            'loadType' => InboundOrder::LOAD_TYPE_FLOOR,
        ];

        $response = $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), $stockBody);
        $response->assertStatus(422);
        $this->assertEquals("货柜规格必填", $response->json('message'));

        // 填写了货柜规格
        $stockBody['container_standard'] = "40GP";
        $response = $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), $stockBody);
        $response->assertOk();
        $this->assertEquals($warehouseEntry->refresh()->container_standard, "40GP");

        // 假设头程已有上架，但清点时修改货柜规格，应当报错
        $warehouseEntry->state = InboundOrder::STATE_ON_SHELVES;
        $warehouseEntry->save();
        $stockBody['container_standard'] = "20GP";
        $response = $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), $stockBody);
        $response->assertStatus(422);
        $this->assertEquals("该入库单已上架且设置货柜规格为40GP，不可修改为20GP", $response->json('message'));
    }

    /**
     * 一个头程可以多次清点
     * @group NonTransportEntryStockTakeAndPuaAwayTest
     */
    public function testUploadFileCompleteStockTakeWhenCouldStockTakeMultiTimes()
    {
        $bulkCommodity = factory(Commodity::class)->create([
            'weight' => 1,
            'length' => 2,
            'width' => 3,
            'height' => 4,
            'user_id' => $this->user->id,
        ]);
        $warehouseEntry = factory(InboundOrder::class)->create([
            'user_id' => $bulkCommodity->user_id,
            'warehouse_id' => 1,
            'entryId' => $this->faker->word(),
            'is_transport' => false,
            'is_truck' => false,
        ]);
        factory(InboundOrderBox::class)->create([
            'entry_id' => $warehouseEntry->id,
            'state' => InboundOrderBox::STATE_WAIT,
        ]);
        $stockBody = [
            'commodities' => [[
                'id' => $bulkCommodity->id,
                'weight' => $bulkCommodity->weight,
                'length' => $bulkCommodity->length,
                'width' => $bulkCommodity->width,
                'height' => $bulkCommodity->height,
                'count' => 100,
                'unqualified_count' => 0,
            ]],
            'source_id' => $warehouseEntry->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_NON_TRANSPORT,
            'container_standard' => "40GP",
            'has_live_unloading_charge' => false,
        ];
        // 第一次清点
        $this->adminSignIn()
            ->post(route('admin.warehouse-storage.stock-take'), $stockBody)
            ->assertOk();
        // 第二次清点
        $this->adminSignIn()
            ->post(route('admin.warehouse-storage.stock-take'), $stockBody)
            ->assertOk();
    }

    /**
     * 首次上架的清点
     * @group NonTransportEntryStockTakeAndPuaAwayTest
     */
    public function testUploadFileCompleteStockTakeWhenStockTakeAndFirstEntry()
    {
        $bulkCommodity = factory(Commodity::class)->create([
            'weight' => 1,
            'length' => 2,
            'width' => 3,
            'height' => 4,
            'user_id' => $this->user->id,
            'need_measure' => false,
        ]);
        $warehouseEntry = factory(InboundOrder::class)->create([
            'user_id' => $bulkCommodity->user_id,
            'warehouse_id' => 1,
            'entryId' => $this->faker->word(),
            'is_transport' => false,
            'is_truck' => false,
        ]);
        factory(InboundOrderBox::class)->create([
            'entry_id' => $warehouseEntry->id,
            'state' => InboundOrderBox::STATE_WAIT,
        ]);
        $oldWeight = $bulkCommodity->weight;
        $oldLength = $bulkCommodity->length;
        $oldWidth = $bulkCommodity->width;
        $oldHeight = $bulkCommodity->height;
        $stockBody = [
            'commodities' => [[
                'id' => $bulkCommodity->id,
                'weight' => ceil($oldWeight * 1.4),
                'length' => ceil($oldLength * 1.5),
                'width' => ceil($oldWidth * 1.6),
                'height' => ceil($oldHeight * 1.7),
                'count' => 100,
                'unqualified_count' => 0,
            ]],
            'source_id' => $warehouseEntry->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_NON_TRANSPORT,
            'container_standard' => "40GP",
            'has_live_unloading_charge' => false,
        ];
        // 此时产品 尺寸重量超过30%且未确认，应当无法清点
        $this->adminSignIn()
            ->post(route('admin.warehouse-storage.stock-take'), $stockBody)
            ->assertStatus(422);

        // 尺寸重量超过30% 但是确认过，应当可以清点，并修正了产品尺寸重量
        $stockBody['commodities'][0]['confirmed_change'] = true;
        $this->adminSignIn()
            ->post(route('admin.warehouse-storage.stock-take'), $stockBody)
            ->assertOk();

        $bulkCommodity->refresh();
        $this->assertEquals(ceil($bulkCommodity->weight), ceil($oldWeight * 1.4));
        $this->assertEquals(ceil($bulkCommodity->length), ceil($oldLength * 1.5));
        $this->assertEquals(ceil($bulkCommodity->width), ceil($oldWidth * 1.6));
        $this->assertEquals(ceil($bulkCommodity->height), ceil($oldHeight * 1.7));
    }

    /**
     * 只有第一次清点，才能修改是否卡车属性
     * @group NonTransportEntryStockTakeAndPuaAwayTest
     */
    public function testUpdateWhenCanOnlyEditIsTruckWhenFirstStockTake()
    {
        $bulkCommodity = factory(Commodity::class)->create([
            'weight' => 1,
            'length' => 2,
            'width' => 3,
            'height' => 4,
            'user_id' => $this->user->id,
        ]);
        $warehouseEntry = factory(InboundOrder::class)->create([
            'user_id' => $bulkCommodity->user_id,
            'warehouse_id' => 1,
            'entryId' => $this->faker->word(),
            'is_transport' => false,
            'is_truck' => false,
        ]);
        $warehouseEntryBox = factory(InboundOrderBox::class, 2)->create([
            'entry_id' => $warehouseEntry->id,
            'state' => InboundOrderBox::STATE_WAIT,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $warehouseEntryBox->first()->id,
            'mounted_count' => 0,
            'real_count' => 0,
            'count' => 2,
        ]);

        // 清点第一次，把卡车属性设置为 true
        $stockBody = [
            'commodities' => [[
                'id' => $bulkCommodity->id,
                'weight' => $bulkCommodity->weight,
                'length' => $bulkCommodity->length,
                'width' => $bulkCommodity->width,
                'height' => $bulkCommodity->height,
                'count' => 100,
                'unqualified_count' => 0,
            ]],
            'source_id' => $warehouseEntry->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_NON_TRANSPORT,
            'container_standard' => "40GP",
            'has_live_unloading_charge' => false,
            "is_truck" => true,
            "arrivedTruckCount" => 1,
        ];
        $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), $stockBody)->assertOk();

        // 此时头程的卡车属性应该被修改了, 以及记录了实到卡板数
        $this->assertEquals($warehouseEntry->refresh()->is_truck, true);
        $this->assertEquals($warehouseEntry->arrived_truck_count, 1);

        // 清点第二个，再次修改卡车属性，应该报错
        $stockBody["is_truck"] = false;
        $response = $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), $stockBody);
        $response->assertStatus(422);
        $this->assertStringContainsString("只有第一次清点，才能修改卡车属性", $response->json('message'));
    }

    public function testPreprocessInboundBoxRequest()
    {
        $url = 'admin.warehouse-entries.preprocess-inbound-box';
        $this->adminSignIn();

        $response = $this->patch(route($url));
        $response->assertStatus(400);
        $response->assertJson([
            'message' => '入库单不能为空'
        ]);

        $response = $this->patch(route($url, ['entryId' => '1234567890']));
        $response->assertStatus(400);
        $response->assertJson([
            'message' => '入库单格式错误，缺少.来分割入库单和箱子'
        ]);

        $response = $this->patch(route($url, ['entryId' => '1234567890.1234567890']));
        $response->assertStatus(400);
        $response->assertJson([
            'message' => '入库单不存在'
        ]);

        $order = factory(InboundOrder::class)->create();
        $box = factory(InboundOrderBox::class)->create([
            'entry_id' => $order->id,
            'state' => InboundOrderBox::STATE_WAIT,
        ]);
        $box->state = InboundOrderBox::STATE_WAIT;
        $box->save();
        $boxItems = factory(InboundOrderBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => factory(Commodity::class)->create()->id,
            'count' => 10,
        ]);

        $response = $this->patch(route($url, ['entryId' => "{$order->entryId}.1234567890"]));
        $response->assertStatus(400);
        $response->assertJson([
            'message' => '入库单对应箱子：1234567890，不存在'
        ]);

        $response = $this->patch(route($url, ['entryId' => "{$order->entryId}.{$box->boxId}"]));
        $response->assertStatus(200);

        $box->refresh();
        $this->assertEquals(InboundOrderBox::STATE_RECEIVED, $box->state);

        $this->assertEquals($box->boxId, $response->json()['data']['boxId']);
        $this->assertEquals($order->id, $response->json()['data']['entry_id']);
        $this->assertEquals(InboundOrderBox::STATE_RECEIVED, $response->json()['data']['state']);
    }

    /**
     * 测试一下头程上架清点相关的数据准确性
     * @test
     * @group test-warehouse-entries-stock-take
     * @return void
     */
    public function testUploadFileCompleteStockTakeWhenWarehouseEntriesStockTake()
    {
        // 整理一个头程单
        $commodity1 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $commodity2 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $commodity3 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        // 整理测试数据
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'user_id' => 80000,
        ]);
        // 查找一个流通区储位
        $containerRack1 = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => 1000,
        ]);
        $containerRack2 = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => 1001,
        ]);
        $containerRack3 = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => 1002,
        ]);
        // 整理一下清点数据
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
            'source_id' => $entry->id,
            'source' => InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();

        // 三个商品，这里清理出来三个清点子类
        $item1 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity3,
            'count' => 3,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
        ]);
        $item2 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity2,
            'count' => 2,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
        ]);
        $item3 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity1,
            'count' => 1,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
        ]);

        // 清点数据有了， 执行一次上架操作，上架数量和清点数量不一致，查看是否可以上架成功
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    'commodity_id' => $commodity2->id,
                    'SKU' => $commodity2->SKU,
                    'storage_area' => $containerRack1->storage_area,
                    'container_id' => $containerRack1->container_id,
                    'count' => 10,
                    'maxcount' => '20',
                    'stocktake_item_id' => $item2->id,
                ]
            ],
        ];

        // 上架的商品种类， 和清单的商品种类不一致，查看是否会报错
        $url = route('admin.warehouse-entries.do-put-away');
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertEquals('发现清点中的商品没有进行上架', $content['message']);

        // 这次商品类别够了， 但是上架数量和清点不一致查看是否报错
        $requestData['shelves_data'] = [
            [
                'commodity_id' => $commodity1->id,
                'SKU' => $commodity1->SKU,
                'storage_area' => $containerRack1->storage_area,
                'container_id' => $containerRack1->container_id,
                'count' => 3,
                'maxcount' => '20',
                'stocktake_item_id' => $item3->id,
            ],
            [
                'commodity_id' => $commodity2->id,
                'SKU' => $commodity2->SKU,
                'storage_area' => $containerRack2->storage_area,
                'container_id' => $containerRack2->container_id,
                'count' => 2,
                'maxcount' => '20',
                'stocktake_item_id' => $item2->id,
            ],
            [
                'commodity_id' => $commodity3->id,
                'SKU' => $commodity3->SKU,
                'storage_area' => $containerRack3->storage_area,
                'container_id' => $containerRack3->container_id,
                'count' => 1,
                'maxcount' => '20',
                'stocktake_item_id' => $item1->id,
            ],
        ];
        // 这次商品类别够了， 但是上架数量和清点不一致查看是否报错
        $url = route('admin.warehouse-entries.do-put-away');
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $this->assertStringNotContainsString($content['message'], '清点剩余数量和预计上架数量不一致');
        //$this->assertEquals($content['message'], '商品：' . $commodity1->barCode . ' 清点和上架数量不一致');
        // 进行一次成功的上架，查看上架后的清点单数据是否正常
        $requestData['shelves_data'] = [
            [
                'commodity_id' => $commodity1->id,
                'SKU' => $commodity1->SKU,
                'storage_area' => $containerRack1->storage_area,
                'container_id' => $containerRack1->container_id,
                'count' => 1,
                'maxcount' => '20',
                'stocktake_item_id' => $item3->id,
            ],
            [
                'commodity_id' => $commodity2->id,
                'SKU' => $commodity2->SKU,
                'storage_area' => $containerRack2->storage_area,
                'container_id' => $containerRack2->container_id,
                'count' => 2,
                'maxcount' => '20',
                'stocktake_item_id' => $item2->id,
            ],
            [
                'commodity_id' => $commodity3->id,
                'SKU' => $commodity3->SKU,
                'storage_area' => $containerRack3->storage_area,
                'container_id' => $containerRack3->container_id,
                'count' => 3,
                'maxcount' => '20',
                'stocktake_item_id' => $item1->id,
            ],
        ];
        // 进行一次成功的上架，查看上架后的清点单数据是否正常
        $url = route('admin.warehouse-entries.do-put-away');
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();

        // 查看清点单的各项数据， 是否准确
        $item1->refresh();
        $item2->refresh();
        $item3->refresh();

        $this->assertEquals(3, $item1->count);
        $this->assertEquals(3, $item1->put_item_count);
        $this->assertEquals(2, $item2->count);
        $this->assertEquals(2, $item2->put_item_count);
        $this->assertEquals(1, $item3->count);
        $this->assertEquals(1, $item3->put_item_count);

        // 在这里查下 这三个商品上架之后的出入库日志 request_id 是否一致
        $log1 = WarehouseInventoryLog::query()->where('commodity_id', $commodity1->id)->latest()->first();
        $log2 = WarehouseInventoryLog::query()->where('commodity_id', $commodity2->id)->latest()->first();
        $log3 = WarehouseInventoryLog::query()->where('commodity_id', $commodity3->id)->latest()->first();
        $this->assertEquals($log1->request_id, $log2->request_id, $log3->request_id);
    }

    public function testReceivedBoxesWhenBase()
    {
        // 进行一个基础的测试
        $url = 'admin.warehouse-entries.received-boxes';
        $this->adminSignIn();

        // 构造数据
        $inbound1 = factory(InboundOrder::class)->create([
            'entry_type' => InboundOrder::TYPE_EXPRESS,
            'warehouse_id' => 1,
        ]);
        $box1 = factory(InboundOrderBox::class)->create([
            'entry_id' => $inbound1->id,
        ]);
        $box1->state = InboundOrderBox::STATE_RECEIVED;
        $box1->save();

        $inbound2 = factory(InboundOrder::class)->create([
            'entry_type' => InboundOrder::TYPE_EXPRESS,
            'warehouse_id' => 1,
        ]);
        $box2 = factory(InboundOrderBox::class)->create([
            'entry_id' => $inbound2->id,
        ]);
        $box2->state = InboundOrderBox::STATE_RECEIVED;
        $box2->save();

        $response = $this->get(route($url));
        $response->assertOk();
        $content = $response->json()['data']['data'];
        $this->assertCount(2, $content);

        // 单独搜索其中一个试试
        $response = $this->get(route($url, [
            'trackingNo' => $box1->tracking_no
        ]));
        $response->assertOk();
        $content = $response->json()['data']['data'];
        $this->assertCount(1, $content);
        // 看下tracking_no 能否对得上
        $this->assertEquals($box1->tracking_no, $content[0]['tracking_no']);
        $this->assertEquals($box1->id, $content[0]['id']);
        $this->assertEquals($box1->tracking_at, $content[0]['tracking_at']);
        $this->assertEquals($box1->entry->entryId, $content[0]['entry']['entryId']);

        // 换个参数
        $response = $this->get(route($url, [
            'entryId' => $inbound2->entryId,
        ]));
        $response->assertOk();
        $content = $response->json()['data']['data'];
        $this->assertCount(1, $content);
        // 看下tracking_no 能否对得上
        $this->assertEquals($box2->tracking_no, $content[0]['tracking_no']);
        $this->assertEquals($box2->id, $content[0]['id']);
        $this->assertEquals($box2->tracking_at, $content[0]['tracking_at']);
        $this->assertEquals($box2->entry->entryId, $content[0]['entry']['entryId']);

        // 测试时间
        $box1->tracking_at = now();
        $box1->save();
        $box2->tracking_at = now()->addDays(10);
        $box2->save();

        $response = $this->get(route($url, [
            'queryDateRange' => now()->startOfDay()->format('Y-m-d') . ' - ' . now()->endOfDay()->format('Y-m-d'),
        ]));
        $content = $response->json()['data']['data'];
        $this->assertEquals($box1->tracking_no, $content[0]['tracking_no']);
        $this->assertEquals($box1->id, $content[0]['id']);
        $this->assertEquals($box1->tracking_at, $content[0]['tracking_at']);
        $this->assertEquals($box1->entry->entryId, $content[0]['entry']['entryId']);
    }

    private function getEntryData($boxNum = 3, $oneBoxItemCount = 2, $isTruck = false, $isOfficialShipper = false, $entryType = InboundOrder::TYPE_EXPRESS, $hasLiveUnloadingCharge = false, $containerStandard = '', $arrivedTruckCount = 0)
    {
        // 整理测试数据
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'is_transport' => true,
            'is_truck' => $isTruck,
            'entry_type' => $entryType,
            'is_official_shipper' => $isOfficialShipper,
            'has_live_unloading_charge' => $hasLiveUnloadingCharge,
            'container_standard' => $containerStandard,
            'arrived_truck_count' => $arrivedTruckCount
        ]);
        $entry->state = $entryType == InboundOrder::TYPE_EXPRESS ? InboundOrder::STATE_SHIPPING : InboundOrder::STATE_RESERVED;
        $entry->save();
        $warehouseEntryBoxs = factory(InboundOrderBox::class, $boxNum)->create([
            'entry_id' => $entry->id,
            'state' => InboundOrderBox::STATE_WAIT,
        ]);
        foreach ($warehouseEntryBoxs as $box) {
            factory(InboundOrderBoxItem::class)->create([
                'box_id' => $box->id,
                'commodity_id' => $this->commodity1->id,
                'mounted_count' => 0,
                'real_count' => 0,
                'put_on_at' => null,
                'count' => $oneBoxItemCount,
            ]);
        }
        return [$entry, $warehouseEntryBoxs];
    }

    private function getStockTakeBoxData($entry, $warehouseEntryBoxs)
    {
        $userId = 80000;
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
            'source' => InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT,
            'source_id' => $entry->id,
            'is_transport' => true,
            'load_type' => $entry->load_type,
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();

        //清点箱子
        $returnBoxItem = [];
        foreach ($warehouseEntryBoxs as $box) {
            $stockTakeBoxItem = factory(InboundOrderStocktakeBox::class)->create([
                'stocktake_id' => $stockTake->id,
                'user_id' => $userId,
                'box_id' => $box->id,
            ]);
            $returnBoxItem[] = $stockTakeBoxItem;
        }
        return [$stockTake, $returnBoxItem];
    }

    /**
     * 走清点上架， 查看基本验证的情况
     * @group TransportEntryPuaAwayTest-testFirstPutAwayValidate
     */
    public function testDoPutAwayWhenFirstPutAwayValidate2Error()
    {
        $url = route('admin.warehouse-entries.do-put-away');
        list($entry, $warehouseEntryBoxs) = $this->getEntryData(3, 2);
        list($stockTake, $stockTakeBoxItems) = $this->getStockTakeBoxData($entry, [$warehouseEntryBoxs[0], $warehouseEntryBoxs[1]]);
        $stockTakeBoxItem1 = $stockTakeBoxItems[0];
        $stockTakeBoxItem2 = $stockTakeBoxItems[1];

        // 转运上架箱子数据必须填写
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    "box_id" => "",
                    "storage_area" => "",
                    "container_id" => "",
                    "is_full" => false,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertEquals($content['message'], "转运上架箱子数据必须填写");

        //储位不存在
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    "box_id" => $stockTakeBoxItem1->box_id . ',' . $stockTakeBoxItem2->box_id,
                    "storage_area" => Warehouse::AREA_STACK,
                    "container_id" => 10000020,
                    "is_full" => false,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertStringContainsString(' 储位不存在', $content['message']);

        //储位不能上架
        $storageStack = factory(WarehouseStorage::class)->create([
            'commodity_id' => null,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK,
            'allow_type' => 'outbound',
        ]);
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    "box_id" => $stockTakeBoxItem1->box_id . ',' . $stockTakeBoxItem2->box_id,
                    "storage_area" => Warehouse::AREA_STACK,
                    "container_id" => $storageStack->container_id,
                    "is_full" => false,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertStringContainsString('系统中未查找到需要上架的储位', $content['message']);

        //储位已经放满，不可以在继续放入
        $storage = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->orderBy('id')
            ->first();
        $storage->commodity_id = $this->commodity1->id;
        $storage->is_full = true;
        $storage->save();

        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    "box_id" => $stockTakeBoxItem1->box_id . ',' . $stockTakeBoxItem2->box_id,
                    "storage_area" => $storage->storage_area,
                    "container_id" => $storage->container_id,
                    "is_full" => false,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertStringContainsString("储位已经放满，不可以在继续放入", $content['message']);

        //不存在箱子ID
        $storage->is_full = false;
        $storage->save();
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    "box_id" => "10001",
                    "storage_area" => $storage->storage_area,
                    "container_id" => $storage->container_id,
                    "is_full" => false,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertStringContainsString("上架的箱子数量和清点的不一致", $content['message']);

        //清点过了，但是没上架
        list($entry2, $warehouseEntryBoxs) = $this->getEntryData(3, 3);
        list($stockTake2, $stockTakeBoxItems) = $this->getStockTakeBoxData($entry, [$warehouseEntryBoxs[0]]);
        $stockTakeBox2Item1 = $stockTakeBoxItems[0];

        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake2->id,
            'shelves_data' => [
                [
                    "box_id" => $stockTakeBoxItem1->box_id,
                    "storage_area" => $storage->storage_area,
                    "container_id" => $storage->container_id,
                    "is_full" => false,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertStringContainsString("清点过了，但是没上架", $content['message']);

        //头程和清点不匹配
        $requestData = [
            'id' => $entry2->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    "box_id" => $stockTakeBox2Item1->box_id,
                    "storage_area" => $storage->storage_area,
                    "container_id" => $storage->container_id,
                    "is_full" => false,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertStringContainsString("上架的箱子数量和清点的不一致", $content['message']);

        //上架要上清点的所有箱子
        list($stockTake, $stockTakeBoxItems) = $this->getStockTakeBoxData($entry, [$warehouseEntryBoxs[0], $warehouseEntryBoxs[1]]);
        $stockTakeBox2Item1 = $stockTakeBoxItems[0];
        $stockTakeBox2Item2 = $stockTakeBoxItems[1];
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    "box_id" => $stockTakeBox2Item1->id,
                    "storage_area" => $storage->storage_area,
                    "container_id" => $storage->container_id,
                    "is_full" => false,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertStringContainsString("上架的箱子数量和清点的不一致", $content['message']);

        //转运不能上到流通区
        list($stockTake, $stockTakeBoxItems) = $this->getStockTakeBoxData($entry, [$warehouseEntryBoxs[0], $warehouseEntryBoxs[1]]);
        $stockTakeBox2Item1 = $stockTakeBoxItems[0];
        $stockTakeBox2Item2 = $stockTakeBoxItems[1];
        $storage = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_RACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->orderBy('id')
            ->first();
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    "box_id" => $stockTakeBox2Item1->box_id . ',' . $stockTakeBox2Item2->box_id,
                    "storage_area" => $storage->storage_area,
                    "container_id" => $storage->container_id,
                    "is_full" => false,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertStringContainsString("转运不可以上到流通区", $content['message']);
        //$this->assertStringContainsString("大宗上架不可以上架到流通区", $content['message']);

        list($stockTake, $stockTakeBoxItems) = $this->getStockTakeBoxData($entry, [$warehouseEntryBoxs[0]]);
        $stockTakeBox2Item1 = $stockTakeBoxItems[0];
        //不能上到历史储位
        $storage = factory(WarehouseStorage::class)->create([
            'storage_area' => Warehouse::AREA_STACK,
            'commodity_id' => null,
            'warehouse_id' => 1,
            'allow_type' => 'outbound',
            'is_full' => false,
        ]);
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    "box_id" => $stockTakeBox2Item1->box_id,
                    "storage_area" => $storage->storage_area,
                    "container_id" => $storage->container_id,
                    "is_full" => false,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertStringContainsString('系统中未查找到需要上架的储位', $content['message']);
    }

    /**
     * //转运当前只能上架到全新储位或is_transport=true的储位
     * @group TransportEntryPuaAwayTest-testPutFirstIsTransportFalseStorage
     */
    public function testDoPutAwayWhenPutFirstIsTransportFalseStorage()
    {
        $url = route('admin.warehouse-entries.do-put-away');
        list($entry, $warehouseEntryBoxs) = $this->getEntryData(4, 2);
        $entryBoxs = [$warehouseEntryBoxs[0]];
        list($stockTake, $stockTakeBoxItems) = $this->getStockTakeBoxData($entry, $entryBoxs);
        $stockTakeBoxItem1 = $stockTakeBoxItems[0];

        $storages = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->where('is_full', false)
            ->orderBy('id')
            ->limit(2)
            ->first();
        $storage1 = $storages;
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    "box_id" => $stockTakeBoxItem1->box_id,
                    "storage_area" => $storage1->storage_area,
                    "container_id" => $storage1->container_id,
                    "is_full" => false,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();

        //把储位改为非转运
        $storage1->refresh();
        $storage1->is_transport = false;
        $storage1->save();
        //储位非转运再上架是无法上架的
        list($stockTake, $stockTakeBoxItems) = $this->getStockTakeBoxData($entry, [$warehouseEntryBoxs[1]]);
        $stockTakeBoxItem1 = $stockTakeBoxItems[0];
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    "box_id" => $stockTakeBoxItem1->box_id,
                    "storage_area" => $storage1->storage_area,
                    "container_id" => $storage1->container_id,
                    "is_full" => false,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertStatus(422);

        //把储位改为转运储位可以上架成功
        $storage1->is_transport = true;
        $storage1->save();
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertStatus(200);
    }

    /**
     * 首次上架成功
     * @test
     * @group TransportEntryPuaAwayTest-testFirstPutAwayStack
     */
    public function testDoPutAwayWhenFirstPutAwayStack1()
    {
        $url = route('admin.warehouse-entries.do-put-away');
        list($entry, $warehouseEntryBoxs) = $this->getEntryData(4, 2);
        $entryBoxs = [$warehouseEntryBoxs[0], $warehouseEntryBoxs[1]];
        list($stockTake, $stockTakeBoxItems) = $this->getStockTakeBoxData($entry, $entryBoxs);
        $stockTakeBoxItem1 = $stockTakeBoxItems[0];
        $stockTakeBoxItem2 = $stockTakeBoxItems[1];

        $storage = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->orderBy('id')
            ->first();
        $storage->is_full = false;
        $storage->save();
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    "box_id" => $stockTakeBoxItem1->box_id . ',' . $stockTakeBoxItem2->box_id,
                    "storage_area" => $storage->storage_area,
                    "container_id" => $storage->container_id,
                    "is_full" => false,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();
        $storage->refresh();
        $this->assertEquals($storage->is_full, false);
        //头程完成状态
        $entry->refresh();
        $this->assertEquals($entry->state, InboundOrder::STATE_ON_SHELVES);
        //验证item_real_count
        $this->assertEquals($entry->item_real_count, 4);
        //验证box状态和item数据
        foreach ($entryBoxs as $box) {
            $box->refresh();
            $this->assertNotNull($box->items);
            $this->assertEquals($box->state, InboundOrderBox::STATE_CHECKED);
            foreach ($box->items as $item) {
                $item->refresh();
                $this->assertNotNull($item->put_on_at);
                $this->assertEquals($item->real_count, 2);
            }
        }

        //再次上架，不能对已上架的箱子重复上架
        $storage = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->orderBy('id')
            ->first();
        $storage->is_full = false;
        $storage->save();
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    "box_id" => $stockTakeBoxItem1->box_id . ',' . $stockTakeBoxItem2->box_id,
                    "storage_area" => $storage->storage_area,
                    "container_id" => $storage->container_id,
                    "is_full" => false,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);

        //再上架一个箱子
        list($stockTake, $stockTakeBoxItems) = $this->getStockTakeBoxData($entry, [$warehouseEntryBoxs[2]]);
        $stockTakeBoxItem1 = $stockTakeBoxItems[0];
        $storage = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->orderBy('id')
            ->first();
        $storage->is_full = false;
        $storage->save();
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    "box_id" => $stockTakeBoxItem1->box_id,
                    "storage_area" => $storage->storage_area,
                    "container_id" => $storage->container_id,
                    "is_full" => true,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();
        $storage->refresh();
        $this->assertEquals($storage->is_full, true);

        //再上架一个箱子，验证是否可对已满储位重复上架
        list($stockTake, $stockTakeBoxItems) = $this->getStockTakeBoxData($entry, [$warehouseEntryBoxs[3]]);
        $stockTakeBoxItem1 = $stockTakeBoxItems[0];
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    "box_id" => $stockTakeBoxItem1->box_id,
                    "storage_area" => $storage->storage_area,
                    "container_id" => $storage->container_id,
                    "is_full" => true,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertStringContainsString('储位已经放满，不可以在继续放入', $content['message']);
    }

    /**
     * //转运上架成功后验证库存和出入库日志
     * @group TransportEntryPuaAwayTest-testPutAwaySuccessInventory
     */
    public function testDoPutAwayWhenPutAwaySuccessInventory()
    {
        $url = route('admin.warehouse-entries.do-put-away');
        list($entry, $warehouseEntryBoxs) = $this->getEntryData(4, 2);
        $entryBoxs = [$warehouseEntryBoxs[0], $warehouseEntryBoxs[1]];
        list($stockTake, $stockTakeBoxItems) = $this->getStockTakeBoxData($entry, $entryBoxs);
        $stockTakeBoxItem1 = $stockTakeBoxItems[0];
        $stockTakeBoxItem2 = $stockTakeBoxItems[1];
        $storage = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->orderBy('id')
            ->first();
        $storage->is_full = false;
        $storage->save();
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    "box_id" => $stockTakeBoxItem1->box_id . ',' . $stockTakeBoxItem2->box_id,
                    "storage_area" => $storage->storage_area,
                    "container_id" => $storage->container_id,
                    "is_full" => false,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();
        $storage->refresh();
        $this->assertEquals($storage->commodity_id, 0);
        $this->assertEquals($storage->total_mounted_count, 4);
        //出入库日志
        $log = WarehouseInventoryLog::query()->where([
            'warehouse_id' => 1,
            'commodity_id' => $this->commodity1->id,
            'container' => $storage->container_id,
        ])->orderBy('created_at', 'desc')->first();
        $this->assertEquals($log->change_method, InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY);
        $this->assertEquals($log->add_quantity, 2);
        $this->assertEquals($log->container, $storage->container_id);
        $this->assertEquals($log->storage_area, $storage->storage_area);
    }

    /**
     * 转运上架多个箱子和多个储位成功后验证箱子表数据和bulk_storage_box_maps表数据
     * @group TransportEntryPuaAwayTest-testPutAwaySuccessOtherTableData
     */
    public function testDoPutAwayWhenPutAwaySuccessOtherTableData()
    {
        $url = route('admin.warehouse-entries.do-put-away');
        list($entry, $warehouseEntryBoxs) = $this->getEntryData(4, 2);
        $entryBoxs = $warehouseEntryBoxs;
        list($stockTake, $stockTakeBoxItems) = $this->getStockTakeBoxData($entry, $entryBoxs);
        $stockTakeBoxItem1 = $stockTakeBoxItems[0];
        $stockTakeBoxItem2 = $stockTakeBoxItems[1];
        $stockTakeBoxItem3 = $stockTakeBoxItems[2];
        $stockTakeBoxItem4 = $stockTakeBoxItems[3];
        $storages = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->where('is_full', false)
            ->orderBy('id')
            ->limit(2)
            ->get();
        $storage1 = $storages[0];
        $storage2 = $storages[1];
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    "box_id" => $stockTakeBoxItem3->box_id . ',' . $stockTakeBoxItem4->box_id,
                    "storage_area" => $storage2->storage_area,
                    "container_id" => $storage2->container_id,
                    "is_full" => true,
                ],
                [
                    "box_id" => $stockTakeBoxItem1->box_id . ',' . $stockTakeBoxItem2->box_id,
                    "storage_area" => $storage1->storage_area,
                    "container_id" => $storage1->container_id,
                    "is_full" => false,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();
        $storage1->refresh();
        $this->assertEquals($storage1->commodity_id, 0);
        $this->assertEquals($storage1->total_mounted_count, 4);
        $this->assertEquals($storage1->is_full, false);
        $storage2->refresh();
        $this->assertEquals($storage2->commodity_id, 0);
        $this->assertEquals($storage2->total_mounted_count, 4);
        $this->assertEquals($storage2->is_full, true);

        $entry->refresh();
        $this->assertEquals($entry->state, InboundOrder::STATE_ON_SHELVES);
        //验证item_real_count
        $this->assertEquals($entry->item_real_count, 8);
        //验证box状态和item数据
        foreach ($entryBoxs as $box) {
            $box->refresh();
            $this->assertNotNull($box->items);
            $this->assertEquals($box->state, InboundOrderBox::STATE_CHECKED);
            foreach ($box->items as $item) {
                $item->refresh();
                $this->assertNotNull($item->put_on_at);
                $this->assertEquals($item->real_count, 2);
            }
        }

        //验证上架箱子数和头程箱子数一致
        $storageBoxs = WarehouseStorageBox::query()->whereIn('container_id', [
            $storage1->id, $storage2->id
        ])->get();
        $this->assertEquals($storageBoxs->count(), 4);

        //箱子物品表
        $boxItems = WarehouseStorageBoxCommodity::query()->where('warehouse_id', 1)
            ->whereIn('container_id', [$storage1->container_id, $storage1->container_id])
            ->where('commodity_id', $this->commodity1->id)
            ->whereNull('released_at')->get();
        $this->assertEquals($boxItems->count(), 2);

        //验证储位上架历史
        $historyCount = WarehouseStorageHistory::query()->whereIn('container_id', [
            $storage1->id, $storage2->id
        ])->count();
        $this->assertEquals($historyCount, 2);

        //验证储位上架批次
        $batchCount = PutawayWarehouseStorageBatch::query()->whereIn('id', $boxItems->pluck('storage_batch_id'))->count();
        $batchCommodityCount = PutawayWarehouseCommodityBatch::query()->whereIn('parent_batch_id', $boxItems->pluck('storage_batch_id'))->count();
        $this->assertEquals($batchCount, 1);
        $this->assertEquals($batchCommodityCount, 1);

        //bulk_storage_box_maps
        $entryBoxIds = $warehouseEntryBoxs->pluck('id');
        $storageBoxIds = $storageBoxs->pluck('id');
        $boxMaps = InboundOrderWarehouseStorageBoxMap::query()->whereIn('bulk_warehouse_entry_box_id', $entryBoxIds)->get();
        $this->assertEquals($boxMaps->count(), 4);
        foreach ($boxMaps as $maps) {
            $this->assertTrue(in_array($maps->bulk_storage_box_id, $storageBoxIds->toArray()), true);
        }
        $boxMaps = InboundOrderWarehouseStorageBoxMap::query()->whereIn('bulk_storage_box_id', $storageBoxIds)->get();
        $this->assertEquals($boxMaps->count(), 4);
        foreach ($boxMaps as $maps) {
            $this->assertTrue(in_array($maps->bulk_warehouse_entry_box_id, $entryBoxIds->toArray()), true);
        }
    }

    /**
     * 转运上架成功后验证各表的type是否正确
     * @group TransportEntryPuaAwayTest-testPutAwaySuccessTableType
     */
    public function testDoPutAwayWhenPutAwaySuccessTableType()
    {
        $url = route('admin.warehouse-entries.do-put-away');
        list($entry, $warehouseEntryBoxs) = $this->getEntryData(3, 2, true);
        list($stockTake, $stockTakeBoxItems) = $this->getStockTakeBoxData($entry, [$warehouseEntryBoxs[0]]);
        $stockTakeBoxItem1 = $stockTakeBoxItems[0];
        $storages = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->where('is_full', false)
            ->orderBy('id')
            ->limit(2)
            ->get();
        $storage1 = $storages[0];
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    "box_id" => $stockTakeBoxItem1->box_id,
                    "storage_area" => $storage1->storage_area,
                    "container_id" => $storage1->container_id,
                    "is_full" => false,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();
        $historys = WarehouseStorageHistory::query()->whereIn('container_id', [
            $storage1->id
        ])->get();
        foreach ($historys as $his) {
            $this->assertEquals($his->type, WarehouseStorage::TYPE_TRANSPORT_TRUCK);
            $this->assertEquals($his->source, InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY);
        }

        //清点箱子2再上架一次
        list($stockTake, $stockTakeBoxItems) = $this->getStockTakeBoxData($entry, [$warehouseEntryBoxs[1]]);
        $stockTakeBoxItem2 = $stockTakeBoxItems[0];
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    "box_id" => $stockTakeBoxItem2->box_id,
                    "storage_area" => $storage1->storage_area,
                    "container_id" => $storage1->container_id,
                    "is_full" => false,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();

        //换个头程上架
        list($entry, $warehouseEntryBoxs) = $this->getEntryData(3, 2);
        list($stockTake, $stockTakeBoxItems) = $this->getStockTakeBoxData($entry, [$warehouseEntryBoxs[0]]);
        $stockTakeBoxItem1 = $stockTakeBoxItems[0];
        $storage2 = $storages[1];
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    "box_id" => $stockTakeBoxItem1->box_id,
                    "storage_area" => $storage2->storage_area,
                    "container_id" => $storage2->container_id,
                    "is_full" => false,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();
        $historys = WarehouseStorageHistory::query()->whereIn('container_id', [
            $storage2->id
        ])->get();
        foreach ($historys as $his) {
            $this->assertEquals($his->type, WarehouseStorage::TYPE_TRANSPORT_BOX);
            $this->assertEquals($his->source, InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY);
        }
    }

    /**
     * 转运上架影响的计费项验证
     * @group TransportEntryPuaAwayTest-testPutAwaySuccessCharge
     */
    public function testDoPutAwayWhenPutAwaySuccessCharge()
    {
        $url = route('admin.warehouse-entries.do-put-away');
        // 整理测试数据
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'is_transport' => true,
            'is_truck' => true,
            'entry_type' => InboundOrder::TYPE_PARTLY,
            'is_official_shipper' => false,
            'has_live_unloading_charge' => true,
            'container_standard' => '',
            'arrived_truck_count' => 2,
        ]);
        $entry->currency = 'CAD';
        $entry->state = InboundOrder::STATE_RESERVED;
        $entry->save();
        $warehouseEntryBoxs = factory(InboundOrderBox::class, 3)->create([
            'entry_id' => $entry->id,
            'state' => InboundOrderBox::STATE_WAIT,
        ]);
        foreach ($warehouseEntryBoxs as $box) {
            factory(InboundOrderBoxItem::class)->create([
                'box_id' => $box->id,
                'commodity_id' => $this->commodity1->id,
                'mounted_count' => 0,
                'real_count' => 0,
                'put_on_at' => null,
                'count' => 2,
            ]);
        }
        list($stockTake, $stockTakeBoxItems) = $this->getStockTakeBoxData($entry, [$warehouseEntryBoxs[0]]);
        $stockTakeBoxItem1 = $stockTakeBoxItems[0];
        $storages = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->where('is_full', false)
            ->orderBy('id')
            ->limit(2)
            ->get();
        $storage1 = $storages[0];
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    "box_id" => $stockTakeBoxItem1->box_id,
                    "storage_area" => $storage1->storage_area,
                    "container_id" => $storage1->container_id,
                    "is_full" => false,
                ],
            ],
        ];

        $entry->refresh();
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();

        // 整理测试数据
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'is_transport' => true,
            'is_truck' => false,
            'entry_type' => InboundOrder::TYPE_FULL,
            'is_official_shipper' => false,
            'has_live_unloading_charge' => true,
            'container_standard' => '20GP',
            'arrived_truck_count' => 0,
            'load_type' => InboundOrder::LOAD_TYPE_FLOOR,
        ]);
        $entry->state = InboundOrder::STATE_RESERVED;
        $entry->save();
        $warehouseEntryBoxs = factory(InboundOrderBox::class, 3)->create([
            'entry_id' => $entry->id,
            'state' => InboundOrderBox::STATE_WAIT,
        ]);
        foreach ($warehouseEntryBoxs as $box) {
            factory(InboundOrderBoxItem::class)->create([
                'box_id' => $box->id,
                'commodity_id' => $this->commodity1->id,
                'mounted_count' => 0,
                'real_count' => 0,
                'put_on_at' => null,
                'count' => 2,
            ]);
        }
        list($stockTake, $stockTakeBoxItems) = $this->getStockTakeBoxData($entry, [$warehouseEntryBoxs[0]]);
        $stockTakeBoxItem1 = $stockTakeBoxItems[0];
        $storage1 = $storages[1];
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    "box_id" => $stockTakeBoxItem1->box_id,
                    "storage_area" => $storage1->storage_area,
                    "container_id" => $storage1->container_id,
                    "is_full" => false,
                ],
            ],
        ];

        $entry->refresh();
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();
    }

    /**
     * 测试：货柜规格相关验证
     */
    public function testUpdateWhenContainerStandard2()
    {
        $entry = factory(InboundOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
            'entryId' => $this->faker->word(),
            'is_transport' => true,
            'is_truck' => $this->faker->boolean,
            'entry_type' => InboundOrder::TYPE_FULL
        ]);
        $box = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
            'state' => InboundOrderBox::STATE_WAIT,
        ]);
        $box->state = InboundOrderBox::STATE_WAIT;
        $box->save();

        $stockBody = [
            'boxes' => [[
                'id' => $box->id,
                'weight' => 10,
                'length' => 10,
                'width' => 10,
                'height' => 10,
            ]],
            'source_id' => $entry->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT,
            'has_live_unloading_charge' => false,
        ];
        $response = $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), $stockBody);
        $response->assertStatus(422);
        $this->assertEquals("货柜规格必填", $response->json('message'));

        // 填写了货柜规格
        $stockBody['container_standard'] = "40GP";
        $response = $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), $stockBody);
        $response->assertOk();
        $this->assertEquals($entry->refresh()->container_standard, "40GP");

        // 假设头程已有上架，但清点时修改货柜规格，应当报错
        $entry->state = InboundOrder::STATE_ON_SHELVES;
        $entry->save();
        $stockBody['container_standard'] = "20GP";
        $response = $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), $stockBody);
        $response->assertStatus(422);
        $this->assertEquals("该入库单已上架且设置货柜规格为40GP，不可修改为20GP", $response->json('message'));
    }

    /**
     * 清点时：需要录入箱子的尺寸和重量
     */
    public function testUploadFileCompleteStockTakeWhenNeedBoxWightAndLengthWhileStockTake()
    {
        $bulkCommodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $warehouseEntry = factory(InboundOrder::class)->create([
            'user_id' => $bulkCommodity->user_id,
            'warehouse_id' => 1,
            'entryId' => $this->faker->word(),
            'is_transport' => true,
        ]);
        $warehouseEntryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $warehouseEntry->id,
            'state' => InboundOrderBox::STATE_WAIT,
        ]);
        $stockBody = [
            'boxes' => [[
                'id' => $warehouseEntryBox->id,
            ]],
            'source_id' => $warehouseEntry->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT,
            'container_standard' => "40GP",
            'has_live_unloading_charge' => false,
        ];
        $response = $this->adminSignIn()
            ->post(route('admin.warehouse-storage.stock-take'), $stockBody);
        $response->assertStatus(400);
        $message = $response->json('message');
        $this->assertStringContainsString("weight 字段必须填写", $message);
    }

    /**
     * 箱子不能重复清点
     */
    public function testUploadFileCompleteStockTakeWhenBoxCouldNotReStockTake()
    {
        $bulkCommodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $warehouseEntry = factory(InboundOrder::class)->create([
            'user_id' => $bulkCommodity->user_id,
            'warehouse_id' => 1,
            'entryId' => $this->faker->word(),
            'is_transport' => true,
        ]);
        $warehouseEntryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $warehouseEntry->id,
            'state' => InboundOrderBox::STATE_WAIT,
        ]);
        $warehouseEntryBox->state = InboundOrderBox::STATE_WAIT;
        $warehouseEntryBox->save();

        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $warehouseEntryBox->id,
            'mounted_count' => 0,
            'real_count' => 0,
            'count' => 2,
        ]);
        $stockBody = [
            'boxes' => [[
                'id' => $warehouseEntryBox->id,
                'weight' => 10,
                'length' => 10,
                'width' => 10,
                'height' => 10,
            ]],
            'source_id' => $warehouseEntry->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT,
            'container_standard' => "40GP",
            'has_live_unloading_charge' => false,
        ];
        $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), $stockBody)->assertOk();

        // 再次清点，应该会报错，已经被清点过了
        $this->adminSignIn()
            ->post(route('admin.warehouse-storage.stock-take'), $stockBody)
            ->assertJsonFragment(["message" => "箱子{$warehouseEntryBox->boxId} 已经被清点过了，不能重复清点"]);
    }

    /**
     * 可以清点多次，只要不是重复的箱子
     */
    public function testUploadFileCompleteStockTakeWhenEntryCouldStockMultiTimes()
    {
        $bulkCommodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $warehouseEntry = factory(InboundOrder::class)->create([
            'user_id' => $bulkCommodity->user_id,
            'warehouse_id' => 1,
            'entryId' => $this->faker->word(),
            'is_transport' => true,
            'is_truck' => $this->faker->boolean()
        ]);
        $warehouseEntryBox = factory(InboundOrderBox::class, 2)->create([
            'entry_id' => $warehouseEntry->id,
            'state' => InboundOrderBox::STATE_WAIT,
        ]);
        $warehouseEntryBox->each(function (InboundOrderBox $box) use ($bulkCommodity) {
            $box->state = InboundOrderBox::STATE_WAIT;
            $box->save();
        });

        $warehouseEntryBox->each(function (InboundOrderBox $warehouseEntryBox) use ($bulkCommodity) {
            return $warehouseEntryBox->items()->save(factory(InboundOrderBoxItem::class)->make([
                'commodity_id' => $bulkCommodity->id,
                'box_id' => $warehouseEntryBox->id,
                'mounted_count' => 0,
                'real_count' => 0,
                'count' => 2,
            ]));
        });
        $stockBody = [
            'boxes' => [[
                'id' => $warehouseEntryBox->first()->id,
                'weight' => 10,
                'length' => 10,
                'width' => 10,
                'height' => 10,
            ]],
            'source_id' => $warehouseEntry->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT,
            'container_standard' => "40GP",
            'has_live_unloading_charge' => false,
        ];
        $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), $stockBody)->assertOk();

        // 再清点第二个箱子，应当能正常清点
        $stockBody["boxes"][0]['id'] = $warehouseEntryBox->last()->id;
        $this->adminSignIn()
            ->post(route('admin.warehouse-storage.stock-take'), $stockBody)
            ->assertOk();
    }

    /**
     * 只有第一次清点，才能修改是否卡车属性
     */
    public function testUpdateWhenCanOnlyEditIsTruckWhenFirstStockTake2()
    {
        $bulkCommodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $warehouseEntry = factory(InboundOrder::class)->create([
            'user_id' => $bulkCommodity->user_id,
            'warehouse_id' => 1,
            'entryId' => $this->faker->word(),
            'is_transport' => true,
            'is_truck' => false,
        ]);
        $warehouseEntryBox = factory(InboundOrderBox::class, 2)->create([
            'entry_id' => $warehouseEntry->id,
            'state' => InboundOrderBox::STATE_WAIT,
        ]);
        $warehouseEntryBox->each(function (InboundOrderBox $box) use ($bulkCommodity) {
            $box->state = InboundOrderBox::STATE_WAIT;
            $box->save();
        });

        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $warehouseEntryBox->first()->id,
            'mounted_count' => 0,
            'real_count' => 0,
            'count' => 2,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $warehouseEntryBox->last()->id,
            'mounted_count' => 0,
            'real_count' => 0,
            'count' => 2,
        ]);

        // 清点第一个箱子，把卡车属性设置为true
        $stockBody = [
            'boxes' => [[
                'id' => $warehouseEntryBox->first()->id,
                'weight' => 10,
                'length' => 10,
                'width' => 10,
                'height' => 10,
            ]],
            'source_id' => $warehouseEntry->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT,
            'container_standard' => "40GP",
            'has_live_unloading_charge' => false,
            "is_truck" => true,
            "arrivedTruckCount" => 1
        ];
        $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), $stockBody)->assertOk();

        // 此时头程的卡车属性应该被修改了, 以及记录了实到卡板数
        $this->assertEquals($warehouseEntry->refresh()->is_truck, true);
        $this->assertEquals($warehouseEntry->arrived_truck_count, 1);

        // 清点第二个，再次修改卡车属性，应该报错
        $stockBody["is_truck"] = false;
        $stockBody["boxes"][0]['id'] = $warehouseEntryBox->last()->id;
        $response = $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), $stockBody);
        $response->assertStatus(422);
        $this->assertStringContainsString("只有第一次清点，才能修改卡车属性", $response->json('message'));
    }


    /**
     * 只有第一次上架时，才根据实到卡板数收卸柜费
     * 只有： 第三方、加币、卡车、散卡，这几个条件满足才会收这个费用
     * @group testUnloadingChargeWhenFirstPutAway
     */
    public function testDoPutAwayWhenUnloadingChargeWhenFirstPutAway()
    {
        $bulkCommodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $CADWarehouse = factory(Warehouse::class)->create([
            'currency' => "CAD"
        ]);
        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => $CADWarehouse->id,
        ]);
        $warehouseEntry = factory(InboundOrder::class)->create([
            'user_id' => $bulkCommodity->user_id,
            'warehouse_id' => $CADWarehouse->id,
            'entryId' => $this->faker->word(),
            'is_transport' => true,
            'is_truck' => true,
            'entry_type' => InboundOrder::TYPE_PARTLY,
            'is_official_shipper' => false,
        ]);
        $warehouseEntryBox = factory(InboundOrderBox::class, 2)->create([
            'entry_id' => $warehouseEntry->id,
            'state' => InboundOrderBox::STATE_WAIT,
        ]);
        $warehouseEntryBox->each(function (InboundOrderBox $box) use ($bulkCommodity) {
            $box->state = InboundOrderBox::STATE_WAIT;
            $box->save();
        });

        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $warehouseEntryBox->first()->id,
            'mounted_count' => 0,
            'real_count' => 0,
            'count' => 2,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $warehouseEntryBox->last()->id,
            'mounted_count' => 0,
            'real_count' => 0,
            'count' => 2,
        ]);
        $warehouseEntry->runEvent('confirm_shipping');
        $stockBody = [
            'boxes' => [[
                'id' => $warehouseEntryBox->first()->id,
                'weight' => 10,
                'length' => 10,
                'width' => 10,
                'height' => 10,
            ]],
            'source_id' => $warehouseEntry->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT,
            'container_standard' => "40GP",
            'has_live_unloading_charge' => false,
            "is_truck" => true,
            "arrivedTruckCount" => 1
        ];
        $response = $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), $stockBody);
        $response->assertOk();
        $stockId = $response->json('data.id');

        // 对第一次清点进行上架
        $bulkWarehouseStorage = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->where('is_full', false)
            ->orderBy('id')->first();
        $bulkWarehouseStorage->warehouse_id = $CADWarehouse->id;
        $bulkWarehouseStorage->save();

        $warehouseEntry->refresh();
        $this->adminSignIn()->post(route('admin.warehouse-entries.do-put-away'), [
            'id' => $warehouseEntry->id,
            'stocktake_id' => $stockId,
            'shelves_data' => [
                [
                    "box_id" => $warehouseEntryBox->first()->id,
                    "storage_area" => $bulkWarehouseStorage->storage_area,
                    "container_id" => $bulkWarehouseStorage->container_id,
                    "is_full" => false,
                ],
            ]
        ])->assertOk();

        // 清点第二个箱子
        $stockBody = [
            'boxes' => [[
                'id' => $warehouseEntryBox->last()->id,
                'weight' => 10,
                'length' => 10,
                'width' => 10,
                'height' => 10,
            ]],
            'source_id' => $warehouseEntry->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT,
            'container_standard' => "40GP",
            'has_live_unloading_charge' => false,
            "is_truck" => true,
            "arrivedTruckCount" => 1
        ];
        $response = $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), $stockBody);
        $response->assertOk();
        $stockId = $response->json('data.id');
        $this->adminSignIn()->post(route('admin.warehouse-entries.do-put-away'), [
            'id' => $warehouseEntry->id,
            'stocktake_id' => $stockId,
            'shelves_data' => [
                [
                    "box_id" => $warehouseEntryBox->last()->id,
                    "storage_area" => $bulkWarehouseStorage->storage_area,
                    "container_id" => $bulkWarehouseStorage->container_id,
                    "is_full" => false,
                ],
            ]
        ])->assertOk();
    }

    /**
     * 测试：一个完整的 清点 和 上架流程
     * @group TransportEntryStockTakeAndPutAwayTest-testStockTakeAndPutaway
     */
    public function testDoPutAwayWhenStockTakeAndPutaway()
    {
        $bulkCommodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $warehouseEntry = factory(InboundOrder::class)->create([
            'user_id' => $bulkCommodity->user_id,
            'warehouse_id' => 1,
            'entryId' => $this->faker->word(),
            'is_transport' => true,
            'is_truck' => false,
            'is_official_shipper' => false,
            'entry_type' => InboundOrder::TYPE_EXPRESS
        ]);
        $warehouseEntryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $warehouseEntry->id,
            'state' => InboundOrderBox::STATE_WAIT,
        ]);
        $warehouseEntryBox->state = InboundOrderBox::STATE_WAIT;
        $warehouseEntryBox->save();

        $item = factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $warehouseEntryBox->id,
            'mounted_count' => 0,
            'real_count' => 0,
            'count' => 2,
        ]);
        $warehouseEntry->runEvent('confirm_shipping');
        $stockBody = [
            'boxes' => [[
                'id' => $warehouseEntryBox->id,
                'weight' => 10,
                'length' => 10,
                'width' => 10,
                'height' => 10,
            ]],
            'source_id' => $warehouseEntry->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT,
            'container_standard' => "40GP",
            'has_live_unloading_charge' => false,
        ];
        $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), $stockBody)->assertOk();

        $warehouseEntryBox->refresh();

        // 断言标记箱子被标记为了清点, 并且记录了长宽高重量
        $this->assertEquals(InboundOrderBox::STATE_STOCKTAKE, $warehouseEntryBox->state);
        $this->assertEquals(10, $warehouseEntryBox->length);
        $this->assertEquals(10, $warehouseEntryBox->width);
        $this->assertEquals(10, $warehouseEntryBox->height);
        $this->assertEquals(10, $warehouseEntryBox->weight);

        // 同时有创建了清点记录
        $stock = InboundOrderStocktake::query()->where('source_id', $warehouseEntry->id)
            ->where('source', InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT)
            ->where('is_transport', true)
            ->first();
        $this->assertNotNull($stock);

        // 有记录了清点的箱子明细
        $stockBox = $stock->boxes()->where('box_id', $warehouseEntryBox->id)->first();
        $this->assertNotNull($stockBox);

        //推荐储位
        $requestData = [
            'stocktake_id' => $stock->id,
        ];
        $httpBuildQuery = http_build_query($requestData);
        $response = $this->adminSignIn()->get(route('admin.warehouse-entries.recommend') . '?' . $httpBuildQuery);
        $response->assertOk();
        $containers = $response->json('data.data');
        $this->assertCount(1, $containers);
        //$this->assertEquals($containers[0]['storage_area'], Warehouse::AREA_STACK);

        // 对清点进行上架
        $bulkWarehouseStorage = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->where('is_full', false)
            ->orderBy('id')->first();
        $response = $this->adminSignIn()->post(route('admin.warehouse-entries.do-put-away'), [
            'id' => $warehouseEntry->id,
            'stocktake_id' => $stock->id,
            'shelves_data' => [
                [
                    "box_id" => $stockBox->box_id,
                    "storage_area" => $bulkWarehouseStorage->storage_area,
                    "container_id" => $bulkWarehouseStorage->container_id,
                    "is_full" => false,
                ],
            ]
        ]);
        $response->assertOk();
        // 看各种数量是否正确：
        $this->assertEquals($item->refresh()->mounted_count, 2);
        $this->assertEquals($warehouseEntry->refresh()->item_real_count, 2);
        $this->assertEquals($warehouseEntry->state, InboundOrder::STATE_ON_SHELVES);
        $this->assertEquals($stock->refresh()->status, InboundOrderStocktake::STATUS_FINISHED);
        $this->assertEquals($warehouseEntryBox->refresh()->state, InboundOrderBox::STATE_CHECKED);
    }

    /**
     * @test
     * @group bulk-warehouse-entries-shelves-storage
     * @return void
     */
    public function testShelvesStorageInfoWhenParamsValidateError()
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
     * @group bulk-warehouse-entries-shelves-storage
     * @return void
     */
    public function testShelvesStorageInfoWhenPutAwayTwo()
    {
        // 首先找个储位，营造一个 已上架的情况
        $commodity1 = factory(Commodity::class)->create();
        // 进一个密集区
        $storage = factory(WarehouseStorage::class)->create([
            'container_id' => 123,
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
     * @group bulk-warehouse-entries-shelves-storage
     */
    public function testShelvesStorageInfoWhenStockMultiple()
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
    public function testShelvesStorageInfoWhenNewStorageTime()
    {
        $warehouse = factory(Warehouse::class)->create();
        $warehouseId = $warehouse->id;

        for ($i = 1; $i < 30; $i++) {
            WarehouseStorage::withoutEvents(function () use ($warehouseId, $i) {
                $b = WarehouseStorage::create(['container_id' => $i, 'warehouse_id' => $warehouseId, 'storage_area' => Warehouse::AREA_RACK, 'maxcount' => 1000]);
                $b->storage_area = Warehouse::AREA_RACK;
                $b->save();
            });
            WarehouseStorage::withoutEvents(function () use ($warehouseId, $i) {
                $a = WarehouseStorage::create(['container_id' => ($i + 1), 'warehouse_id' => $warehouseId, 'storage_area' => Warehouse::AREA_STACK, 'maxcount' => 1000]);
                $a->storage_area = Warehouse::AREA_STACK;
                $a->save();
            });
        }
        $url = route('admin.warehouse-entries.recommend');

        $commodity1 = factory(Commodity::class)->create();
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
        $storage = WarehouseStorage::query()->where('id', $containerId)->first();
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
        $admin1 = AdminUser::query()->where('id', 1)->firstOrFail();
        $token = auth()->login($admin1);
        $this->withHeaders([
            'Authorization' => 'Bearer ' . $token
        ]);
        $response = $this->get($url . '?' . http_build_query($requestData));
        $content = json_decode($response->content(), true);
        // 没问题，两个管理员共享过期时间
        $this->assertTrue($content['data']['cacheStorageTime'] < 300);

        // 在创建一个商品，已经有储位了，但是后续推荐，那么这种情况，应该不会有倒计时标识
        $commodity2 = factory(Commodity::class)->create();
        $storage = WarehouseStorage::query()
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
    public function testShelvesStorageInfoWhenStockInfo()
    {
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();

        $commodity1 = factory(Commodity::class)->create();
        factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity1,
            'count' => 10,
            'stocktake_id' => $stockTake->id,
            'warehouse_id' => 1,
            'put_item_count' => 0,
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
     * 测试一下通过清点推荐储位的时候，是否能够返回对应的 stocktake_item_id
     * @group bulk-warehouse-entries-shelves-storage
     * @return void
     */
    public function testShelvesStorageInfoWhenStockInfoResponse()
    {
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();

        $commodity1 = factory(Commodity::class)->create();
        $item1 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity1,
            'count' => 10,
            'stocktake_id' => $stockTake->id,
            'warehouse_id' => 1,
            'put_item_count' => 0,
        ]);
        $commodity2 = factory(Commodity::class)->create();
        $item2 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity2,
            'count' => 10,
            'stocktake_id' => $stockTake->id,
            'warehouse_id' => 1,
            'put_item_count' => 0,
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
    public function testShelvesStorageInfoWhenStockInfoZeroResponse()
    {
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();

        $commodity1 = factory(Commodity::class)->create();
        $item1 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity1,
            'count' => 0,
            'stocktake_id' => $stockTake->id,
            'warehouse_id' => 1,
            'put_item_count' => 0,
        ]);
        $commodity2 = factory(Commodity::class)->create();
        $item2 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity2,
            'count' => 10,
            'stocktake_id' => $stockTake->id,
            'warehouse_id' => 1,
            'put_item_count' => 0,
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
    public function testShelvesStorageInfoSuccess()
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
        $recommendCount = WarehouseStocktakeRecommendStorageLog::query()->get();
        $this->assertCount(2, $recommendCount);

        $commodity2 = factory(Commodity::class)->create();
        // 非首次上架
        $warehouseStorage = WarehouseStorage::query()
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
     * 发货区域为密集区，则只推荐密集区储位
     * @group bulk-warehouse-entries-shelves-storage
     */
    public function testShelvesStorageInfoWhenRecommendStackContainerWhenAreaIsStack()
    {
        $url = route('admin.warehouse-entries.recommend');
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $this->commodityWarehouseCreateOrUpdate([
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
    public function testShelvesStorageInfoWhenTransportFirtst()
    {
        $url = route('admin.warehouse-entries.recommend');
        $commodity1 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        factory(InboundOrderBox::class, 5)->create([
            'entry_id' => $entry->id,
        ]);
        $entryList = InboundOrderBox::query()->where('entry_id', $entry->id)->get();
        foreach ($entryList as $info) {
            factory(InboundOrderBoxItem::class)->create([
                'commodity_id' => $commodity1->id,
                'box_id' => $info->id,
            ]);
        }
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'user_id' => $commodity1->user_id,
            'status' => InboundOrderStocktake::STATUS_PRINTED,
            'is_transport' => true,
            'source_id' => $entry->id,
            'source' => InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();
        foreach ($entryList as $info) {
            factory(InboundOrderStocktakeBox::class)->create([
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
        $response->assertOk();
        $containers = $response->json('data.data');
        $this->assertCount(1, $containers);
        //$this->assertEquals($containers[0]['storage_area'], Warehouse::AREA_STACK);
    }

    /**
     * 转运非首次上架
     * @group testBulkTransportShelvesStorageInfoNotFirtst
     * @return void
     */
    public function testShelvesStorageInfoWhenTransportNotFirtst()
    {
        $warehouseId = 1;
        $url = route('admin.warehouse-entries.recommend');
        $commodity1 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => $warehouseId,
        ]);
        factory(InboundOrderBox::class, 5)->create([
            'entry_id' => $entry->id,
            'order_id' => null,
        ]);
        $entryBoxList = InboundOrderBox::query()->where('entry_id', $entry->id)->get();
        foreach ($entryBoxList as $info) {
            factory(InboundOrderBoxItem::class)->create([
                'commodity_id' => $commodity1->id,
                'box_id' => $info->id,
            ]);
        }
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'user_id' => $commodity1->user_id,
            'status' => InboundOrderStocktake::STATUS_PRINTED,
            'is_transport' => true,
            'source_id' => $entry->id,
            'source' => InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();
        foreach ($entryBoxList as $info) {
            factory(InboundOrderStocktakeBox::class)->create([
                'user_id' => $commodity1->user_id,
                'stocktake_id' => $stockTake->id,
                'box_id' => $info->id,
            ]);
        }
        //占据1个储位已满，2个储位未满
        $storageBoxMap = [];
        $storageList = WarehouseStorage::query()
            ->whereNull('commodity_id')
            ->where('warehouse_id', $warehouseId)
            ->where("storage_area", Warehouse::AREA_STACK)
            ->limit(3)->get();
        foreach ($storageList as $info) {
            $storageBoxInfo = factory(WarehouseStorageBox::class)->create([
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
            $info->is_transport = true;
            $info->save();
            factory(InboundOrderWarehouseStorageBoxMap::class)->create([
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
// @codingStandardsIgnoreEnd
