<?php

namespace Tests\Commands\Manuals\Check;

use App\BulkWarehouseInventoryLog;
use App\InventoryLog;
use App\User;
use App\WarehouseInventoryLog;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

class InventoryCheckTest extends FeatureTestCase
{
    use DatabaseTransactions;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $user = User::query()->first();
        $user->balance = 100;
        $user->credit = 100;
        $user->save();
        $this->user = $user;
        $this->mockUserPanel($user->getAttributes());
        $this->user = $user;
    }

    /**
     * 测试正常情况
     * @test
     * @return void
     */
    public function testHandle(): void
    {
        $commonData = [
            'commodity_id' => 1,
            'warehouse_id' => 1,
            'created_at' => now()->subDay(),
        ];
        // 构建三条小包出入库日志，其中1、2 条连续，2、3 条不连续
        $commodityLog1 = factory(WarehouseInventoryLog::class)->create(array_merge($commonData, [
            'change_method' => InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
            'before_quantity' => 0,
            'add_quantity' => 1,
            'deduce_quantity' => 0,
            'after_quantity' => 1,
            'event' => InventoryLog::EVENT_COMMODITY_STORAGE_CHANGE,
        ]));
        $commodityLog2 = factory(WarehouseInventoryLog::class)->create(array_merge($commonData, [
            'change_method' => InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
            'before_quantity' => 1,
            'add_quantity' => 2,
            'deduce_quantity' => 0,
            'after_quantity' => 3,
            'event' => InventoryLog::EVENT_COMMODITY_STORAGE_CHANGE,
        ]));
        $commodityLog3 = factory(WarehouseInventoryLog::class)->create(array_merge($commonData, [
            'change_method' => InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
            'before_quantity' => 100,
            'add_quantity' => 200,
            'deduce_quantity' => 0,
            'after_quantity' => 300,
            'event' => InventoryLog::EVENT_COMMODITY_STORAGE_CHANGE,
        ]));

        $bulkLog1 = factory(BulkWarehouseInventoryLog::class)->create(array_merge($commonData, [
            'change_method' => InventoryLog::CHANGE_METHOD_BULK_RETURN_ERROR_MATCHED,
            'before_quantity' => 0,
            'add_quantity' => 1,
            'deduce_quantity' => 0,
            'after_quantity' => 1,
            'event' => InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE,
        ]));

        $bulkLog2 = factory(BulkWarehouseInventoryLog::class)->create(array_merge($commonData, [
            'change_method' => InventoryLog::CHANGE_METHOD_BULK_RETURN_ERROR_MATCHED,
            'before_quantity' => 1,
            'add_quantity' => 10,
            'deduce_quantity' => 0,
            'after_quantity' => 11,
            'event' => InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE,
        ]));

        $bulkLog3 = factory(BulkWarehouseInventoryLog::class)->create(array_merge($commonData, [
            'change_method' => InventoryLog::CHANGE_METHOD_BULK_RETURN_ERROR_MATCHED,
            'before_quantity' => 200,
            'add_quantity' => 10,
            'deduce_quantity' => 0,
            'after_quantity' => 210,
            'event' => InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE,
        ]));

        $this->artisan("inventory:check-1")
            ->assertExitCode(0);
        // 断言日志 inventory-check-1 中，能看到小包和大宗的 $log3
        $logPath = storage_path('logs/inventory-check-1.log');
        $this->assertFileExists($logPath);
        $logContent = file_get_contents($logPath);
        $this->assertStringContainsString($commodityLog3->id, $logContent);

        $this->assertStringContainsString($bulkLog3->id, $logContent);

        // 断言会发飞书消息，因为测试环境会把消息保存到 debug 日志，从中判断：
        $debugPath = storage_path('logs/debug.log');
        $this->assertFileExists($debugPath);
        $debugContent = file_get_contents($debugPath);
        $this->assertStringContainsString("大宗出入库日志，共：3 条, 其中不连续：1 条", $debugContent);
        $this->assertStringContainsString("小包出入库日志，共：3 条, 其中不连续：1 条", $debugContent);
    }
}
