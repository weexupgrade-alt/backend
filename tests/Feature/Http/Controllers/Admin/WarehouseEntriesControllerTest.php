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
}
// @codingStandardsIgnoreEnd
