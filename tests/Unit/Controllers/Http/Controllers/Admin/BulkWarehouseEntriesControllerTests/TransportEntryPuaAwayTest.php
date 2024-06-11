<?php

namespace Tests\Unit\Controllers\Http\Controllers\Admin\BulkWarehouseEntriesControllerTests;

use App\BulkCommodity;
use App\BulkStorageBox;
use App\BulkWarehouseEntry;
use App\BulkWarehousesPutStorageBatch;
use App\Commodity;
use App\InventoryLog;
use App\StorageBox;
use App\Warehouse;
use App\WarehouseCommoditiesArea;
use App\WarehouseEntriesStocktake;
use App\WarehouseEntriesStocktakeItem;
use App\WarehouseEntry;
use App\WarehouseInventoryLog;
use App\WarehousesPutStorageBatch;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;

/**
 * 大宗非转运头程：上架测试
 */
class TransportEntryPuaAwayTest extends FeatureTestCase
{
    // 重置数据
    use DatabaseTransactions;

    // 方便登陆
    use SignIn;

    public $commodity1;

    public function setUp(): void
    {
        parent::setUp();
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_SHIPPING',
                    'chinese_name' => 'CHARGE_NAME_SHIPPING',
                    'name' => 'CHARGE_NAME_SHIPPING',
                ]
            ]);
        });
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
        $this->artisan('migrate');
        $this->seed(TestingSeeder::class);
        $this->commodity1 = factory(BulkCommodity::class)->create();
    }

    /**
     * 整理一下清点数据
     */
    public function arrangeStockTakeData()
    {
        $stockTake = factory(WarehouseEntriesStocktake::class)->create([
            'status' => WarehouseEntriesStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = WarehouseEntriesStocktake::STATUS_PRINTED;
        $stockTake->save();

        $item = factory(WarehouseEntriesStocktakeItem::class)->create([
            'commodity_id' => $this->commodity1,
            'count' => 20,
            'stocktake_id' => $stockTake->id,
        ]);

        return [$stockTake->id, $item->id];
    }

    /**
     * 走清点上架， 查看基本验证的情况
     * @group test-bulk-warehouse-entry-first-put-away-validate
     */
    public function testFirstPutAwayValidate()
    {

    }

    /**
     * 商品首次上架， 发货区域不存在，直接上架密集区，且会设置发货区域为密集区
     * @test
     * @group test-bulk-warehouse_entry-first-put-away-stack-test
     */
    public function testFirstPutAwayStack()
    {

    }

    //转运首次上架只能上到密集区
    public function testFirstPutAway()
    {

    }

    //转运非首次上架后续只能上到密集区，和对之前未放满的储位进行上架
    public function testWarehouseEntryItemRealCount1Ok()
    {

    }

    //转运只能上架到有转运标识未满的储位上和全部空储位上

    //转运上架只能一个储位放满后才能放到下一个储位上

    //转运上架不能上到历史储位，只能是储位编号是小于10W
}
