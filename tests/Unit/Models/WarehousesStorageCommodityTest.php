<?php

namespace Tests\Unit\Models;

use App\Commodity;
use App\CommodityWarehouse;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\Models\WarehouseStorageTask;
use App\User;
use App\Warehouse;
use App\WarehouseCommoditiesArea;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Database\Seeders\TestingSeeder;
use Tests\FeatureTestCase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Foundation\Testing\DatabaseTransactions;

class WarehousesStorageCommodityTest extends FeatureTestCase
{
    use DatabaseTransactions;
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $this->mockMessageServer();
        $user = User::query()->first();
        $this->user = $user;
    }

    /**
     * 测试当修改批次库存，超过储位最大库存时，应当会抛出异常
     */
    public function testBiggerThanContainerMaxCount()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $container = factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'maxcount' => 100
        ]);
        $batch = factory(WarehousesStorageCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $batch->mounted_count = 201;
        $this->expectException(\Exception::class);
        $batch->save();
    }

    /**
     * 当创建或者更新一个批次，应当更新commodity_warehouses.total_mounted_count
     */
    public function testCreateABatchShouldUpdateTotalMountedCount()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $container = factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $random = random_int(1, 100);
        $batch = factory(WarehousesStorageCommodity::class)->create([
            'count' => 100,
            'mounted_count' => $random,
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);

        $this->assertEquals($commodity->commodityWarehouse(1)->total_mounted_count, $random);

        $batch->mounted_count += 1;
        $batch->save();
        $this->assertEquals($commodity->commodityWarehouse(1)->total_mounted_count, $random + 1);

        $batch->mounted_count -= 1;
        $batch->save();
        $this->assertEquals($commodity->commodityWarehouse(1)->total_mounted_count, $random + 1 - 1);
    }
}
