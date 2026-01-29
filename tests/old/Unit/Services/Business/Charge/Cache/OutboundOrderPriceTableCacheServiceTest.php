<?php

namespace Tests\old\Unit\Services\Business\Charge\Cache;

use App\ChannelsConfig;
use App\Services\Business\Charge\Cache\OutboundOrderPriceTableCacheService;
use Illuminate\Support\Facades\Redis;
use Tests\old\FeatureTestCase;

class OutboundOrderPriceTableCacheServiceTest extends FeatureTestCase
{
    public function testGetCachedPriceTable()
    {
        // 创建 partial mock，只模拟 buildCacheKey 方法
        $cache = $this->createPartialMock(OutboundOrderPriceTableCacheService::class, ['buildCacheKey']);

        // 设置连续调用的返回值：第一次返回 null，第二次返回 "test_cache_key"
        $cache->expects($this->exactly(2))
            ->method('buildCacheKey')
            ->with(1)
            ->willReturnOnConsecutiveCalls(null, "test_cache_key");

        // 第一次调用，buildCacheKey 返回 null
        $this->assertNull($cache->getCachedPriceTable(1));

        // 为第二次调用准备 Redis 数据
        Redis::set('test_cache_key', json_encode(['sum' => 100]));

        // 第二次调用，buildCacheKey 返回 "test_cache_key"
        $result = $cache->getCachedPriceTable(1);
        $this->assertIsArray($result);
        $this->assertEquals(100, $result['sum']);
    }

    public function testBuildCacheKey()
    {
        $cache = $this->createPartialMock(OutboundOrderPriceTableCacheService::class, ['calculateVersion']);

        $aggregateVersion = 'abcdef';
        $cache->expects($this->once())
            ->method('calculateVersion')
            ->with(1)
            ->willReturn($aggregateVersion);

        // 调用方法并验证返回值
        $this->assertEquals(
            $cache->buildCacheKey(1),
            str_replace('{aggregateVersion}', $aggregateVersion, config('cache.outbound_order_cache.keys.price_table_cache'))
        );
    }

    public function testCachePriceTable()
    {
        $cache = $this->createPartialMock(OutboundOrderPriceTableCacheService::class, ['buildCacheKey']);

        $cacheKey = 'test_cache_key';
        $cache->expects($this->exactly(2))
            ->method('buildCacheKey')
            ->with(1)
            ->willReturn($cacheKey);

        $cache->cachePriceTable(1, ['sum' => 200]);

        $price = $cache->getCachedPriceTable(1);
        $this->assertIsArray($price);
        $this->assertEquals(200, $price['sum']);
    }

    public function testCalculateVersion()
    {
        $cache = $this->createPartialMock(OutboundOrderPriceTableCacheService::class, [
            'getGlobalVersion',
            'getBaseVersion',
            'getRelatedVersions'
        ]);
        $cache->expects($this->once())
            ->method('getGlobalVersion')
            ->willReturn('global_version');
        $cache->expects($this->once())
            ->method('getBaseVersion')
            ->willReturn('base_version');
        $cache->expects($this->once())
            ->method('getRelatedVersions')
            ->willReturn('related_version');

        $this->assertEquals(hash('sha256', "base_version" . "related_version" . "global_version" . config('cache.outbound_order_cache.version')), $cache->calculateVersion(1));
    }


    public function testGetBaseVersion()
    {
        $cache = new OutboundOrderPriceTableCacheService();
        $keyTemplate = config('cache.outbound_order_cache.keys.base_version');
        $key = str_replace('{id}', 123456, $keyTemplate);
        Redis::set($key, "base_version_123456");
        $this->assertEquals("base_version_123456", $cache->getBaseVersion(123456));
    }

    public function testGetGlobalVersion()
    {
        $cache = new OutboundOrderPriceTableCacheService();
        $key = config('cache.outbound_order_cache.keys.global_version');
        Redis::set($key, "global_version_123456");
        $this->assertEquals("global_version_123456", $cache->getGlobalVersion());
    }

    public function testGetRelatedVersions()
    {
        $relatedKeyTemplate = config('cache.outbound_order_cache.keys.outbound_order_relateds');
        $relatedKey = str_replace('{id}', "123321", $relatedKeyTemplate);

        $relatedList = [
            'warehouses' => ['1'],
            'commodities' => ["1"],
            'packing_materials' => [1],
            'users' => [80000],
            'channels_config' => ["channel_version"]
        ];

        $channelConfig = factory(ChannelsConfig::class)->create([
            'key' => 'channel_version',
            'vol_weight_parameter' => 10,
            'price' => 10,
            'fule_rate' => 10,
        ]);

        Redis::set($relatedKey, json_encode($relatedList));
        $cache = new OutboundOrderPriceTableCacheService();
        $versionKeyTemplate = config('cache.outbound_order_cache.keys.related_version');

        // 为每个相关数据设置版本号
        foreach ($relatedList as $table => $ids) {
            foreach ($ids as $id) {
                $versionKey = str_replace(['{table}', '{id}'], [$table, $id], $versionKeyTemplate);
                Redis::set($versionKey, $table . "_" . $id . "_version");
            }
        }

        $channelVersionKey = str_replace(['{table}', '{id}'], ['channels_config', $channelConfig->id], $versionKeyTemplate);
        Redis::set($channelVersionKey, "channels_config" . "_" . $channelConfig->id . "_version");

        $result = $cache->getRelatedVersions(123321);
        $this->assertNotNull($result);
        $this->assertEquals($result, hash('sha256', implode("", [
            'warehouses_1_version',
            'commodities_1_version',
            'packing_materials_1_version',
            'users_80000_version',
            'channels_config_' . $channelConfig->id . '_version'
        ])));
    }
}
