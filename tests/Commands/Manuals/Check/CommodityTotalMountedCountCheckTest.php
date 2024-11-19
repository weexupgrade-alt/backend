<?php

namespace Commands\Manuals\Check;

use App\BulkWarehouseInventoryLog;
use App\Commodity;
use App\InventoryLog;
use App\WarehouseStorageBox;
use App\User;
use App\Warehouse;
use App\WarehouseInventoryLog;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;

class CommodityTotalMountedCountCheckTest extends FeatureTestCase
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

    public function testHandle(): void
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $container = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $random = random_int(1, 100);
        factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 100,
            'mounted_count' => $random,
            'user_id' => $this->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'box_id' => factory(WarehouseStorageBox::class)->create([
                'container_id' => $container->id
            ])
        ]);
        $commodityWarehouse = $commodity->commodityWarehouse(1);
        $commodityWarehouse->total_mounted_count = $random;
        $commodityWarehouse->save();

         $this->artisan('sys:check-commodity-total-mounted-count');

         // 正常情况，检查日志，应该看不到错误日志
        $logPath = storage_path('logs/check_total_mounted_count.log');
        // 可能日志不存在, 也可能文件存在但是内容为空
        if (file_exists($logPath)) {
            $this->assertStringNotContainsString($commodity->id, file_get_contents($logPath));
        }

        // 异常情况，修改 total_mounted_count，再次检查
        $commodityWarehouse->total_mounted_count = $random + 1;
        $commodityWarehouse->save();
        $this->artisan('sys:check-commodity-total-mounted-count');
        $log = file_get_contents($logPath);
        $this->assertStringContainsString($commodity->id, $log);
    }
}
