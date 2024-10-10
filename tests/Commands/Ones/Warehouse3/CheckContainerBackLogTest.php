<?php

namespace Tests\Commands\Ones\Warehouse3;

use App\BulkCommodity;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\StorageBox;
use App\User;
use App\Warehouse;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;

class CheckContainerBackLogTest extends FeatureTestCase
{
    // 重置数据
    use DatabaseTransactions;

    // 方便登陆
    use SignIn;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $user = User::query()->first();
        $this->user = $user;
    }

    public function testHandle()
    {
        $this->artisan('storage3:check-container-backlog')
            ->assertExitCode(0);
    }

    /**
     * 当最老批次不对时，应当能检测出来
     */
    public function testCheckStorageWithWrongTakeBatchId()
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
        $batch2 = factory(WarehousesStorageCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'put_on_at' => now()->subDay(1),
            'box_id' => $box->id,
        ]);
        // 最老批次应该是 batch1 ，应当能检测出来
        $container->take_batch_id = $batch1->id;
        $container->take_batch_time = $batch1->put_on_at;
        $container->save();
        $this->artisan('storage3:check-container-backlog')
            ->assertExitCode(0);
        $logPath = storage_path('logs/check-container-backlog.log');
        $this->assertFileExists($logPath);
        $this->assertStringContainsString("储位： {$container->id}  {$container->container_id} ；最老批次应该为：{$batch2->id}", file_get_contents($logPath));
    }

    /**
     * 大宗储位：当最老批次不对时，应当能检测出来
     */
    public function testCheckBulkStorageWithWrongTakeBatchId()
    {
        $bulk = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $container = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => BulkWarehouseStorage::TYPE_BOX,
            'user_id' => $this->user->id,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $bulk->id,
            'container_id' => $this->faker->randomNumber(),
            'maxcount' => 1000,
            'is_transport' => false,
        ]);

        $batch1 = factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulk->id,
            'box_id' => factory(BulkStorageBox::class)->create([
                'container_id' => $container,
            ]),
            'mounted_count' => 100,
            'count' => 100,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => $container->container_id,
            'released_at' => null,
            'warehouse_id' => 1,
            'put_on_at' => now(),
        ]);
        $batch2 = factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulk->id,
            'box_id' => factory(BulkStorageBox::class)->create([
                'container_id' => $container,
            ]),
            'mounted_count' => 100,
            'count' => 100,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => $container->container_id,
            'released_at' => null,
            'warehouse_id' => 1,
            'put_on_at' => now()->subDay(1),
        ]);

        // 最老批次应该是 batch2 ，应当能检测出来
        $container->take_batch_id = $batch1->id;
        $container->take_batch_time = $batch1->put_on_at;
        $container->save();
        $this->artisan('storage3:check-container-backlog')
            ->assertExitCode(0);
        $logPath = storage_path('logs/check-container-backlog.log');
        $this->assertFileExists($logPath);
        $this->assertStringContainsString("储位： {$container->id}  {$container->container_id} ；最老批次应该为：{$batch2->id}", file_get_contents($logPath));
    }


    /**
     * 锁定数量超过库存数量，应当能检测出来
     */
    public function testCheckStorageWithWrongLockCount()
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
        $container->take_batch_id = $batch1->id;
        $container->take_batch_time = $batch1->put_on_at;
        $container->save();

        // 锁定数量超过库存数量，应当能检测出来
        factory(WarehousesStorageCommoditiesBacklog::class)->create([
            'source_id' => 1,
            'source' => WarehousesStorageCommoditiesBacklog::SOURCE_ORDER,
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'count' => 200,
            'container_id' => $container->container_id,
            'batch_id' => $batch1->id,
            'warehouses_storages_id' => $container->id,
            'is_location_last_storage' => false,
            'put_on_at' => now(),
            'serial_number' => 1,
        ]);

        $this->artisan('storage3:check-container-backlog')
            ->assertExitCode(0);
        $logPath = storage_path('logs/check-container-backlog.log');
        $this->assertFileExists($logPath);
        $this->assertStringContainsString("储位： {$container->id}  {$container->container_id} 的批次 {$batch1->id}, 锁定数量：200 , 超过批次数量", file_get_contents($logPath));
    }

    /**
     * 大宗：锁定数量超过库存数量，应当能检测出来
     */
    public function testCheckBulkStorageWithWrongLockCount()
    {
        $bulk = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $container = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => BulkWarehouseStorage::TYPE_BOX,
            'user_id' => $this->user->id,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $bulk->id,
            'container_id' => $this->faker->randomNumber(),
            'maxcount' => 1000,
            'is_transport' => false,
        ]);

        $batch1 = factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulk->id,
            'box_id' => factory(BulkStorageBox::class)->create([
                'container_id' => $container,
            ]),
            'mounted_count' => 100,
            'count' => 100,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => $container->container_id,
            'released_at' => null,
            'warehouse_id' => 1,
            'put_on_at' => now(),
        ]);

        $container->take_batch_id = $batch1->id;
        $container->take_batch_time = $batch1->put_on_at;
        $container->save();

        // 锁定数量超过库存数量，应当能检测出来
        factory(WarehousesStorageCommoditiesBacklog::class)->create([
            'source_id' => 1,
            'source' => WarehousesStorageCommoditiesBacklog::SOURCE_BULK_NON_TRANSPORT_ORDER,
            'commodity_id' => $bulk->id,
            'warehouse_id' => 1,
            'count' => 200,
            'container_id' => $container->container_id,
            'batch_id' => $batch1->id,
            'warehouses_storages_id' => $container->id,
            'is_location_last_storage' => false,
            'put_on_at' => now(),
            'serial_number' => 1,
        ]);

        $this->artisan('storage3:check-container-backlog')
            ->assertExitCode(0);
        $logPath = storage_path('logs/check-container-backlog.log');
        $this->assertFileExists($logPath);
        $this->assertStringContainsString("储位： {$container->id}  {$container->container_id} 的批次 {$batch1->id}, 锁定数量：200 , 超过批次数量", file_get_contents($logPath));
    }


    /**
     * 如果储位的最老批次为null了，但锁定数量 不等于 库存数量，应当能检测出来
     */
    public function testCheckStorageWithWrongContainerTakeBatchId()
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
        $container->take_batch_id = null;
        $container->take_batch_time = null;
        $container->save();

        // 储位最老批次为 null 了，但是锁定数量不等于库存数量，应当能检测出来
        factory(WarehousesStorageCommoditiesBacklog::class)->create([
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

        $this->artisan('storage3:check-container-backlog')
            ->assertExitCode(0);
        $logPath = storage_path('logs/check-container-backlog.log');
        $this->assertFileExists($logPath);
        $this->assertStringContainsString("储位：{$container->id} {$container->container_id} 最老批次为 null，但当前锁定数量：50 库存数量：100", file_get_contents($logPath));
    }

    /**
     * 大宗：如果储位的最老批次为null了，但锁定数量 不等于 库存数量，应当能检测出来
     */
    public function testCheckBulkStorageWithWrongContainerTakeBatchId()
    {
        $bulk = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $container = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => BulkWarehouseStorage::TYPE_BOX,
            'user_id' => $this->user->id,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $bulk->id,
            'container_id' => $this->faker->randomNumber(),
            'maxcount' => 1000,
            'is_transport' => false,
        ]);
        $batch1 = factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulk->id,
            'box_id' => factory(BulkStorageBox::class)->create([
                'container_id' => $container,
            ]),
            'mounted_count' => 100,
            'count' => 100,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => $container->container_id,
            'released_at' => null,
            'warehouse_id' => 1,
            'put_on_at' => now(),
        ]);

        $container->take_batch_id = null;
        $container->take_batch_time = null;
        $container->save();

        // 储位最老批次为 null 了，但是锁定数量不等于库存数量，应当能检测出来
        factory(WarehousesStorageCommoditiesBacklog::class)->create([
            'source_id' => 1,
            'source' => WarehousesStorageCommoditiesBacklog::SOURCE_BULK_NON_TRANSPORT_ORDER,
            'commodity_id' => $bulk->id,
            'warehouse_id' => 1,
            'count' => 50,
            'container_id' => $container->container_id,
            'batch_id' => $batch1->id,
            'warehouses_storages_id' => $container->id,
            'is_location_last_storage' => false,
            'put_on_at' => now(),
            'serial_number' => 1,
        ]);

        $this->artisan('storage3:check-container-backlog')
            ->assertExitCode(0);
        $logPath = storage_path('logs/check-container-backlog.log');
        $this->assertFileExists($logPath);
        $this->assertStringContainsString("储位：{$container->id} {$container->container_id} 最老批次为 null，但当前锁定数量：50 库存数量：100", file_get_contents($logPath));
    }
}
