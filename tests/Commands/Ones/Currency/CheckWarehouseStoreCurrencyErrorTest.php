<?php

namespace Ones\Currency;

use App\BulkStorageHistory;
use App\BulkWarehousesPutCommodityBatch;
use App\BulkWarehousesPutStorageBatch;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\Warehouse;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\Traits\SignIn;

class CheckWarehouseStoreCurrencyErrorTest extends \Tests\TestCase
{
    // 回滚测试数据
    use DatabaseTransactions;

    // 方便生成fake数据
    use WithFaker;

    // 方便登录
    use SignIn;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
    }

    /**
     * @test
     * @group test-check-warehouse-store-currency-ok
     * @return void
     */
    public function testCheckWarehouseStoreCurrency()
    {
        $warehouse = factory(Warehouse::class)->create([
            'currency' => Warehouse::CURRENCY_CAD,
        ]);

        // 构造小包储位，并且故意设置错误的币种
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);

        $storage = factory(WarehousesStorage::class)->create([
            'warehouse_id' => $warehouse->id,
            'commodity_id' => $commodity->id,
            'storage_area' => Warehouse::AREA_RACK,
        ]);

        $warehouseStorageCommodity = factory(WarehousesStorageCommodity::class)->create([
            'container_id' => $storage->container_id,
            'warehouse_id' => $warehouse->id,
            'commodity_id' => $commodity->id,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $warehouseStorageCommodity->currency = Warehouse::CURRENCY_USD;
        $warehouseStorageCommodity->save();

        // 构造大宗储位，并且故意设置错误币种
        $storage = factory(BulkWarehousesPutStorageBatch::class)->create([
            'warehouse_id' => $warehouse->id,
            'user_id' => 80000,
        ]);

        $bulkWarehousePutCommodityBatch = factory(BulkWarehousesPutCommodityBatch::class)->create([
            'parent_batch_id' => $storage->id,
            'commodity_id' => $commodity->id,
        ]);
        $bulkWarehousePutCommodityBatch->currency = Warehouse::CURRENCY_USD;
        $bulkWarehousePutCommodityBatch->save();

        //构造大宗转运储位，并且故意设置错误币种
        $storage = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => $warehouse->id,
            'user_id' => 80000,
        ]);

        $bulkStorageHistory = factory(BulkStorageHistory::class)->create([
            'container_id' => $storage->id,
            'user_id' => 80000,
        ]);
        $bulkStorageHistory->currency = Warehouse::CURRENCY_USD;
        $bulkStorageHistory->save();

        $this->artisan('ones:check-warehouse-store-currency-error');

        // 验证修复情况，看是否修复为仓库一样的币种
        $warehouseStorageCommodity->refresh();
        $this->assertEquals(Warehouse::CURRENCY_CAD, $warehouseStorageCommodity->currency);

        $bulkWarehousePutCommodityBatch->refresh();
        $this->assertEquals(Warehouse::CURRENCY_CAD, $bulkWarehousePutCommodityBatch->currency);

        $bulkStorageHistory->refresh();
        $this->assertEquals(Warehouse::CURRENCY_CAD, $bulkStorageHistory->currency);
    }
}
