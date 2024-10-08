<?php

namespace Tests\Commands\Manuals\Check;

use App\BulkCommodity;
use App\BulkWarehouseInventoryLog;
use App\Commodity;
use App\InventoryLog;
use App\StorageBox;
use App\User;
use App\Warehouse;
use App\WarehouseInventoryLog;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

class InventoryCheck2Test extends FeatureTestCase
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
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        // 构建前天一条出入库日志，和昨天一条出入库日志
        $commodityLog1 = factory(WarehouseInventoryLog::class)->create(array_merge($commonData, [
            'change_method' => InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
            'before_quantity' => 0,
            'add_quantity' => 1,
            'deduce_quantity' => 0,
            'after_quantity' => 1,
            'created_at' => now()->subDays(2)->toDateTimeString(),
            'commodity_id' => $commodity->id,
            'event' => InventoryLog::EVENT_COMMODITY_STORAGE_CHANGE,
        ]));
        $commodityLog2 = factory(WarehouseInventoryLog::class)->create(array_merge($commonData, [
            'change_method' => InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
            'before_quantity' => 1,
            'add_quantity' => 2,
            'deduce_quantity' => 0,
            'after_quantity' => 5, // 设置错误的after_quantity 数量，使其和当前库存对应不上，应当能检测出来
            'created_at' => now()->subDay()->toDateTimeString(),
            'commodity_id' => $commodity->id,
            'event' => InventoryLog::EVENT_COMMODITY_STORAGE_CHANGE,
        ]));
        // 设置当前的库存，不为 3
        $storage = factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $box = factory(StorageBox::class)->create([
            'container_id' => $storage->id,
        ]);
        factory(WarehousesStorageCommodity::class)->create([
            'count' => 3,
            'mounted_count' => 3,
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $storage->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'box_id' => $box->id,
        ]);

        // 大宗，只构建一条出入库记录，那么这一天之前的为0，最新库存也为0，也能检验出库存对应不上
        $bulkLog1 = factory(BulkWarehouseInventoryLog::class)->create(array_merge($commonData, [
            'change_method' => InventoryLog::CHANGE_METHOD_BULK_RETURN_ERROR_MATCHED,
            'before_quantity' => 0,
            'add_quantity' => 1,
            'deduce_quantity' => 0,
            'after_quantity' => 1,
            'created_at' => now()->subDay()->toDateTimeString(),
            'commodity_id' => $bulkCommodity->id,
            'event' => InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE,
        ]));

        $this->artisan("inventory:check-2")
            ->assertExitCode(0);
        $logPath = storage_path('logs/inventory-check-2.log');
        $this->assertFileExists($logPath);
        $logContent = file_get_contents($logPath);
        $this->assertStringContainsString($commodity->id, $logContent);
        $this->assertStringContainsString($bulkCommodity->id, $logContent);

        // 断言会发飞书消息，因为测试环境会把消息保存到 debug 日志，从中判断：
        $debugPath = storage_path('logs/debug.log');
        $this->assertFileExists($debugPath);
        $debugContent = file_get_contents($debugPath);
        $this->assertStringContainsString("小包商品，共：1 个商品库存变化, 其中当前库存与变动不匹配：1 条", $debugContent);
        $this->assertStringContainsString("大宗商品，共：1 个商品库存变化, 其中当前库存与变动不匹配：1 条", $debugContent);
    }
}
