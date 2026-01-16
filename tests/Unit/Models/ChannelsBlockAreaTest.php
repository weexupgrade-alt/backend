<?php

namespace Tests\Unit\Models;

use App\Helper;
use App\Models\ChannelsBlockArea;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Redis;
use Tests\TestCase;

class ChannelsBlockAreaTest extends TestCase
{
    public function testGetRedisCacheKeySuccess()
    {
        $this->assertEquals(
            Helper::REDIS_KEY_PREFIX . 'channels_block_area:key:%s',
            ChannelsBlockArea::getRedisCacheKey()
        );
    }

    public function testGetDataForCacheSuccess()
    {
        $cacheKey = 'BLOCK_CACHE_KEY';
        $blockArea = ['10001', '10002'];
        $originConfig = Config::get('global_cache.shipping_table');
        Config::set('global_cache.shipping_table', true);
        Redis::shouldReceive('get')
            ->once()
            ->with(sprintf(ChannelsBlockArea::getRedisCacheKey(), $cacheKey))
            ->andReturn(json_encode(['record' => ['block_area' => $blockArea]]));

        try {
            $this->assertEquals($blockArea, ChannelsBlockArea::getDataForCache($cacheKey));
        } finally {
            Config::set('global_cache.shipping_table', $originConfig);
        }
    }

    public function testGetDataForSqlSuccess()
    {
        $blockArea = ['20001', '20002'];
        ChannelsBlockArea::query()->create([
            'key' => 'SQL_BLOCK_KEY',
            'block_area' => $blockArea,
        ]);

        $this->assertEquals($blockArea, ChannelsBlockArea::getDataForSql('SQL_BLOCK_KEY'));
    }

    public function testGetDataForFileSuccess()
    {
        $originConfig = Config::get('shipping.block_area');
        Config::set('shipping.block_area', [
            'FILE_BLOCK_KEY' => ['30001', '30002'],
        ]);

        try {
            $this->assertEquals(['30001', '30002'], ChannelsBlockArea::getDataForFile('FILE_BLOCK_KEY'));
        } finally {
            Config::set('shipping.block_area', $originConfig);
        }
    }
}
