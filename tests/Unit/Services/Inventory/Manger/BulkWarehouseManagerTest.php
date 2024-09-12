<?php

namespace Tests\Unit\Services\Inventory\Manger;

use App\BulkCommodity;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehousesPutStorageBatch;
use App\BulkWarehouseStorage;
use App\InventoryLog;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\Services\Inventory\BulkWarehouseManager;
use App\Services\Inventory\WarehouseManager;
use App\User;
use App\Warehouse;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Godruoyi\Snowflake\LaravelSequenceResolver;
use Godruoyi\Snowflake\Snowflake;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Cache;
use Mockery\MockInterface;
use Tests\FeatureTestCase;

class BulkWarehouseManagerTest extends FeatureTestCase
{
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $user = User::query()->first();
        $this->user = $user;
        $this->mock('message_server', function (MockInterface $mock) {
            $mock->shouldReceive('createMessage')->withAnyArgs()->andReturn([]);
        });
    }

    public function testPutAway()
    {
        $commodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $container = factory(WarehousesStorage::class)->create([
            'commodity_id' => null,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);

        $storageBatch = new BulkWarehousesPutStorageBatch();
        $storageBatch->user_id = $this->user->id;
        $storageBatch->warehouse_id = $container->warehouse_id;
        $storageBatch->source = InventoryLog::CHANGE_METHOD_BULK_WARE_HOUSE_ENTRY;
        $storageBatch->source_id = 123;
        $storageBatch->put_at = Carbon::now();
        $storageBatch->save();

        $warehouseManager = new BulkWarehouseManager();
        $warehouseManager->putAway(
            $commodity->id,
            1,
            1,
            InventoryLog::CHANGE_METHOD_BULK_WARE_HOUSE_ENTRY,
            "",
            now(),
            '123',
            $container->container_id,
            Warehouse::AREA_RACK,
            10000,
            $storageBatch,
            Carbon::now(),
            Warehouse::CONTAINER_AREA_TYPE_DEFAULT
        );

        // 应当更新了 total_mounted_count;
        $this->assertEquals(1, $commodity->warehouseMountedCount(1));
    }


    public function testOutbundByBacklog()
    {
        $snowflake = new Snowflake(config('snowflake.datacenter_id'), config('snowflake.worker_id'));
        $snowflake->setSequenceResolver(new LaravelSequenceResolver(Cache::store('redis')));
        $orderId = $snowflake->id();
        $commodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $container = factory(BulkWarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'maxcount' => 1000,
        ]);
        $batch = factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => factory(BulkStorageBox::class)->create([
                'container_id' => $container,
            ]),
            'mounted_count' => 100,
            'count' => 100,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => $container->container_id,
            'warehouse_id' => 1,
            'put_on_at' => now(),
            'released_at' => null,
        ]);

        $container->take_batch_id = $batch->id;
        $container->take_batch_time = $batch->put_on_at;
        $container->save();
        $commodity->addWarehouseMountedCount(100, 1);
        // 构造 下架方案
        WarehousesStorageCommoditiesBacklog::create([
            'status' => WarehousesStorageCommoditiesBacklog::STATUS_DRAFT,
            'source' => WarehousesStorageCommoditiesBacklog::SOURCE_BULK_COMMODITY_DISCARD,
            'source_id' => $orderId,
            'container_id' => $container->container_id,
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'batch_id' => $batch->id,
            'warehouses_storages_id' => $container->id,
            'count' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'is_location_last_storage' => false,
            'put_on_at' => now(),
            'serial_number' => 1,
        ]);
        $warehouseManager = new WarehouseManager();
        $warehouseManager->outbound(
            $commodity->id,
            1,
            1,
            InventoryLog::CHANGE_METHOD_BULK_COMMODITY_DISCARD,
            $orderId,
            WarehousesStorageCommoditiesBacklog::SOURCE_BULK_COMMODITY_DISCARD,
        );

        // 应当更新了 total_mounted_count;
        $this->assertEquals($commodity->warehouseMountedCount(1), 99);
    }
}
