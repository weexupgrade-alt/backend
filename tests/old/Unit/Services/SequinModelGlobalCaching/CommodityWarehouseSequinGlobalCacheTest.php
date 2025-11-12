<?php

namespace Tests\old\Unit\Services\SequinModelGlobalCaching;

use App\Commodity;
use App\CommodityWarehouse;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Support\Facades\Redis;
use Tests\old\FeatureTestCase;

class CommodityWarehouseSequinGlobalCacheTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    public function testCommodityWarehouseSequinGlobalCacheKeys()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        factory(CommodityWarehouse::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'sorting_count' => 0,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $keys = CommodityWarehouse::commodityWarehouseSequinGlobalCacheKeys([
            [
                'warehouse_id' => 1,
                'user_id' => 80000,
                'commodity_id' => $commodity->id,
            ],
        ]);
        $this->assertIsArray($keys);
        $this->assertCount(1, $keys);
        $tKey = sprintf('backend_app:commodity_warehouses:warehouse_id-user_id-commodity_id:%d-%d-%d', 1, 80000, $commodity->id);
        $this->assertEquals($tKey, $keys[0]);
        $keys = CommodityWarehouse::commodityWarehouseSequinGlobalCacheKeys([
            [
                'warehouse_id' => 1,
                'user_id' => 80000,
                'SKU' => $commodity->SKU,
            ],
        ]);
        $this->assertIsArray($keys);
        $this->assertCount(1, $keys);
        $tKey = sprintf('backend_app:commodity_warehouses:warehouse_id-user_id-SKU:%d-%d-%s', 1, 80000, $commodity->SKU);
        $this->assertEquals($tKey, $keys[0]);
        $keys = CommodityWarehouse::commodityWarehouseSequinGlobalCacheKeys([
            [
                'warehouse_id' => 1,
                'user_id' => 80000,
                'barCode' => $commodity->barCode,
            ],
        ]);
        $this->assertIsArray($keys);
        $this->assertCount(1, $keys);
        $tKey = sprintf('backend_app:commodity_warehouses:warehouse_id-user_id-barCode:%d-%d-%s', 1, 80000, $commodity->barCode);
        $this->assertEquals($tKey, $keys[0]);

        $keys = CommodityWarehouse::commodityWarehouseSequinGlobalCacheKeys([
            [
                'warehouse_id' => 1,
                'commodity_id' => $commodity->id,
            ],
        ]);
        $this->assertIsArray($keys);
        $this->assertCount(1, $keys);
        $tKey = sprintf('backend_app:commodity_warehouses:warehouse_id-commodity_id:%d-%d', 1, $commodity->id);
        $this->assertEquals($tKey, $keys[0]);
        $keys = CommodityWarehouse::commodityWarehouseSequinGlobalCacheKeys([
            [
                'warehouse_id' => 1,
                'SKU' => $commodity->SKU,
            ],
        ]);
        $this->assertIsArray($keys);
        $this->assertCount(1, $keys);
        $tKey = sprintf('backend_app:commodity_warehouses:warehouse_id-SKU:%d-%s', 1, $commodity->SKU);
        $this->assertEquals($tKey, $keys[0]);
        $keys = CommodityWarehouse::commodityWarehouseSequinGlobalCacheKeys([
            [
                'warehouse_id' => 1,
                'barCode' => $commodity->barCode,
            ],
        ]);
        $this->assertIsArray($keys);
        $this->assertCount(1, $keys);
        $tKey = sprintf('backend_app:commodity_warehouses:warehouse_id-barCode:%d-%s', 1, $commodity->barCode);
        $this->assertEquals($tKey, $keys[0]);
    }

    public function testCommodityWarehouseSequinGlobalCacheClean()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $commodityWarehouse = factory(CommodityWarehouse::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'sorting_count' => 0,
            'total_mounted_count' => 0,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $keys = CommodityWarehouse::commodityWarehouseSequinGlobalCacheKeys([
            [
                'warehouse_id' => 1,
                'user_id' => 80000,
                'commodity_id' => $commodity->id,
            ],
            [
                'warehouse_id' => 1,
                'user_id' => 80000,
                'SKU' => $commodity->SKU,
            ],
            [
                'warehouse_id' => 1,
                'user_id' => 80000,
                'barCode' => $commodity->barCode,
            ],
            [
                'warehouse_id' => 1,
                'commodity_id' => $commodity->id,
            ],
            [
                'warehouse_id' => 1,
                'SKU' => $commodity->SKU,
            ],
            [
                'warehouse_id' => 1,
                'barCode' => $commodity->barCode,
            ],
        ]);
        foreach ($keys as $tKey) {
            //写入全局中心缓存
            Redis::set($tKey, json_encode([
                'commodity_id' => $commodity->id,
                'warehouse_id' => 1,
                'sorting_count' => 0,
                'total_mounted_count' => 0,
            ]));
            //验证缓存存在
            $cacheExists = Redis::exists($tKey);
            $this->assertTrue((bool)$cacheExists);
        }
        //数据变更
        $commodityWarehouse->total_mounted_count = 1;
        $commodityWarehouse->save();
        //缓存都会被清理
        foreach ($keys as $tKey) {
            $cacheExists = Redis::exists($tKey);
            $this->assertFalse((bool)$cacheExists);
        }
    }
}
