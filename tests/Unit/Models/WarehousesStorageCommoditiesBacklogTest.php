<?php

namespace Tests\Unit\Models;

use App\Commodity;
use App\CommodityWarehouse;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\Models\WarehouseStorageTask;
use App\StorageBox;
use App\User;
use App\Warehouse;
use App\WarehouseCommoditiesArea;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Database\Seeders\TestingSeeder;
use Tests\FeatureTestCase;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Foundation\Testing\DatabaseTransactions;

class WarehousesStorageCommoditiesBacklogTest extends FeatureTestCase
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

    public function testGetContainers()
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
        $box = factory(StorageBox::class)->create([
            'container_id' => $container->id,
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
            'box_id' => $box->id,
        ]);
        $container->take_batch_id = $batch->id;
        $container->take_batch_time = $batch->put_on_at;
        $container->save();
        factory(WarehouseCommoditiesArea::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        // 应当能拿到前面构造的储位
        $result = WarehousesStorageCommoditiesBacklog::getContainers($commodity->id, 1, WarehousesStorageCommoditiesBacklog::SOURCE_ORDER);
        $this->assertEquals($container->id, $result->first()->id);

        // 对于补货，因为没有密集区储位，应当会抛出异常
        $this->expectException(\Exception::class);
        WarehousesStorageCommoditiesBacklog::getContainers($commodity->id, 1, WarehouseStorageTask::SOURCE_OUTBOUND_RACK_COMMODITIES_TRANSFER);
    }

    public function testBacklogCancel()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $container = factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'maxcount' => 500,
        ]);
        $box = factory(StorageBox::class)->create([
            'container_id' => $container->id,
        ]);
        $batch1 = factory(WarehousesStorageCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'put_on_at' => now(),
            'box_id' => $box->id,
        ]);

        $backlog = factory(WarehousesStorageCommoditiesBacklog::class)->create([
            'source_id' => 1,
            'source' => WarehousesStorageCommoditiesBacklog::SOURCE_ORDER,
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'count' => 50,
            'container_id' => $container->container_id,
            'batch_id' => $batch1->id,
            'warehouses_storages_id' => $container->id,
            'is_location_last_storage' => false,
            'put_on_at' => now(),
            'serial_number' => 1,
        ]);
        $backlog->runEvent('cancel');
        $backlog->refresh();
        $this->assertEquals($backlog->status, WarehousesStorageCommoditiesBacklog::STATUS_CANCEL);
        // 最早上架批次，应当从 null 置为 batch1
        $this->assertEquals($container->refresh()->take_batch_id, $batch1->id);
    }

    public function testCancelByCandition()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $container = factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'maxcount' => 500,
        ]);
        $box = factory(StorageBox::class)->create([
            'container_id' => $container->id,
        ]);
        $batch1 = factory(WarehousesStorageCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'put_on_at' => now(),
            'box_id' => $box->id,
        ]);

        $backlog = factory(WarehousesStorageCommoditiesBacklog::class)->create([
            'source_id' => 1,
            'source' => WarehousesStorageCommoditiesBacklog::SOURCE_ORDER,
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'count' => 50,
            'container_id' => $container->container_id,
            'batch_id' => $batch1->id,
            'warehouses_storages_id' => $container->id,
            'is_location_last_storage' => false,
            'put_on_at' => now(),
            'serial_number' => 1,
        ]);

        WarehousesStorageCommoditiesBacklog::cancelByCondition([
            'commodity_id' => $commodity->id,
        ]);
        $backlog->refresh();
        $this->assertEquals($backlog->status, WarehousesStorageCommoditiesBacklog::STATUS_CANCEL);
        // 最早上架批次，应当从 null 置为 batch1
        $this->assertEquals($container->refresh()->take_batch_id, $batch1->id);
    }

    public function testSourceToName()
    {
        $this->assertEquals(
            WarehousesStorageCommoditiesBacklog::sourceToName(WarehouseStorageTask::SOURCE_BULK_COMMODITY_CHANGE_TYPE),
            '大转小'
        );
        $this->assertEquals(
            WarehousesStorageCommoditiesBacklog::sourceToName(WarehouseStorageTask::SOURCE_COMMODITIES_CHANGE_TYPE),
            '小转大'
        );
        $this->assertEquals(
            WarehousesStorageCommoditiesBacklog::sourceToName(WarehouseStorageTask::SOURCE_COMMODITY_CROSS_AREA_TRANSFER),
            '跨区域转移'
        );
        $this->assertEquals(
            WarehousesStorageCommoditiesBacklog::sourceToName(WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER),
            '同区域转移'
        );
        $this->assertEquals(
            WarehousesStorageCommoditiesBacklog::sourceToName(WarehouseStorageTask::SOURCE_OUTBOUND_RACK_COMMODITIES_TRANSFER),
            '订单补货'
        );
        $this->assertEquals(
            WarehousesStorageCommoditiesBacklog::sourceToName(WarehouseStorageTask::SOURCE_RACK_COMMODITIES_TRANSFER),
            '流通区补货'
        );
        $this->assertEquals(
            WarehousesStorageCommoditiesBacklog::sourceToName(WarehouseStorageTask::SOURCE_RETURN_PLAN_COMMODITY_CHANGE_TYPE),
            '退仓转小包'
        );
        $this->assertEquals(
            WarehousesStorageCommoditiesBacklog::sourceToName(WarehouseStorageTask::SOURCE_SCATTERED_PUT_AWAY),
            '零星下架'
        );
        $this->assertEquals(
            WarehousesStorageCommoditiesBacklog::sourceToName(WarehousesStorageCommoditiesBacklog::SOURCE_ORDER),
            '订单出库'
        );
        $this->assertEquals(
            WarehousesStorageCommoditiesBacklog::sourceToName(WarehousesStorageCommoditiesBacklog::SOURCE_COMMODITY_DISCARD),
            '小包弃置'
        );
    }
}
