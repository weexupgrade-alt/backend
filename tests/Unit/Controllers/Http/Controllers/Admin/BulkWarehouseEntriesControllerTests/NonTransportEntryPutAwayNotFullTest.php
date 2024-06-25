<?php

namespace Tests\Unit\Controllers\Http\Controllers\Admin\BulkWarehouseEntriesControllerTests;

use App\BulkCommodity;
use App\BulkStorageBoxItem;
use App\BulkWarehouseEntry;
use App\BulkWarehouseStorage;
use App\Services\DataType\Scopes\DataTypeScope;
use App\Warehouse;
use App\WarehouseCommoditiesArea;
use App\WarehouseEntriesStocktake;
use App\WarehouseEntriesStocktakeItem;
use App\WarehousesStorage;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;

/**
 * 大宗非转运头程：上架测试
 */
class NonTransportEntryPutAwayNotFullTest extends FeatureTestCase
{
    // 重置数据
    use DatabaseTransactions;

    // 方便登陆
    use SignIn;


    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
        });
        $this->mockMessageServer();
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
        $this->artisan('migrate');
    }

    /**
     * 测试一下，一个商品先上架一次，然后第二次上架两个储位，查看第二个储位的上架数量是否会收到第一个储位的牵连
     * @test
     * @group test-bulk-put-away-one-commodity-two-put
     */
    public function testPutAwayOneComodityTwoPut()
    {
        $url = route('admin.bulk-warehouse-entries.do-put-away');
        $commodity1 = factory(BulkCommodity::class)->create();
        // 整理第一次上架数据
        $stockTake = factory(WarehouseEntriesStocktake::class)->create([
            'status' => WarehouseEntriesStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = WarehouseEntriesStocktake::STATUS_PRINTED;
        $stockTake->save();
        $item1 = factory(WarehouseEntriesStocktakeItem::class)->create([
            'commodity_id' => $commodity1->id,
            'count' => 20,
            'stocktake_id' => $stockTake->id,
        ]);
        $entry = factory(BulkWarehouseEntry::class)->create([
            'warehouse_id' => 1,
            'user_id' => 80000,
            'is_transport' => false,
            'is_truck' => false,
        ]);
        // 查找一个储位
        $storageRack = WarehousesStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->first();

        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    'commodity_id' => $commodity1->id,
                    'SKU' => $commodity1->SKU,
                    'storage_area' => $storageRack->storage_area,
                    'container_id' => $storageRack->container_id,
                    'count' => 20,
                    'maxcount' => '100',
                    'stocktake_item_id' => $item1->id
                ],
            ]
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();

        // 查看储位情况
        $storageRack = BulkWarehouseStorage::query()->withoutGlobalScope(DataTypeScope::class)->find($storageRack->id);
        $this->assertEquals(20, $storageRack->total_mounted_count);

        // --------------------- 开始第二次上架
        $stockTake = factory(WarehouseEntriesStocktake::class)->create([
            'status' => WarehouseEntriesStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = WarehouseEntriesStocktake::STATUS_PRINTED;
        $stockTake->save();
        $item1 = factory(WarehouseEntriesStocktakeItem::class)->create([
            'commodity_id' => $commodity1->id,
            'count' => 100,
            'stocktake_id' => $stockTake->id,
        ]);
        $entry = factory(BulkWarehouseEntry::class)->create([
            'warehouse_id' => 1,
            'user_id' => 80000,
            'is_transport' => false,
            'is_truck' => false,
        ]);
        // 查找一个 密集区储位
        $storageStack = WarehousesStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->first();

        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                // 上架一个流通区，在上架一个密集区
                [
                    'commodity_id' => $commodity1->id,
                    'SKU' => $commodity1->SKU,
                    'storage_area' => $storageRack->storage_area,
                    'container_id' => $storageRack->container_id,
                    'count' => 80,
                    'maxcount' => '100',
                    'stocktake_item_id' => $item1->id
                ],
                [
                    'commodity_id' => $commodity1->id,
                    'SKU' => $commodity1->SKU,
                    'storage_area' => $storageStack->storage_area,
                    'container_id' => $storageStack->container_id,
                    'count' => 20,
                    'maxcount' => '20',
                    'stocktake_item_id' => $item1->id
                ],
            ]
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();

        $storageStack = BulkWarehouseStorage::query()->withoutGlobalScope(DataTypeScope::class)->find($storageStack->id);
        $storageRack = BulkWarehouseStorage::query()->withoutGlobalScope(DataTypeScope::class)->find($storageRack->id);
        $this->assertEquals(20, $storageStack->total_mounted_count);
        $this->assertEquals(100, $storageRack->total_mounted_count);
    }

    /**
     * //当前只能上架到小包储位，不能上架到大于10W储位编号的的历史储位上
     * @group NonTransportEntryPutAwayNotFullTest-testNoPutHistoryStorage
     */
    public function testNoPutHistoryStorage()
    {
        $commodity1 = factory(BulkCommodity::class)->create();
        $stockTake = factory(WarehouseEntriesStocktake::class)->create([
            'status' => WarehouseEntriesStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = WarehouseEntriesStocktake::STATUS_PRINTED;
        $stockTake->save();
        $item = factory(WarehouseEntriesStocktakeItem::class)->create([
            'commodity_id' => $commodity1->id,
            'count' => 30,
            'stocktake_id' => $stockTake->id,
        ]);
        // 整理测试数据
        $entry = factory(BulkWarehouseEntry::class)->create([
            'warehouse_id' => 1,
            'is_transport' => false,
            'is_truck' => false,
        ]);
        // 拿一个流通区，一个密集区出来
        $storageRack = WarehousesStorage::query()
            ->whereNull('commodity_id')
            ->where([
                'warehouse_id' => 1,
                'storage_area' => Warehouse::AREA_RACK,
            ])
            ->first();

        $storageStack = factory(WarehousesStorage::class)->create([
            'commodity_id' => null,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK,
            'allow_type' => 'outbound',
            'data_type' => null,
        ]);

        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    'commodity_id' => $commodity1->id,
                    'SKU' => $commodity1->SKU,
                    'storage_area' => Warehouse::AREA_STACK,
                    'container_id' => $storageStack->container_id,
                    'count' => 30,
                    'maxcount' => '30',
                    'stocktake_item_id' => $item->id,
                ],
                /*[
                    'commodity_id' => $commodity1->id,
                    'SKU' => $commodity1->SKU,
                    'storage_area' => Warehouse::AREA_RACK,
                    'container_id' => $storageRack->container_id,
                    'count' => 20,
                    'maxcount' => '20',
                    'stocktake_item_id' => $item->id,
                ],*/
            ],
        ];
        $url = route('admin.bulk-warehouse-entries.do-put-away');
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertStatus(422);
        $content = json_decode($response->content(), true);
        $this->assertStringContainsString($content['message'], '系统中未查找到需要上架的储位');
    }


    /**
     * //非转运当前只能上架到非转运的储位上，也就是is_transport=false。全新储位或is_transport=false的储位
     * @group NonTransportEntryPutAwayNotFullTest-testPutFirstIsTransportFalseStorage
     */
    public function testPutFirstIsTransportFalseStorage()
    {
        $commodity1 = factory(BulkCommodity::class)->create();
        $stockTake = factory(WarehouseEntriesStocktake::class)->create([
            'status' => WarehouseEntriesStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = WarehouseEntriesStocktake::STATUS_PRINTED;
        $stockTake->save();
        $item = factory(WarehouseEntriesStocktakeItem::class)->create([
            'commodity_id' => $commodity1->id,
            'count' => 2,
            'stocktake_id' => $stockTake->id,
        ]);
        // 整理测试数据
        $entry = factory(BulkWarehouseEntry::class)->create([
            'warehouse_id' => 1,
            'is_transport' => false,
            'is_truck' => false,
        ]);
        // 拿一个密集区出来先上架成功
        $storageStack = WarehousesStorage::query()
            ->whereNull('commodity_id')
            ->where([
                'warehouse_id' => 1,
                'storage_area' => Warehouse::AREA_STACK,
            ])
            ->first();
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    'commodity_id' => $commodity1->id,
                    'SKU' => $commodity1->SKU,
                    'storage_area' => Warehouse::AREA_STACK,
                    'container_id' => $storageStack->container_id,
                    'count' => 2,
                    'maxcount' => '20',
                    'stocktake_item_id' => $item->id,
                ],
            ],
        ];
        $url = route('admin.bulk-warehouse-entries.do-put-away');
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();

        //把储位改为转运
        $storageStack->is_transport = true;
        $storageStack->save();

        //再上架,无法成功
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    'commodity_id' => $commodity1->id,
                    'SKU' => $commodity1->SKU,
                    'storage_area' => Warehouse::AREA_STACK,
                    'container_id' => $storageStack->container_id,
                    'count' => 2,
                    'maxcount' => '20',
                    'stocktake_item_id' => $item->id,
                ],
            ],
        ];
        $url = route('admin.bulk-warehouse-entries.do-put-away');
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertStatus(422);
        $content = json_decode($response->content(), true);
        $this->assertStringContainsString('是转运储位，非转运不可以上架', $content['message']);

        //把储位改为非转运储位可以上架成功
        $storageStack->is_transport = false;
        $storageStack->save();
        $url = route('admin.bulk-warehouse-entries.do-put-away');
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertStatus(200);
    }

    //

    /**
     * 非转运上架后验证data_type值是否正确，正常都是bulk_commodity
     * @group NonTransportEntryPutAwayNotFullTest-testPutStorageDataTypeBulkCommodity
     */
    public function testPutStorageDataTypeBulkCommodity()
    {
        $commodity1 = factory(BulkCommodity::class)->create();
        $stockTake = factory(WarehouseEntriesStocktake::class)->create([
            'status' => WarehouseEntriesStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = WarehouseEntriesStocktake::STATUS_PRINTED;
        $stockTake->save();
        $item = factory(WarehouseEntriesStocktakeItem::class)->create([
            'commodity_id' => $commodity1->id,
            'count' => 10,
            'stocktake_id' => $stockTake->id,
        ]);
        // 整理测试数据
        $entry = factory(BulkWarehouseEntry::class)->create([
            'warehouse_id' => 1,
            'is_transport' => false,
            'is_truck' => false,
        ]);
        // 拿一个密集区出来
        $storageStack = WarehousesStorage::query()
            ->whereNull('commodity_id')
            ->where([
                'warehouse_id' => 1,
                'storage_area' => Warehouse::AREA_STACK,
            ])
            ->first();

        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    'commodity_id' => $commodity1->id,
                    'SKU' => $commodity1->SKU,
                    'storage_area' => Warehouse::AREA_STACK,
                    'container_id' => $storageStack->container_id,
                    'count' => 10,
                    'maxcount' => '20',
                    'stocktake_item_id' => $item->id,
                ],
            ],
        ];
        $url = route('admin.bulk-warehouse-entries.do-put-away');
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertStatus(200);

        //验证占据的储位、批次表
        $storageStack->refresh();
        $this->assertEquals('bulk_commodity', $storageStack->data_type);

        //批次表
        $storageBoxItem = BulkStorageBoxItem::query()
            ->where('commodity_id', $commodity1->id)
            ->where('storage_area', Warehouse::AREA_STACK)
            ->where('container_id', $storageStack->container_id)->first();
        $this->assertNotNull($storageBoxItem);
        $this->assertEquals('bulk_commodity', $storageBoxItem->data_type);

        //验证箱子表
        $this->assertNotNull($storageBoxItem->box);
        $this->assertEquals('bulk_commodity', $storageBoxItem->box->data_type);

        /*        //储位历史表
                $storageHistory = BulkStorageHistory::query()->where('container_id',$storageStack->container_id)->first();
                $this->assertNotNull($storageHistory);
                $this->assertEquals('bulk_commodity',$storageHistory->box->data_type);
                //上架批次表
                $this->assertNotNull($storageBoxItem->batch);
                $this->assertEquals('bulk_commodity',$storageHistory->batch->data_type);*/
    }
}
