<?php

namespace Tests\Commands\Ones\CommodityStorageMerge;

use App\BulkWarehouseStorage;
use Database\Seeders\TestingSeeder;
use Tests\FeatureTestCase;

class BulkWarehouseStorageAddNumberContainerIdCommandTest extends FeatureTestCase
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
    // public function testAddLetterContainerIdSuccess()
    // {
    //     // 初始化大宗储位
    //     $this->artisan('manuals:init:warehouse --warehouseid=1 --step=4 --save=1')->assertSuccessful();
    //     $this->artisan('manuals:init:warehouse --warehouseid=1 --step=5 --save=1')->assertSuccessful();
    //     $this->artisan('manuals:init:warehouse --warehouseid=1 --step=6 --save=1')->assertSuccessful();
    //     $this->artisan('manuals:init:warehouse --warehouseid=1 --step=7 --save=1')->assertSuccessful();
    //     $this->assertNotEquals(0, BulkWarehouseStorage::query()->count());

    //     // 清空大宗储位的 letter_container_id
    //     $this->artisan('ones:bulk-warehouse-storage-add-number-containerId --rollback=1')->assertSuccessful();

    //     // 添加字母编号
    //     $this->artisan('ones:bulk-warehouse-storage-add-number-containerId')->assertSuccessful();
    //     $this->assertEquals(0, BulkWarehouseStorage::query()->whereNull('letter_container_id')->count());

    //     // 回滚字母编号
    //     $this->artisan('ones:bulk-warehouse-storage-add-number-containerId --rollback=1')->assertSuccessful();
    //     $this->assertNotEquals(0, BulkWarehouseStorage::query()->whereNull('letter_container_id')->count());
    // }
}
