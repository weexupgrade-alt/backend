<?php

namespace Tests\Unit\Services\SequinModelGlobalCaching;

use App\Commodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Support\Facades\DB;
use Tests\FeatureTestCase;
use Tests\TestCase;

class CommodityGlobalCachingTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    public function testFind()
    {
        //无缓存,则直接到DB查询
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $findCommodity = Commodity::query()->find($commodity->id);
        $this->assertNotNull($findCommodity);

        //isQueryGlobalCacheable 属性标识没有命中到缓存
        $this->assertFalse($findCommodity->getIsQueryGlobalCacheable());
        //有缓存，当前返回的是DB查询数据，但是globalCacheQueryLogs/isQueryGlobalCacheable属性标识有命中到缓存
        $cache = app('cache')->driver('redis')->getRedis()->client();
        $cacheKey = $commodity->getModelCacheKey($commodity->getTable(), $commodity->id);
        $cache->set($cacheKey, json_encode(['record' => $commodity->toArray()]));
        $findCommodity = Commodity::query()->find($commodity->id);
        $this->assertTrue($findCommodity->getIsQueryGlobalCacheable());
        $queryLogs = $findCommodity->getGlobalCacheQueryLog();
        $this->assertEquals(1, count($queryLogs));
        $queryLog = $queryLogs[0];
        $this->assertTrue(isset($queryLog[$cacheKey]));
        $this->assertEquals($commodity->id, $queryLog[$cacheKey]['record']['id']);

        //修改缓存里值，当前返回的是DB查询数据。所以不影响查询结果
        $cacheCommodity = $commodity->toArray();
        $cacheCommodity['barCode'] = 'abc123456';
        $cache->set($cacheKey, json_encode(['record' => $cacheCommodity]));
        $findCommodity = Commodity::query()->find($commodity->id);
        $this->assertEquals($findCommodity->barCode, $commodity->barCode);
        $this->assertNotEquals($findCommodity->barCode, $cacheCommodity['barCode']);

        //已软删除的
        $findCommodity = Commodity::query()->onlyTrashed()->find($commodity->id);
        $this->assertNull($findCommodity);
        //包含软删除的所有数据
        $findCommodity = Commodity::query()->withTrashed()->find($commodity->id);
        $this->assertNotNull($findCommodity);

        //有其它查询条件，不会走缓存和命中到缓存
        $findCommodity = Commodity::query()->where('barCode', $commodity->barCode)->find($commodity->id);
        $this->assertNotNull($findCommodity);
        $this->assertFalse($findCommodity->getIsQueryGlobalCacheable());
        $this->assertEmpty($findCommodity->getGlobalCacheQueryLog());
    }


    public function testFindMany()
    {
        //无缓存,则直接到DB查询
        $commodity1 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $commodity2 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $ids = [$commodity1->id, $commodity2->id];
        $commodityLists = [
            $commodity1->id => $commodity1,
            $commodity2->id => $commodity2
        ];
        $findCommodityLists = Commodity::query()->findMany($ids);
        $this->assertEquals(2, $findCommodityLists->count());
        $cache = app('cache')->driver('redis')->getRedis()->client();
        foreach ($commodityLists as $info) {
            $cacheKey = $info->getModelCacheKey($info->getTable(), $info->id);
            $cache->set($cacheKey, json_encode(['record' => $info->toArray()]));
        }

        //有缓存，当前返回的是DB查询数据，但是globalCacheQueryLogs/isQueryGlobalCacheable属性标识有命中到缓存
        $findCommodityLists = Commodity::query()->findMany($ids);
        $this->assertEquals(2, $findCommodityLists->count());
        foreach ($findCommodityLists as $info) {
            $cacheKey = $info->getModelCacheKey($info->getTable(), $info->id);
            $this->assertTrue($info->getIsQueryGlobalCacheable());
            $queryLogs = $info->getGlobalCacheQueryLog();
            $queryLog = $queryLogs[0];
            $this->assertTrue(isset($queryLog[$cacheKey]));
            $this->assertEquals($info->id, $queryLog[$cacheKey]['record']['id']);
        }
        $cacheCommodityLists = [];
        // 修改缓存里值，当前返回的是DB查询数据。所以不影响查询结果
        foreach ($commodityLists as $info) {
            $cacheKey = $info->getModelCacheKey($info->getTable(), $info->id);
            $cacheCommodity = $info->toArray();
            $cacheCommodity['barCode'] = 'abc123456' . $info->id;
            $cacheCommodityLists[$info->id] = $cacheCommodity;
            $cache->set($cacheKey, json_encode(['record' => $cacheCommodity]));
        }
        $findCommodityLists = Commodity::query()->findMany($ids);
        $this->assertEquals(2, $findCommodityLists->count());
        $findCommodityLists->each(function ($info) use ($commodityLists, $cacheCommodityLists) {
            $this->assertEquals($info->barCode, $commodityLists[$info->id]->barCode);
            $this->assertNotEquals($info->barCode, $cacheCommodityLists[$info->id]['barCode']);
        });

        //已软删除的
        $findCommodityLists = Commodity::query()->onlyTrashed()->findMany($ids);
        $this->assertEmpty($findCommodityLists);
        //包含软删除的所有数据
        $findCommodityLists = Commodity::query()->withTrashed()->findMany($ids);
        $this->assertEquals(2, $findCommodityLists->count());


        //有其它查询条件，不会走缓存和命中到缓存
        $findCommodityLists = Commodity::query()->where('user_id', 80000)->findMany($ids);
        $this->assertEquals(2, $findCommodityLists->count());
        foreach ($findCommodityLists as $info) {
            $this->assertFalse($info->getIsQueryGlobalCacheable());
            $this->assertEmpty($info->getGlobalCacheQueryLog());
        }
    }


    public function testFirst()
    {
        //无缓存,则直接到DB查询
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $firstCommodity = Commodity::query()->where('id', $commodity->id)->first();
        $this->assertNotNull($firstCommodity);
        //isQueryGlobalCacheable 属性标识没有命中到缓存
        $this->assertFalse($firstCommodity->getIsQueryGlobalCacheable());

        //有缓存，当前返回的是DB查询数据，但是globalCacheQueryLogs/isQueryGlobalCacheable属性标识有命中到缓存
        $cache = app('cache')->driver('redis')->getRedis()->client();
        $cacheKey = $commodity->getModelCacheKey($commodity->getTable(), $commodity->id);
        $cache->set($cacheKey, json_encode(['record' => $commodity->toArray()]));
        $firstCommodity = Commodity::query()->where('id', $commodity->id)->first();
        $this->assertTrue($firstCommodity->getIsQueryGlobalCacheable());
        $queryLogs = $firstCommodity->getGlobalCacheQueryLog();
        $this->assertEquals(1, count($queryLogs));
        $queryLog = $queryLogs[0];
        $this->assertTrue(isset($queryLog[$cacheKey]));
        $this->assertEquals($commodity->id, $queryLog[$cacheKey]['record']['id']);

        //修改缓存里值，当前返回的是DB查询数据。所以不影响查询结果
        $cacheCommodity = $commodity->toArray();
        $cacheCommodity['barCode'] = 'abc123456';
        $cache->set($cacheKey, json_encode(['record' => $cacheCommodity]));
        $firstCommodity = Commodity::query()->where('id', $commodity->id)->first();
        $this->assertEquals($firstCommodity->barCode, $commodity->barCode);
        $this->assertNotEquals($firstCommodity->barCode, $cacheCommodity['barCode']);

        //已软删除的
        $firstCommodity = Commodity::query()->onlyTrashed()->where('id', $commodity->id)->first();
        $this->assertNull($firstCommodity);
        //包含软删除的所有数据
        $firstCommodity = Commodity::query()->withTrashed()->where('id', $commodity->id)->first();
        $this->assertNotNull($firstCommodity);

        //有其它查询条件，不会走缓存和命中到缓存
        $firstCommodity = Commodity::query()->where('barCode', $commodity->barCode)->where('id', $commodity->id)->first();
        $this->assertNotNull($firstCommodity);
        $this->assertFalse($firstCommodity->getIsQueryGlobalCacheable());
        $this->assertEmpty($firstCommodity->getGlobalCacheQueryLog());

        //设置 barCode 和 SKU的缓存
        $cacheBarCodeKey = $commodity->getModelCacheKey($commodity->getTable(), $commodity->barCode, 'barCode');
        $cache->set($cacheBarCodeKey, json_encode(['record' => $commodity->toArray()]));
        $cacheSkuKey = $commodity->getModelCacheKey($commodity->getTable(), $commodity->SKU, 'SKU');
        $cache->set($cacheSkuKey, json_encode(['record' => $commodity->toArray()]));
        //barCode查询也是支持缓存
        $firstCommodity = Commodity::query()->where('barCode', $commodity->barCode)->first();
        $this->assertNotNull($firstCommodity);
        $this->assertTrue($firstCommodity->getIsQueryGlobalCacheable());
        $queryLogs = $firstCommodity->getGlobalCacheQueryLog();
        $this->assertEquals(1, count($queryLogs));
        $queryLog = $queryLogs[0];
        $this->assertTrue(isset($queryLog[$cacheBarCodeKey]));
        $this->assertEquals($commodity->id, $queryLog[$cacheBarCodeKey]['record']['id']);
        $this->assertEquals($commodity->barCode, $queryLog[$cacheBarCodeKey]['record']['barCode']);
        //SKU查询也是支持缓存
        $firstCommodity = Commodity::query()->where('SKU', $commodity->SKU)->first();
        $this->assertNotNull($firstCommodity);
        $this->assertTrue($firstCommodity->getIsQueryGlobalCacheable());
        $queryLogs = $firstCommodity->getGlobalCacheQueryLog();
        $this->assertEquals(1, count($queryLogs));
        $queryLog = $queryLogs[0];
        $this->assertTrue(isset($queryLog[$cacheSkuKey]));
        $this->assertEquals($commodity->id, $queryLog[$cacheSkuKey]['record']['id']);
        $this->assertEquals($commodity->SKU, $queryLog[$cacheSkuKey]['record']['SKU']);
    }

    public function testGet()
    {
        //无缓存,则直接到DB查询
        $commodity1 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $commodity2 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $ids = [$commodity1->id, $commodity2->id];
        $commodityLists = [
            $commodity1->id => $commodity1,
            $commodity2->id => $commodity2
        ];
        $findCommodityLists = Commodity::query()->where('id', $commodity1->id)->get();
        $this->assertEquals(1, $findCommodityLists->count());
        //生成缓存
        $cache = app('cache')->driver('redis')->getRedis()->client();
        foreach ($commodityLists as $info) {
            $cacheKey = $info->getModelCacheKey($info->getTable(), $info->id);
            $cache->set($cacheKey, json_encode(['record' => $info->toArray()]));
        }

        //有缓存，当前返回的是DB查询数据，但是globalCacheQueryLogs/isQueryGlobalCacheable属性标识有命中到缓存
        $findCommodityLists = Commodity::query()->where('id', $commodity1->id)->get();
        $this->assertEquals(1, $findCommodityLists->count());
        foreach ($findCommodityLists as $info) {
            $cacheKey = $info->getModelCacheKey($info->getTable(), $info->id);
            $this->assertTrue($info->getIsQueryGlobalCacheable());
            $queryLogs = $info->getGlobalCacheQueryLog();
            $queryLog = $queryLogs[0];
            $this->assertTrue(isset($queryLog[$cacheKey]));
            $this->assertEquals($info->id, $queryLog[$cacheKey]['record']['id']);
        }
        //whereIn 也可以命中到缓存
        $findCommodityLists = Commodity::query()->whereIn('id', $ids)->get();
        $this->assertEquals(2, $findCommodityLists->count());
        foreach ($findCommodityLists as $info) {
            $cacheKey = $info->getModelCacheKey($info->getTable(), $info->id);
            $this->assertTrue($info->getIsQueryGlobalCacheable());
            $queryLogs = $info->getGlobalCacheQueryLog();
            $queryLog = $queryLogs[0];
            $this->assertTrue(isset($queryLog[$cacheKey]));
            $this->assertEquals($info->id, $queryLog[$cacheKey]['record']['id']);
        }
        $cacheCommodityLists = [];
        // 修改缓存里值，当前返回的是DB查询数据。所以不影响查询结果
        foreach ($commodityLists as $info) {
            $cacheKey = $info->getModelCacheKey($info->getTable(), $info->id);
            $cacheCommodity = $info->toArray();
            $cacheCommodity['barCode'] = 'abc123456' . $info->id;
            $cacheCommodityLists[$info->id] = $cacheCommodity;
            $cache->set($cacheKey, json_encode(['record' => $cacheCommodity]));
        }
        $findCommodityLists = Commodity::query()->whereIn('id', $ids)->get();
        $this->assertEquals(2, $findCommodityLists->count());
        $findCommodityLists->each(function ($info) use ($commodityLists, $cacheCommodityLists) {
            $this->assertEquals($info->barCode, $commodityLists[$info->id]->barCode);
            $this->assertNotEquals($info->barCode, $cacheCommodityLists[$info->id]['barCode']);
        });

        //已软删除的
        $findCommodityLists = Commodity::query()->onlyTrashed()->whereIn('id', $ids)->get();
        $this->assertEmpty($findCommodityLists);
        //包含软删除的所有数据
        $findCommodityLists = Commodity::query()->withTrashed()->whereIn('id', $ids)->findMany($ids);
        $this->assertEquals(2, $findCommodityLists->count());


        //有其它查询条件，不会走缓存和命中到缓存
        $findCommodityLists = Commodity::query()->whereIn('id', $ids)->where('user_id', 80000)->get();
        $this->assertEquals(2, $findCommodityLists->count());
        foreach ($findCommodityLists as $info) {
            $this->assertFalse($info->getIsQueryGlobalCacheable());
            $this->assertEmpty($info->getGlobalCacheQueryLog());
        }
    }

    public function testFirstOtherWhere()
    {
        $commodity1 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $commodity2 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $ids = [$commodity1->id, $commodity2->id];
        $commodityLists = [
            $commodity1->id => $commodity1,
            $commodity2->id => $commodity2
        ];
        //生成缓存
        $cache = app('cache')->driver('redis')->getRedis()->client();
        foreach ($commodityLists as $info) {
            $cacheKey = $info->getModelCacheKey($info->getTable(), $info->id);
            $cache->set($cacheKey, json_encode(['record' => $info->toArray()]));
        }
        //有其它查询条件，不会走缓存和命中到缓存
        $findCommodityInfo = Commodity::query()->whereIn('id', $ids)->first();
        $this->assertNotNull($findCommodityInfo);
        $this->assertFalse($findCommodityInfo->getIsQueryGlobalCacheable());
        $this->assertEmpty($findCommodityInfo->getGlobalCacheQueryLog());
        $findCommodityInfo = Commodity::query()->whereIn('id', $ids)->orderBy('id')->first();
        $this->assertNotNull($findCommodityInfo);
        $this->assertFalse($findCommodityInfo->getIsQueryGlobalCacheable());
        $this->assertEmpty($findCommodityInfo->getGlobalCacheQueryLog());
        $findCommodityInfo = Commodity::query()->whereIn('id', $ids)->limit(2)->first();
        $this->assertNotNull($findCommodityInfo);
        $this->assertFalse($findCommodityInfo->getIsQueryGlobalCacheable());
        $this->assertEmpty($findCommodityInfo->getGlobalCacheQueryLog());
        $findCommodityInfo = Commodity::query()->select('id')->whereIn('id', $ids)->first();
        $this->assertNotNull($findCommodityInfo);
        $this->assertFalse($findCommodityInfo->getIsQueryGlobalCacheable());
        $this->assertEmpty($findCommodityInfo->getGlobalCacheQueryLog());
        $findCommodityInfo = Commodity::query()->select(DB::raw('count(*) as total,id'))->whereIn('id', $ids)->groupBy('id')->first();
        $this->assertNotNull($findCommodityInfo);
        $this->assertFalse($findCommodityInfo->getIsQueryGlobalCacheable());
        $this->assertEmpty($findCommodityInfo->getGlobalCacheQueryLog());
    }


    public function testGetOtherWhere()
    {
        $commodity1 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $commodity2 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $ids = [$commodity1->id, $commodity2->id];
        $commodityLists = [
            $commodity1->id => $commodity1,
            $commodity2->id => $commodity2
        ];
        //生成缓存
        $cache = app('cache')->driver('redis')->getRedis()->client();
        foreach ($commodityLists as $info) {
            $cacheKey = $info->getModelCacheKey($info->getTable(), $info->id);
            $cache->set($cacheKey, json_encode(['record' => $info->toArray()]));
        }
        //有其它查询条件，不会走缓存和命中到缓存
        $findCommodityLists = Commodity::query()->whereIn('id', $ids)->where('user_id', 80000)->get();
        $this->assertEquals(2, $findCommodityLists->count());
        foreach ($findCommodityLists as $info) {
            $this->assertFalse($info->getIsQueryGlobalCacheable());
            $this->assertEmpty($info->getGlobalCacheQueryLog());
        }
        $findCommodityLists = Commodity::query()->whereIn('id', $ids)->orderBy('id')->get();
        $this->assertEquals(2, $findCommodityLists->count());
        foreach ($findCommodityLists as $info) {
            $this->assertFalse($info->getIsQueryGlobalCacheable());
            $this->assertEmpty($info->getGlobalCacheQueryLog());
        }
        $findCommodityLists = Commodity::query()->whereIn('id', $ids)->limit(2)->get();
        $this->assertEquals(2, $findCommodityLists->count());
        foreach ($findCommodityLists as $info) {
            $this->assertFalse($info->getIsQueryGlobalCacheable());
            $this->assertEmpty($info->getGlobalCacheQueryLog());
        }
        $findCommodityLists = Commodity::query()->select('id')->whereIn('id', $ids)->get();
        $this->assertEquals(2, $findCommodityLists->count());
        foreach ($findCommodityLists as $info) {
            $this->assertFalse($info->getIsQueryGlobalCacheable());
            $this->assertEmpty($info->getGlobalCacheQueryLog());
        }
        $findCommodityInfo = Commodity::query()->select(DB::raw('count(*) as total,id'))->whereIn('id', $ids)->groupBy('id')->first();
        $this->assertNotNull($findCommodityInfo);
        $this->assertFalse($findCommodityInfo->getIsQueryGlobalCacheable());
        $this->assertEmpty($findCommodityInfo->getGlobalCacheQueryLog());
    }
}
