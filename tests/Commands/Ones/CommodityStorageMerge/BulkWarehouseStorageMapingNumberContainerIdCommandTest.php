<?php

namespace Tests\Commands\Ones\CommodityStorageMerge;

use App\BulkWarehouseStorage;
use Database\Seeders\TestingSeeder;
use Tests\FeatureTestCase;

class BulkWarehouseStorageMapingNumberContainerIdCommandTest extends FeatureTestCase
{
    // public function setUp(): void
    // {
    //     parent::setUp();
    //     $this->artisan('migrate');
    //     $this->seed(TestingSeeder::class);
    // }

    /**
     * 一次性脚本，废弃该测试
     * 给管理员添加权限 - 成功
     * @test
     * @group feature/commands
     */
    // public function testMapingLetterContainerIdSuccess()
    // {
    //     // 初始化大宗储位
    //     $this->artisan('manuals:init:warehouse --warehouseid=1 --step=4 --save=1')->assertSuccessful();
    //     $this->artisan('manuals:init:warehouse --warehouseid=1 --step=5 --save=1')->assertSuccessful();
    //     $this->artisan('manuals:init:warehouse --warehouseid=1 --step=6 --save=1')->assertSuccessful();
    //     $this->artisan('manuals:init:warehouse --warehouseid=1 --step=7 --save=1')->assertSuccessful();
    //     $this->assertNotEquals(0, BulkWarehouseStorage::query()->count());

    //     // 先对调（因为大宗储位初始化脚本，已经改成初始化为数字编号了）
    //     $this->artisan('ones:bulk-warehouse-storage-maping-number-containerId')->assertSuccessful();

    //     // 再清空
    //     $this->artisan('ones:bulk-warehouse-storage-add-number-containerId --rollback=1')->assertSuccessful();

    //     // 查询第一个储位
    //     $bulkWarehouseStorage = BulkWarehouseStorage::query()->latest()->first();
    //     $containerId = $bulkWarehouseStorage->container_id;

    //     // 添加字母编号
    //     $this->artisan('ones:bulk-warehouse-storage-add-number-containerId')->assertSuccessful();
    //     $this->assertEquals(0, BulkWarehouseStorage::query()->whereNull('letter_container_id')->count());

    //     // 对调之前应该能查到
    //     $this->assertEquals(1, BulkWarehouseStorage::query()->where('container_id', $containerId)->count());

    //     // 执行对调
    //     $this->artisan('ones:bulk-warehouse-storage-maping-number-containerId')->assertSuccessful();

    //     // 对调以后应该查不到了
    //     $this->assertEquals(0, BulkWarehouseStorage::query()->where('container_id', $containerId)->count());

    //     // 回滚对调
    //     $this->artisan('ones:bulk-warehouse-storage-maping-number-containerId')->assertSuccessful();

    //     // 回滚对调以后又能查到了
    //     $this->assertEquals(1, BulkWarehouseStorage::query()->where('container_id', $containerId)->count());
    // }
}
