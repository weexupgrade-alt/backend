<?php

namespace Tests\Commands\Ones\BulkWarehouse3;

use App\User;
use Database\Seeders\TestingSeeder;
use Tests\FeatureTestCase;

// 一次性脚本、废弃
// class UpdateRelationTableAfterExpandBulkWarehouseStorageCommandTest extends FeatureTestCase
// {
//     private $user = null;

//     public function setUp(): void
//     {
//         parent::setUp();
//         $this->artisan('migrate');
//         $this->seed(TestingSeeder::class);
//         $this->mockUserPanel([]);
//         $user = User::query()->first();
//         $this->user = $user;
//     }

//     /**
//      * 展开包含多个 SKU 的大宗储位后更新关联数据表 - 成功
//      * @test
//      * @group feature/commands
//      */
//     public function testUpdateAfterExpandSuccess()
//     {
//         for ($i = 0; $i < 10; $i++) {
//             ExpandBulkWarehouseStorageTest::crateContainerHasMuiltSkus($this->user->id);
//         }

//         // 执行展开脚本
//         $this->artisan('ones:bulkWarehouse3:expand-non-transport-bulk-warehouse-storage')->assertSuccessful();

//         // 执行更新关联数据表的脚本
//         $this->artisan('ones:bulkWarehouse3:update-relation-table-after-expand-bulk-warehouse-storage')->assertSuccessful();

//         // 测试回滚
//         $this->artisan('ones:bulkWarehouse3:update-relation-table-after-expand-bulk-warehouse-storage --rollback=1')->assertSuccessful();
//     }
// }
