<?php

namespace Http\Controllers\Admin\BulkWarehouseEntriesControllerTests;

use App\BulkCommodity;
use App\BulkWarehouseEntry;
use App\BulkWarehouseEntryBox;
use App\BulkWarehouseEntryBoxItem;
use App\BulkWarehouseStorage;
use App\Models\WarehouseEntriesStockTakeBox;
use App\Services\DataType\Scopes\DataTypeScope;
use App\Warehouse;
use App\WarehouseEntriesStocktake;
use App\WarehouseEntriesStocktakeItem;
use App\WarehouseEntry;
use App\WarehousesStorage;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Mockery\MockInterface;
use Tests\TestCase;
use Tests\Traits\SignIn;

/**
 * 大宗上架改为先清点 后上架，这里的测试用例过时了
 * 将会在：tests/Unit/Controllers/Http/Controllers/Admin/ReturnPlanEntriesControllerTest/StockTakeAndPutAway.php
 */
class PutAwayTest extends TestCase
{
    // 重置数据
    use DatabaseTransactions;

    // 方便登陆
    use SignIn;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_SHIPPING',
                    'chinese_name' => 'CHARGE_NAME_SHIPPING',
                    'name' => 'CHARGE_NAME_SHIPPING',
                ],
                [
                    'key' => 'CHARGE_NAME_UNLOADING',
                    'chinese_name' => 'CHARGE_NAME_UNLOADING',
                    'name' => 'CHARGE_NAME_UNLOADING',
                ],
                [
                    'key' => 'CHARGE_NAME_LIVE_UNLOADING',
                    'chinese_name' => 'CHARGE_NAME_LIVE_UNLOADING',
                    'name' => 'CHARGE_NAME_LIVE_UNLOADING',
                ],
                [
                    'key' => 'CHARGE_NAME_UNLOADING_BOXES',
                    'chinese_name' => 'CHARGE_NAME_UNLOADING_BOXES',
                    'name' => 'CHARGE_NAME_UNLOADING_BOXES',
                ],
                [
                    'key' => 'CHARGE_NAME_UNLOADING_SKUS',
                    'chinese_name' => 'CHARGE_NAME_UNLOADING_SKUS',
                    'name' => 'CHARGE_NAME_UNLOADING_SKUS',
                ]
            ]);
        });
        $this->mock('message_server', function (MockInterface $mock) {
            $mock->shouldReceive('createMessage')->withAnyArgs();
            $mock->shouldReceive('getMessage')->withAnyArgs();
            $mock->shouldReceive('getMergedMessage')->withAnyArgs()->andReturn(['data' => [], 'meta' => ['total' => 0]]);
            $mock->shouldReceive('getMergedMessageJsonFilter')->withAnyArgs()->andReturn(['data' => [], 'meta' => ['total' => 0]]);
            $mock->shouldReceive('getMessageList')->withAnyArgs()->andReturn(['data' => [], 'meta' => ['total' => 0]]);
            $mock->shouldReceive('sendGetRequest')->withAnyArgs();
            $mock->shouldReceive('sendPostRequest')->withAnyArgs();
        });
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
        $this->artisan('migrate');
    }

    /**
     * 整理一个转运头程的提交
     * @test
     * @group test-bulk-warehouse-entries-transport-put-away-ordinary
     */
    public function testTransportPutAwayOrdinary()
    {
        $userId = 80000;
        $warehouseId = 1;
        $putAwayUrl = 'admin.bulk-warehouse-entries.do-put-away';
        // 整理相关数据
        // 整理商品数据
        $commodity1 = factory(BulkCommodity::class)->create([
            'user_id' => 80000,
        ]);
        $commodity2 = factory(BulkCommodity::class)->create([
            'user_id' => 80000,
        ]);
        $commodity3 = factory(BulkCommodity::class)->create([
            'user_id' => 80000,
        ]);
        // 整理出来一个转运头程数据
        $entry = factory(BulkWarehouseEntry::class)->create([
            'user_id' => $userId,
            'warehouse_id' => $warehouseId,
            'is_transport' => true,
            'is_truck' => true,
            'state' => 'shipping',
        ]);
        $entry->is_official_shipper = false;
        $entry->entry_type = 'partly';
        $entry->state = 'shipping';
        $entry->arrived_truck_count = 20;
        $entry->save();
        // 整理头程箱子数据
        $entryBox1 = factory(BulkWarehouseEntryBox::class)->create([
            'boxId' => 'box1',
            'entry_id' => $entry->id,
            'state' => 'waiting_check',
        ]);
        $entryBox2 = factory(BulkWarehouseEntryBox::class)->create([
            'boxId' => 'box2',
            'entry_id' => $entry->id,
            'state' => 'waiting_check',
        ]);
        // 整理头程箱子数据， box1: 1,2   box2: 2,3
        factory(BulkWarehouseEntryBoxItem::class)->create([
            'count' => 2,
            'commodity_id' => $commodity1->id,
            'box_id' => $entryBox1->id,
            'mounted_count' => 0,
            'real_count' => 0,
            'put_on_at' => null,
        ]);
        factory(BulkWarehouseEntryBoxItem::class)->create([
            'count' => 2,
            'commodity_id' => $commodity2->id,
            'box_id' => $entryBox1->id,
            'mounted_count' => 0,
            'real_count' => 0,
            'put_on_at' => null,
        ]);
        factory(BulkWarehouseEntryBoxItem::class)->create([
            'count' => 2,
            'commodity_id' => $commodity2->id,
            'box_id' => $entryBox2->id,
            'mounted_count' => 0,
            'real_count' => 0,
            'put_on_at' => null,
        ]);
        factory(BulkWarehouseEntryBoxItem::class)->create([
            'count' => 2,
            'commodity_id' => $commodity3->id,
            'box_id' => $entryBox2->id,
            'mounted_count' => 0,
            'real_count' => 0,
            'put_on_at' => null,
        ]);

        // 在这里整理清点数据
        $stockTake = factory(WarehouseEntriesStocktake::class)->create([
            'status' => WarehouseEntriesStocktake::STATUS_PRINTED,
            'source' => WarehouseEntriesStocktake::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT,
            'source_id' => $entry->id,
            'is_transport' => true,
        ]);
        $stockTake->status = WarehouseEntriesStocktake::STATUS_PRINTED;
        $stockTake->save();
        // 处理清点详情，清点了两个箱子，
        $stockTakeItem1 = factory(WarehouseEntriesStockTakeBox::class)->create([
            'stocktake_id' => $stockTake->id,
            'user_id' => $userId,
            'box_id' => $entryBox1->id,
        ]);
        $stockTakeItem1 = factory(WarehouseEntriesStockTakeBox::class)->create([
            'stocktake_id' => $stockTake->id,
            'user_id' => $userId,
            'box_id' => $entryBox2->id,
        ]);

        // 整理出来一个密集区
        $containerStack = factory(WarehousesStorage::class)->create([
            'storage_area' => Warehouse::AREA_STACK,
            'container_id' => 2001,
            'warehouse_id' => 1,
            'commodity_id' => null,
        ]);

        // 开始进行上架数据整理
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    'box_id' => $entryBox1->id . ',' . $entryBox2->id,
                    'storage_area' => $containerStack->storage_area,
                    'container_id' => $containerStack->container_id,
                    'is_full' => false,
                ],
            ],
        ];

        $response = $this->adminSignIn()->post(route($putAwayUrl), $requestData);
        $content = json_decode($response->content(), true);
        $response->assertOk();
    }

    /**
     * 在这里进行大宗头程非转运入库的一个流程测试
     * @test
     * @group test-bulk-warehouse-entries-put-away-ordinary
     */
    public function testPutAwayOrdinary()
    {
        $userId = 80000;
        $warehouseId = 1;
        $putAwayUrl = 'admin.bulk-warehouse-entries.do-put-away';
        $commodity = factory(BulkCommodity::class)->create([
            'user_id' => $userId,
        ]);
        // 整理出来一个头程数据
        $entry = factory(BulkWarehouseEntry::class)->create([
            'user_id' => $userId,
            'warehouse_id' => $warehouseId,
            'is_transport' => false,
            'is_truck' => false,
        ]);

        // 在这里整理清点数据
        $stockTake = factory(WarehouseEntriesStocktake::class)->create([
            'status' => WarehouseEntriesStocktake::STATUS_PRINTED,
            'source' => WarehouseEntriesStocktake::SOURCE_TYPE_BULK_ENTRIES_NON_TRANSPORT,
            'source_id' => $entry->id,
        ]);
        $stockTake->status = WarehouseEntriesStocktake::STATUS_PRINTED;
        $stockTake->save();
        // 处理清点详情，上架一个流通，一个密集
        $stockTakeItem = factory(WarehouseEntriesStocktakeItem::class)->create([
            'commodity_id' => $commodity->id,
            'count' => 1,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
        ]);

        $containerStack = factory(WarehousesStorage::class)->create([
            'storage_area' => Warehouse::AREA_STACK,
            'container_id' => 2001,
            'warehouse_id' => 1,
            'commodity_id' => null,
        ]);

        // 开始整理头程上架数据
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    'commodity_id' => $commodity->id,
                    'SKU' => $commodity->SKU,
                    'storage_area' => $containerStack->storage_area,
                    'container_id' => $containerStack->container_id,
                    'count' => 1,
                    'maxcount' => '1',
                    'stocktake_item_id' => $stockTakeItem->id,
                ],
            ],
        ];

        $response = $this->adminSignIn()->post(route($putAwayUrl), $requestData);
        $content = json_decode($response->content(), true);
        $response->assertOk();
    }
}
