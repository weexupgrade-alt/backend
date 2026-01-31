<?php

namespace Tests\Feature\Http\Controllers\Admin;

use App\Commodity;
use App\InboundOrder;
use App\InboundOrderBox;
use App\AdminUser;
use App\InboundOrderBoxItem;
use App\InboundOrderStocktake;
use App\InboundOrderStocktakeItem;
use App\Services\Business\Inventory\StorageManager\ShelvesManager;
use App\Services\Business\Inventory\StorageManager\StorageManager;
use App\Warehouse;
use App\WarehouseStocktakeRecommendStorageLog;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Redis;
use Tests\FeatureTestCase;

class WarehouseEntriesControllerTest extends FeatureTestCase
{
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
    // @codingStandardsIgnoreEnd
}
