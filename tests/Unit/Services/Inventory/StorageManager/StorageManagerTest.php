<?php

namespace Tests\Unit\Services\Inventory\StorageManager;

use App\AdminUser;
use App\Commodity;
use App\Exceptions\LogicException;
use App\Models\WarehouseStoragePutawayHoldLog;
use App\Services\Inventory\StorageManager\StorageManager;
use App\Warehouse;
use App\WarehouseEntry;
use App\WarehousesStorage;
use Tests\FeatureTestCase;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;

class StorageManagerTest extends FeatureTestCase
{
    use WithFaker;
    use DatabaseTransactions;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $this->admin = AdminUser::first();
    }
    /**
     * 测试添加排他锁
     */
    public function testAddExclusiveBatchStorageLockSuccess()
    {
        $commodity = factory(Commodity::class)->create();
        $storageManager = new StorageManager();
        foreach (StorageManager::getSourceType() as $type) {
            $container = factory(WarehousesStorage::class)->create([
                'storage_area' => Warehouse::AREA_RACK
            ]);
            $shelvesData = [[
                'commodity_id' => $commodity->id,
                'container_id' => $container->container_id,
                'storage_area' => $container->storage_area,
                'count' => 1
            ]];
            $storageManager->exclusiveBatchStorageLock(
                $type,
                0,
                '',
                $this->admin->id,
                $container->warehouse_id,
                $shelvesData
            );
            $count = WarehouseStoragePutawayHoldLog::where('source_type', $type)->count();
            $this->assertEquals(1, $count);
        }
    }
    /**
     * 测试添加排他锁 - 参数验证失败
     */
    public function testAddExclusiveBatchStorageLockWithNullCountFail()
    {
        $commodity = factory(Commodity::class)->create();
        $storageManager = new StorageManager();
        $container = factory(WarehousesStorage::class)->create([
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK
        ]);
        $shelvesData = [[
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'storage_area' => $container->storage_area,
            'count' => 0
        ]];
        $this->expectExceptionMessage('count 的最小长度为 1 位');
        $storageManager->exclusiveBatchStorageLock(
            StorageManager::SOURCE_TYPE_PUTAWAY,
            0,
            '',
            $this->admin->id,
            $container->warehouse_id,
            $shelvesData
        );
        $count = WarehouseStoragePutawayHoldLog::count();
        $this->assertEquals(1, $count);
    }
    /**
     * 测试添加排他锁 - 除机器人外不能额外加锁
     */
    public function testAddExclusiveBatchStorageLockFail()
    {
        $commodity = factory(Commodity::class)->create();
        $storageManager = new StorageManager();
        $container = factory(WarehousesStorage::class)->create([
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK
        ]);
        WarehouseStoragePutawayHoldLog::create([
            'warehouse_id' => 1,
            'container_id' => $container->container_id,
            'storage_area' => $container->storage_area,
            'commodity_id' => $commodity->id,
            'source_type' => StorageManager::SOURCE_TYPE_ROBOT_PUTAWAY,
            'admin_id' => $this->admin->id,
            'count' => 1,
            'held_at' => now(),
        ]);
        $source = [
            StorageManager::SOURCE_TYPE_PUTAWAY,
            StorageManager::SOURCE_TYPE_RETURN_PLAN,
            StorageManager::SOURCE_TYPE_SCATTER_PUTAWAY,
            StorageManager::SOURCE_TYPE_TO_COMMODITY,
        ];
        foreach ($source as $type) {
            $shelvesData = [[
                'commodity_id' => $commodity->id,
                'container_id' => $container->container_id,
                'storage_area' => $container->storage_area,
                'count' => 1
            ]];
            $this->expectExceptionMessage("有其他操作正在进行上架，请稍后再试");
            $storageManager->exclusiveBatchStorageLock(
                $type,
                0,
                '',
                $this->admin->id,
                $container->warehouse_id,
                $shelvesData
            );
            $count = WarehouseStoragePutawayHoldLog::where('source_type', $type)->count();
            $this->assertEquals(0, $count);
        }
    }
    /**
     * 测试添加排他锁 - 机器人上架储位
     */
    public function testAddExclusiveBatchStorageRobotPutSuccess()
    {
        $commodity = factory(Commodity::class)->create();
        $storageManager = new StorageManager();
        $container = factory(WarehousesStorage::class)->create([
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'maxcount' => 100
        ]);
        $entry = factory(WarehouseEntry::class)->create([
            'warehouse_id' => $commodity->warehouse_id,
            'user_id' => $commodity->user_id,
        ]);
        $lock = WarehouseStoragePutawayHoldLog::create([
            'warehouse_id' => 1,
            'container_id' => $container->container_id,
            'storage_area' => $container->storage_area,
            'commodity_id' => $commodity->id,
            'source_type' => StorageManager::SOURCE_TYPE_ROBOT_PUTAWAY,
            'admin_id' => $this->admin->id,
            'orderable_id' => $entry->id,
            'orderable_type' => WarehouseEntry::class,
            'count' => 10,
            'held_at' => now(),
        ]);
        $shelvesData = [[
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'storage_area' => $container->storage_area,
            'count' => 10
        ]];
        $storageManager->exclusiveBatchStorageLock(
            StorageManager::SOURCE_TYPE_ROBOT_PUTAWAY,
            $entry->id,
            WarehouseEntry::class,
            $this->admin->id,
            $entry->warehouse_id,
            $shelvesData
        );
        $this->assertEquals(20, $lock->refresh()->count);
    }
    /**
     * 测试添加排他锁 - 机器人上架储位空间不足
     */
    public function testAddExclusiveBatchStorageFullFail()
    {
        $commodity = factory(Commodity::class)->create();
        $storageManager = new StorageManager();
        $container = factory(WarehousesStorage::class)->create([
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'maxcount' => 10
        ]);
        $entry = factory(WarehouseEntry::class)->create([
            'warehouse_id' => $commodity->warehouse_id,
            'user_id' => $commodity->user_id,
        ]);
        WarehouseStoragePutawayHoldLog::create([
            'warehouse_id' => 1,
            'container_id' => $container->container_id,
            'storage_area' => $container->storage_area,
            'commodity_id' => $commodity->id,
            'source_type' => StorageManager::SOURCE_TYPE_ROBOT_PUTAWAY,
            'admin_id' => $this->admin->id,
            'orderable_id' => $entry->id,
            'orderable_type' => WarehouseEntry::class,
            'count' => 10,
            'held_at' => now(),
        ]);
        $shelvesData = [[
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'storage_area' => $container->storage_area,
            'count' => 1
        ]];
        $this->expectExceptionMessage("储位剩余空间不足");
        $storageManager->exclusiveBatchStorageLock(
            StorageManager::SOURCE_TYPE_ROBOT_PUTAWAY,
            $entry->id,
            WarehouseEntry::class,
            $this->admin->id,
            $entry->warehouse_id,
            $shelvesData
        );
    }
}
