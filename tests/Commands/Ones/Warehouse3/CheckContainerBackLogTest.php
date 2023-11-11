<?php

namespace Commands\Ones\Warehouse3;

use App\Commodity;
use App\Models\WarehousesStorageCommoditiesBacklog;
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
        ]);
        // 最老批次应该是 batch2 ，应当能检测出来
        $container->take_batch_id = $batch1->id;
        $container->take_batch_time = $batch1->put_on_at;
        $container->save();
        $this->artisan('storage3:check-container-backlog')
            ->assertExitCode(0);
        $logPath = storage_path('logs/check-container-backlog.log');
        $this->assertFileExists($logPath);
        $this->assertStringContainsString($container->id, file_get_contents($logPath));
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
        $this->assertStringContainsString($batch1->id, file_get_contents($logPath));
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
        $this->assertStringContainsString($container->id, file_get_contents($logPath));
    }
}
