<?php

namespace Tests\Unit\Controllers\Http\Controllers\Admin\BulkWarehouseEntriesControllerTests;

use App\BulkCommodity;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkStorageBoxMap;
use App\BulkStorageHistory;
use App\BulkWarehouseEntry;
use App\BulkWarehouseEntryBox;
use App\BulkWarehouseEntryBoxItem;
use App\BulkWarehouseInventoryLog;
use App\BulkWarehousesPutCommodityBatch;
use App\BulkWarehousesPutStorageBatch;
use App\BulkWarehouseStorage;
use App\Models\WarehouseEntriesStockTakeBox;
use App\Warehouse;
use App\WarehouseEntriesStocktake;
use App\WarehousesStorage;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Testing\Assert;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;

/**
 * 大宗非转运头程：上架测试
 */
class TransportEntryPutAwayTest extends FeatureTestCase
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
            $mock->shouldReceive('pay')->withAnyArgs();
            $mock->shouldReceive('getOneDiscount')->withAnyArgs()->andReturn(null);
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_SHIPPING',
                    'chinese_name' => 'CHARGE_NAME_SHIPPING',
                    'name' => 'CHARGE_NAME_SHIPPING',
                ],
                [
                    'key' => 'CHARGE_NAME_UNLOADING',
                    'chinese_name' => 'CHARGE_NAME_UNLOADING',
                    'name' => 'UNLOADING'
                ],
                [
                    'key' => 'CHARGE_NAME_LIVE_UNLOADING',
                    'chinese_name' => 'CHARGE_NAME_LIVE_UNLOADING',
                    'name' => 'LIVE_UNLOADING'
                ],
                [
                    'key' => 'CHARGE_NAME_UNLOADING_BOXES',
                    'chinese_name' => 'CHARGE_NAME_UNLOADING_BOXES',
                    'name' => 'UNLOADING_BOXES'
                ],
                [
                    'key' => 'CHARGE_NAME_UNLOADING_SKUS',
                    'chinese_name' => 'CHARGE_NAME_UNLOADING_SKUS',
                    'name' => 'UNLOADING_SKUS'
                ],
            ]);
        });
        $this->mockMessageServer();
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
        $this->artisan('migrate');
        $this->seed(TestingSeeder::class);
        $this->commodity1 = factory(BulkCommodity::class)->create();
    }

    private function getEntryData($boxNum = 3, $oneBoxItemCount = 2, $isTruck = false, $isOfficialShipper = false, $entryType = BulkWarehouseEntry::TYPE_EXPRESS, $hasLiveUnloadingCharge = false, $containerStandard = '', $arrivedTruckCount = 0)
    {
        // 整理测试数据
        $entry = factory(BulkWarehouseEntry::class)->create([
            'warehouse_id' => 1,
            'is_transport' => true,
            'is_truck' => $isTruck,
            'entry_type' => $entryType,
            'is_official_shipper' => $isOfficialShipper,
            'has_live_unloading_charge' => $hasLiveUnloadingCharge,
            'container_standard' => $containerStandard,
            'arrived_truck_count' => $arrivedTruckCount
        ]);
        $entry->state = $entryType == BulkWarehouseEntry::TYPE_EXPRESS ? BulkWarehouseEntry::STATE_SHIPPING : BulkWarehouseEntry::STATE_RESERVED;
        $entry->save();
        $warehouseEntryBoxs = factory(BulkWarehouseEntryBox::class, $boxNum)->create([
            'entry_id' => $entry->id,
            'state' => BulkWarehouseEntryBox::STATE_WAIT,
        ]);
        foreach ($warehouseEntryBoxs as $box) {
            factory(BulkWarehouseEntryBoxItem::class)->create([
                'box_id' => $box->id,
                'commodity_id' => $this->commodity1->id,
                'mounted_count' => 0,
                'real_count' => 0,
                'put_on_at' => null,
                'count' => $oneBoxItemCount,
            ]);
        }
        return [$entry, $warehouseEntryBoxs];
    }

    private function getStockTakeBoxData($entry, $warehouseEntryBoxs)
    {
        $userId = 80000;
        $stockTake = factory(WarehouseEntriesStocktake::class)->create([
            'status' => WarehouseEntriesStocktake::STATUS_PRINTED,
            'source' => WarehouseEntriesStocktake::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT,
            'source_id' => $entry->id,
            'is_transport' => true,
        ]);
        $stockTake->status = WarehouseEntriesStocktake::STATUS_PRINTED;
        $stockTake->save();

        //清点箱子
        $returnBoxItem = [];
        foreach ($warehouseEntryBoxs as $box) {
            $stockTakeBoxItem = factory(WarehouseEntriesStockTakeBox::class)->create([
                'stocktake_id' => $stockTake->id,
                'user_id' => $userId,
                'box_id' => $box->id,
            ]);
            $returnBoxItem[] = $stockTakeBoxItem;
        }
        return [$stockTake, $returnBoxItem];
    }

    /**
     * 走清点上架， 查看基本验证的情况
     * @group TransportEntryPuaAwayTest-testFirstPutAwayValidate
     */
    public function testFirstPutAwayValidate()
    {
        $url = route('admin.bulk-warehouse-entries.do-put-away');
        list($entry, $warehouseEntryBoxs) = $this->getEntryData(3, 2);
        list($stockTake, $stockTakeBoxItems) = $this->getStockTakeBoxData($entry, [$warehouseEntryBoxs[0], $warehouseEntryBoxs[1]]);
        $stockTakeBoxItem1 = $stockTakeBoxItems[0];
        $stockTakeBoxItem2 = $stockTakeBoxItems[1];

        // 转运上架箱子数据必须填写
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    "box_id" => "",
                    "storage_area" => "",
                    "container_id" => "",
                    "is_full" => false,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(400);
        $this->assertEquals($content['message'], "转运上架箱子数据必须填写");

        //储位不存在
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    "box_id" => $stockTakeBoxItem1->box_id . ',' . $stockTakeBoxItem2->box_id,
                    "storage_area" => Warehouse::AREA_STACK,
                    "container_id" => 10000020,
                    "is_full" => false,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertStringContainsString(' 储位不存在', $content['message']);

        //储位不能上架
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
                    "box_id" => $stockTakeBoxItem1->box_id . ',' . $stockTakeBoxItem2->box_id,
                    "storage_area" => Warehouse::AREA_STACK,
                    "container_id" => $storageStack->container_id,
                    "is_full" => false,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertStringContainsString('系统中未查找到需要上架的储位', $content['message']);

        //储位已经放满，不可以在继续放入
        $storage = WarehousesStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->orderBy('id')
            ->first();
        $storage->is_full = true;
        $storage->save();

        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    "box_id" => $stockTakeBoxItem1->box_id . ',' . $stockTakeBoxItem2->box_id,
                    "storage_area" => $storage->storage_area,
                    "container_id" => $storage->container_id,
                    "is_full" => false,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertStringContainsString("储位已经放满，不可以在继续放入", $content['message']);

        //不存在箱子ID
        $storage->is_full = false;
        $storage->save();
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    "box_id" => "10001",
                    "storage_area" => $storage->storage_area,
                    "container_id" => $storage->container_id,
                    "is_full" => false,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertStringContainsString("上架的箱子数量和清点的不一致", $content['message']);

        //清点过了，但是没上架
        list($entry2, $warehouseEntryBoxs) = $this->getEntryData(3, 3);
        list($stockTake2, $stockTakeBoxItems) = $this->getStockTakeBoxData($entry, [$warehouseEntryBoxs[0]]);
        $stockTakeBox2Item1 = $stockTakeBoxItems[0];

        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake2->id,
            'shelves_data' => [
                [
                    "box_id" => $stockTakeBoxItem1->box_id,
                    "storage_area" => $storage->storage_area,
                    "container_id" => $storage->container_id,
                    "is_full" => false,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertStringContainsString("清点过了，但是没上架", $content['message']);

        //头程和清点不匹配
        $requestData = [
            'id' => $entry2->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    "box_id" => $stockTakeBox2Item1->box_id,
                    "storage_area" => $storage->storage_area,
                    "container_id" => $storage->container_id,
                    "is_full" => false,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertStringContainsString("上架的箱子数量和清点的不一致", $content['message']);

        //上架要上清点的所有箱子
        list($stockTake, $stockTakeBoxItems) = $this->getStockTakeBoxData($entry, [$warehouseEntryBoxs[0], $warehouseEntryBoxs[1]]);
        $stockTakeBox2Item1 = $stockTakeBoxItems[0];
        $stockTakeBox2Item2 = $stockTakeBoxItems[1];
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    "box_id" => $stockTakeBox2Item1->id,
                    "storage_area" => $storage->storage_area,
                    "container_id" => $storage->container_id,
                    "is_full" => false,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertStringContainsString("上架的箱子数量和清点的不一致", $content['message']);

        //转运不能上到流通区
        list($stockTake, $stockTakeBoxItems) = $this->getStockTakeBoxData($entry, [$warehouseEntryBoxs[0], $warehouseEntryBoxs[1]]);
        $stockTakeBox2Item1 = $stockTakeBoxItems[0];
        $stockTakeBox2Item2 = $stockTakeBoxItems[1];
        $storage = WarehousesStorage::query()
            ->where('storage_area', Warehouse::AREA_RACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->orderBy('id')
            ->first();
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    "box_id" => $stockTakeBox2Item1->box_id . ',' . $stockTakeBox2Item2->box_id,
                    "storage_area" => $storage->storage_area,
                    "container_id" => $storage->container_id,
                    "is_full" => false,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        //$this->assertStringContainsString("转运不可以上到流通区", $content['message']);
        $this->assertStringContainsString("大宗上架不可以上架到流通区", $content['message']);

        list($stockTake, $stockTakeBoxItems) = $this->getStockTakeBoxData($entry, [$warehouseEntryBoxs[0]]);
        $stockTakeBox2Item1 = $stockTakeBoxItems[0];
        //不能上到历史储位
        $storage = factory(WarehousesStorage::class)->create([
            'storage_area' => Warehouse::AREA_STACK,
            'commodity_id' => null,
            'warehouse_id' => 1,
            'allow_type' => 'outbound',
            'is_full' => false,
        ]);
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    "box_id" => $stockTakeBox2Item1->box_id,
                    "storage_area" => $storage->storage_area,
                    "container_id" => $storage->container_id,
                    "is_full" => false,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertStringContainsString('系统中未查找到需要上架的储位', $content['message']);
    }

    /**
     * //转运当前只能上架到全新储位或is_transport=true的储位
     * @group TransportEntryPuaAwayTest-testPutFirstIsTransportFalseStorage
     */
    public function testPutFirstIsTransportFalseStorage()
    {
        $url = route('admin.bulk-warehouse-entries.do-put-away');
        list($entry, $warehouseEntryBoxs) = $this->getEntryData(4, 2);
        $entryBoxs = [$warehouseEntryBoxs[0]];
        list($stockTake, $stockTakeBoxItems) = $this->getStockTakeBoxData($entry, $entryBoxs);
        $stockTakeBoxItem1 = $stockTakeBoxItems[0];

        $storages = WarehousesStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->where('is_full', false)
            ->orderBy('id')
            ->limit(2)
            ->first();
        $storage1 = $storages;
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    "box_id" => $stockTakeBoxItem1->box_id,
                    "storage_area" => $storage1->storage_area,
                    "container_id" => $storage1->container_id,
                    "is_full" => false,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();

        //把储位改为非转运
        $storage1->refresh();
        $storage1->is_transport = false;
        $storage1->save();
        //储位非转运再上架是无法上架的
        list($stockTake, $stockTakeBoxItems) = $this->getStockTakeBoxData($entry, [$warehouseEntryBoxs[1]]);
        $stockTakeBoxItem1 = $stockTakeBoxItems[0];
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    "box_id" => $stockTakeBoxItem1->box_id,
                    "storage_area" => $storage1->storage_area,
                    "container_id" => $storage1->container_id,
                    "is_full" => false,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertStatus(422);

        //把储位改为转运储位可以上架成功
        $storage1->is_transport = true;
        $storage1->save();
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertStatus(200);
    }

    /**
     * 首次上架成功
     * @test
     * @group TransportEntryPuaAwayTest-testFirstPutAwayStack
     */
    public function testFirstPutAwayStack1()
    {
        $url = route('admin.bulk-warehouse-entries.do-put-away');
        list($entry, $warehouseEntryBoxs) = $this->getEntryData(4, 2);
        $entryBoxs = [$warehouseEntryBoxs[0], $warehouseEntryBoxs[1]];
        list($stockTake, $stockTakeBoxItems) = $this->getStockTakeBoxData($entry, $entryBoxs);
        $stockTakeBoxItem1 = $stockTakeBoxItems[0];
        $stockTakeBoxItem2 = $stockTakeBoxItems[1];

        $storage = WarehousesStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->orderBy('id')
            ->first();
        $storage->is_full = false;
        $storage->save();
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    "box_id" => $stockTakeBoxItem1->box_id . ',' . $stockTakeBoxItem2->box_id,
                    "storage_area" => $storage->storage_area,
                    "container_id" => $storage->container_id,
                    "is_full" => false,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();
        $storage->refresh();
        $this->assertEquals($storage->is_full, false);
        //头程完成状态
        $entry->refresh();
        $this->assertEquals($entry->state, BulkWarehouseEntry::STATE_ON_SHELVES);
        //验证item_real_count
        $this->assertEquals($entry->item_real_count, 4);
        //验证box状态和item数据
        foreach ($entryBoxs as $box) {
            $box->refresh();
            $this->assertNotNull($box->items);
            $this->assertEquals($box->state, BulkWarehouseEntryBox::STATE_CHECKED);
            foreach ($box->items as $item) {
                $item->refresh();
                $this->assertNotNull($item->put_on_at);
                $this->assertEquals($item->real_count, 2);
            }
        }

        //再次上架，不能对已上架的箱子重复上架
        $storage = WarehousesStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->orderBy('id')
            ->first();
        $storage->is_full = false;
        $storage->save();
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    "box_id" => $stockTakeBoxItem1->box_id . ',' . $stockTakeBoxItem2->box_id,
                    "storage_area" => $storage->storage_area,
                    "container_id" => $storage->container_id,
                    "is_full" => false,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);

        //再上架一个箱子
        list($stockTake, $stockTakeBoxItems) = $this->getStockTakeBoxData($entry, [$warehouseEntryBoxs[2]]);
        $stockTakeBoxItem1 = $stockTakeBoxItems[0];
        $storage = WarehousesStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->orderBy('id')
            ->first();
        $storage->is_full = false;
        $storage->save();
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    "box_id" => $stockTakeBoxItem1->box_id,
                    "storage_area" => $storage->storage_area,
                    "container_id" => $storage->container_id,
                    "is_full" => true,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();
        $storage->refresh();
        $this->assertEquals($storage->is_full, true);

        //再上架一个箱子，验证是否可对已满储位重复上架
        list($stockTake, $stockTakeBoxItems) = $this->getStockTakeBoxData($entry, [$warehouseEntryBoxs[3]]);
        $stockTakeBoxItem1 = $stockTakeBoxItems[0];
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    "box_id" => $stockTakeBoxItem1->box_id,
                    "storage_area" => $storage->storage_area,
                    "container_id" => $storage->container_id,
                    "is_full" => true,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertStringContainsString('储位已经放满，不可以在继续放入', $content['message']);
    }

    /**
     * //转运上架成功后验证库存和出入库日志
     * @group TransportEntryPuaAwayTest-testPutAwaySuccessInventory
     */
    public function testPutAwaySuccessInventory()
    {
        $url = route('admin.bulk-warehouse-entries.do-put-away');
        list($entry, $warehouseEntryBoxs) = $this->getEntryData(4, 2);
        $entryBoxs = [$warehouseEntryBoxs[0], $warehouseEntryBoxs[1]];
        list($stockTake, $stockTakeBoxItems) = $this->getStockTakeBoxData($entry, $entryBoxs);
        $stockTakeBoxItem1 = $stockTakeBoxItems[0];
        $stockTakeBoxItem2 = $stockTakeBoxItems[1];
        $storage = WarehousesStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->orderBy('id')
            ->first();
        $storage->is_full = false;
        $storage->save();
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    "box_id" => $stockTakeBoxItem1->box_id . ',' . $stockTakeBoxItem2->box_id,
                    "storage_area" => $storage->storage_area,
                    "container_id" => $storage->container_id,
                    "is_full" => false,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();
        $storage->refresh();
        $this->assertEquals($storage->commodity_id, 0);
        $this->assertEquals($storage->total_mounted_count, 4);
        //出入库日志
        $log = BulkWarehouseInventoryLog::query()->where([
            'warehouse_id' => 1,
            'commodity_id' => $this->commodity1->id,
            'container' => $storage->container_id,
        ])->orderBy('created_at', 'desc')->first();
        $this->assertEquals($log->change_method, 'bulk-warehouse-entry');
        $this->assertEquals($log->add_quantity, 2);
        $this->assertEquals($log->container_id, $storage->container_id);
        $this->assertEquals($log->storage_area, $storage->storage_area);
        $this->assertEquals($log->data_type, 'bulk_commodity');
    }

    /**
     * 转运上架多个箱子和多个储位成功后验证箱子表数据和bulk_storage_box_maps表数据
     * @group TransportEntryPuaAwayTest-testPutAwaySuccessOtherTableData
     */
    public function testPutAwaySuccessOtherTableData()
    {
        $url = route('admin.bulk-warehouse-entries.do-put-away');
        list($entry, $warehouseEntryBoxs) = $this->getEntryData(4, 2);
        $entryBoxs = $warehouseEntryBoxs;
        list($stockTake, $stockTakeBoxItems) = $this->getStockTakeBoxData($entry, $entryBoxs);
        $stockTakeBoxItem1 = $stockTakeBoxItems[0];
        $stockTakeBoxItem2 = $stockTakeBoxItems[1];
        $stockTakeBoxItem3 = $stockTakeBoxItems[2];
        $stockTakeBoxItem4 = $stockTakeBoxItems[3];
        $storages = WarehousesStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->where('is_full', false)
            ->orderBy('id')
            ->limit(2)
            ->get();
        $storage1 = $storages[0];
        $storage2 = $storages[1];
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    "box_id" => $stockTakeBoxItem1->box_id . ',' . $stockTakeBoxItem2->box_id,
                    "storage_area" => $storage1->storage_area,
                    "container_id" => $storage1->container_id,
                    "is_full" => false,
                ],
                [
                    "box_id" => $stockTakeBoxItem3->box_id . ',' . $stockTakeBoxItem4->box_id,
                    "storage_area" => $storage2->storage_area,
                    "container_id" => $storage2->container_id,
                    "is_full" => true,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();
        $storage1->refresh();
        $this->assertEquals($storage1->commodity_id, 0);
        $this->assertEquals($storage1->total_mounted_count, 4);
        $this->assertEquals($storage1->is_full, false);
        $storage2->refresh();
        $this->assertEquals($storage2->commodity_id, 0);
        $this->assertEquals($storage2->total_mounted_count, 4);
        $this->assertEquals($storage2->is_full, true);

        $entry->refresh();
        $this->assertEquals($entry->state, BulkWarehouseEntry::STATE_ON_SHELVES);
        //验证item_real_count
        $this->assertEquals($entry->item_real_count, 8);
        //验证box状态和item数据
        foreach ($entryBoxs as $box) {
            $box->refresh();
            $this->assertNotNull($box->items);
            $this->assertEquals($box->state, BulkWarehouseEntryBox::STATE_CHECKED);
            foreach ($box->items as $item) {
                $item->refresh();
                $this->assertNotNull($item->put_on_at);
                $this->assertEquals($item->real_count, 2);
            }
        }

        //验证上架箱子数和头程箱子数一致
        $storageBoxs = BulkStorageBox::query()->whereIn('container_id', [
            $storage1->id, $storage2->id
        ])->get();
        $this->assertEquals($storageBoxs->count(), 4);

        //箱子物品表
        $boxItems = BulkStorageBoxItem::query()->where('warehouse_id', 1)
            ->whereIn('container_id', [$storage1->container_id, $storage1->container_id])
            ->where('commodity_id', $this->commodity1->id)
            ->whereNull('released_at')->get();
        $this->assertEquals($boxItems->count(), 2);

        //验证储位上架历史
        $historyCount = BulkStorageHistory::query()->whereIn('container_id', [
            $storage1->id, $storage2->id
        ])->count();
        $this->assertEquals($historyCount, 2);

        //验证储位上架批次
        $batchCount = BulkWarehousesPutStorageBatch::query()->whereIn('id', $boxItems->pluck('storage_batch_id'))->count();
        $batchCommodityCount = BulkWarehousesPutCommodityBatch::query()->whereIn('parent_batch_id', $boxItems->pluck('storage_batch_id'))->count();
        $this->assertEquals($batchCount, 1);
        $this->assertEquals($batchCommodityCount, 1);

        //bulk_storage_box_maps
        $entryBoxIds = $warehouseEntryBoxs->pluck('id');
        $storageBoxIds = $storageBoxs->pluck('id');
        $boxMaps = BulkStorageBoxMap::query()->whereIn('bulk_warehouse_entry_box_id', $entryBoxIds)->get();
        $this->assertEquals($boxMaps->count(), 4);
        foreach ($boxMaps as $maps) {
            $this->assertTrue(in_array($maps->bulk_storage_box_id, $storageBoxIds->toArray()), true);
        }
        $boxMaps = BulkStorageBoxMap::query()->whereIn('bulk_storage_box_id', $storageBoxIds)->get();
        $this->assertEquals($boxMaps->count(), 4);
        foreach ($boxMaps as $maps) {
            $this->assertTrue(in_array($maps->bulk_warehouse_entry_box_id, $entryBoxIds->toArray()), true);
        }
    }

    /**
     * 转运上架成功后验证各表的type是否正确
     * @group TransportEntryPuaAwayTest-testPutAwaySuccessTableType
     */
    public function testPutAwaySuccessTableType()
    {
        $url = route('admin.bulk-warehouse-entries.do-put-away');
        list($entry, $warehouseEntryBoxs) = $this->getEntryData(3, 2, true);
        list($stockTake, $stockTakeBoxItems) = $this->getStockTakeBoxData($entry, [$warehouseEntryBoxs[0]]);
        $stockTakeBoxItem1 = $stockTakeBoxItems[0];
        $storages = WarehousesStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->where('is_full', false)
            ->orderBy('id')
            ->limit(2)
            ->get();
        $storage1 = $storages[0];
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    "box_id" => $stockTakeBoxItem1->box_id,
                    "storage_area" => $storage1->storage_area,
                    "container_id" => $storage1->container_id,
                    "is_full" => false,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();
        $historys = BulkStorageHistory::query()->whereIn('container_id', [
            $storage1->id
        ])->get();
        foreach ($historys as $his) {
            $this->assertEquals($his->type, BulkWarehouseStorage::TYPE_TRANSPORT_TRUCK);
            $this->assertEquals($his->source, BulkWarehouseStorage::SOURCE_WAREHOUSE_ENTRY);
        }

        //清点箱子2再上架一次
        list($stockTake, $stockTakeBoxItems) = $this->getStockTakeBoxData($entry, [$warehouseEntryBoxs[1]]);
        $stockTakeBoxItem2 = $stockTakeBoxItems[0];
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    "box_id" => $stockTakeBoxItem2->box_id,
                    "storage_area" => $storage1->storage_area,
                    "container_id" => $storage1->container_id,
                    "is_full" => false,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();

        //换个头程上架
        list($entry, $warehouseEntryBoxs) = $this->getEntryData(3, 2);
        list($stockTake, $stockTakeBoxItems) = $this->getStockTakeBoxData($entry, [$warehouseEntryBoxs[0]]);
        $stockTakeBoxItem1 = $stockTakeBoxItems[0];
        $storage2 = $storages[1];
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    "box_id" => $stockTakeBoxItem1->box_id,
                    "storage_area" => $storage2->storage_area,
                    "container_id" => $storage2->container_id,
                    "is_full" => false,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();
        $historys = BulkStorageHistory::query()->whereIn('container_id', [
            $storage2->id
        ])->get();
        foreach ($historys as $his) {
            $this->assertEquals($his->type, BulkWarehouseStorage::TYPE_TRANSPORT_BOX);
            $this->assertEquals($his->source, BulkWarehouseStorage::SOURCE_WAREHOUSE_ENTRY);
        }
    }

    /**
     * 转运上架影响的计费项验证
     * @group TransportEntryPuaAwayTest-testPutAwaySuccessCharge
     */
    public function testPutAwaySuccessCharge()
    {
        $url = route('admin.bulk-warehouse-entries.do-put-away');
        // 整理测试数据
        $entry = factory(BulkWarehouseEntry::class)->create([
            'warehouse_id' => 1,
            'is_transport' => true,
            'is_truck' => true,
            'entry_type' => BulkWarehouseEntry::TYPE_PARTLY,
            'is_official_shipper' => false,
            'has_live_unloading_charge' => true,
            'container_standard' => '',
            'arrived_truck_count' => 2,
        ]);
        $entry->currency = 'CAD';
        $entry->state = BulkWarehouseEntry::STATE_RESERVED;
        $entry->save();
        $warehouseEntryBoxs = factory(BulkWarehouseEntryBox::class, 3)->create([
            'entry_id' => $entry->id,
            'state' => BulkWarehouseEntryBox::STATE_WAIT,
        ]);
        foreach ($warehouseEntryBoxs as $box) {
            factory(BulkWarehouseEntryBoxItem::class)->create([
                'box_id' => $box->id,
                'commodity_id' => $this->commodity1->id,
                'mounted_count' => 0,
                'real_count' => 0,
                'put_on_at' => null,
                'count' => 2,
            ]);
        }
        list($stockTake, $stockTakeBoxItems) = $this->getStockTakeBoxData($entry, [$warehouseEntryBoxs[0]]);
        $stockTakeBoxItem1 = $stockTakeBoxItems[0];
        $storages = WarehousesStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->where('is_full', false)
            ->orderBy('id')
            ->limit(2)
            ->get();
        $storage1 = $storages[0];
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    "box_id" => $stockTakeBoxItem1->box_id,
                    "storage_area" => $storage1->storage_area,
                    "container_id" => $storage1->container_id,
                    "is_full" => false,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();
        // 测试费用
        $entry->refresh();
        $chargeDetails = $entry->chargeDetails()->getResults()->toArray();
        Assert::assertNotEmpty($chargeDetails);
        $chargeDetails = array_reverse($chargeDetails);
        Assert::assertArraySubset([['name' => "CHARGE_NAME_UNLOADING"]], $chargeDetails);
        foreach ($chargeDetails as $detail) {
            if (isset($detail['name']) && $detail['name'] == 'CHARGE_NAME_UNLOADING') {
                $this->assertEquals($detail['amount'], 10);
            }
        }

        // 整理测试数据
        $entry = factory(BulkWarehouseEntry::class)->create([
            'warehouse_id' => 1,
            'is_transport' => true,
            'is_truck' => false,
            'entry_type' => BulkWarehouseEntry::TYPE_FULL,
            'is_official_shipper' => false,
            'has_live_unloading_charge' => true,
            'container_standard' => '20GP',
            'arrived_truck_count' => 0,
        ]);
        $entry->state = BulkWarehouseEntry::STATE_RESERVED;
        $entry->save();
        $warehouseEntryBoxs = factory(BulkWarehouseEntryBox::class, 3)->create([
            'entry_id' => $entry->id,
            'state' => BulkWarehouseEntryBox::STATE_WAIT,
        ]);
        foreach ($warehouseEntryBoxs as $box) {
            factory(BulkWarehouseEntryBoxItem::class)->create([
                'box_id' => $box->id,
                'commodity_id' => $this->commodity1->id,
                'mounted_count' => 0,
                'real_count' => 0,
                'put_on_at' => null,
                'count' => 2,
            ]);
        }
        list($stockTake, $stockTakeBoxItems) = $this->getStockTakeBoxData($entry, [$warehouseEntryBoxs[0]]);
        $stockTakeBoxItem1 = $stockTakeBoxItems[0];
        $storage1 = $storages[1];
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    "box_id" => $stockTakeBoxItem1->box_id,
                    "storage_area" => $storage1->storage_area,
                    "container_id" => $storage1->container_id,
                    "is_full" => false,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();
        // 测试费用
        $entry->refresh();
        $chargeDetails = $entry->chargeDetails()->getResults()->toArray();
        Assert::assertNotEmpty($chargeDetails);
        $chargeDetails = array_reverse($chargeDetails);
        $exits = collect($chargeDetails)->filter(function ($chargeVal) {
            if (isset($chargeVal['name']) && $chargeVal['name'] == 'CHARGE_NAME_UNLOADING') {
                return true;
            }
        });
        $this->assertEquals(1, $exits->count());
        $exits = collect($chargeDetails)->filter(function ($chargeVal) {
            if (isset($chargeVal['name']) && $chargeVal['name'] == 'CHARGE_NAME_LIVE_UNLOADING') {
                return true;
            }
        });
        $this->assertEquals(1, $exits->count());
        foreach ($chargeDetails as $detail) {
            if (isset($detail['name'])) {
                if ($detail['name'] == 'CHARGE_NAME_UNLOADING') {
                    $this->assertEquals($detail['amount'], 300);
                } elseif ($detail['name'] == 'CHARGE_NAME_LIVE_UNLOADING') {
                    $this->assertEquals($detail['amount'], 50);
                }
            }
        }
    }
}
