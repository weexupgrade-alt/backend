<?php

namespace Tests\Unit\Services\SequinModelGlobalCaching;

use App\Commodity;
use App\CommodityWarehouse;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Tests\FeatureTestCase;

class ShippingCountsSequinGlobalCacheTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    public function testShippingCountWarehouseSequinGlobalCacheKeys()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $entry = factory(InboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'container_standard' => '20GP',
        ]);
        $entryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
        ]);
        // 上架数量超过最大数量
        $entryBoxItem = factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $entryBox->id,
            'count' => 1000,
        ]);
        $keys = InboundOrder::shippingCountWarehouseSequinGlobalCacheKeys([
            [
                'warehouse_id' => 1,
                'user_id' => 80000,
                'commodity_id' => $commodity->id,
            ],
        ]);
        $this->assertIsArray($keys);
        $this->assertCount(1, $keys);
        $tKey = sprintf('backend_app:inbound_order_box_items:shipping_count:warehouse_id-user_id-commodity_id:%d-%d-%d', 1, 80000, $commodity->id);
        $this->assertEquals($tKey, $keys[0]);
        $keys = InboundOrder::shippingCountWarehouseSequinGlobalCacheKeys([
            [
                'warehouse_id' => 1,
                'commodity_id' => $commodity->id,
            ],
        ]);
        $this->assertIsArray($keys);
        $this->assertCount(1, $keys);
        $tKey = sprintf('backend_app:inbound_order_box_items:shipping_count:warehouse_id-commodity_id:%d-%d', 1, $commodity->id);
        $this->assertEquals($tKey, $keys[0]);
    }

    public function testShippingCountSequinGlobalCacheClean()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $entry = factory(InboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);
        $entryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
        ]);
        // 上架数量超过最大数量
        $entryBoxItem = factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $entryBox->id,
            'count' => 1000,
        ]);
        $keys = InboundOrder::shippingCountWarehouseSequinGlobalCacheKeys([
            [
                'warehouse_id' => 1,
                'user_id' => 80000,
                'commodity_id' => $commodity->id,
            ],
            [
                'warehouse_id' => 1,
                'commodity_id' => $commodity->id,
            ],
        ]);
        foreach ($keys as $tKey) {
            //写入全局中心缓存
            Redis::set($tKey, json_encode([
                'commodity_id' => $commodity->id,
                'warehouse_id' => 1,
                'shipping_count' => 1,
            ]));
            //验证缓存存在
            $cacheExists = Redis::exists($tKey);
            $this->assertTrue((bool)$cacheExists);
        }
        //$items = $entry->refresh()->items;
        //数据变更
        $entry->item_count = 1;
        $entry->save();
        //缓存都会被清理
        foreach ($keys as $tKey) {
            $cacheExists = Redis::exists($tKey);
            $this->assertFalse((bool)$cacheExists);
        }
    }
}
