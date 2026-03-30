<?php

namespace Tests\Feature\Http\Controllers\Traits;

use App\Commodity;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\CommodityWarehouse;
use App\InboundOrderStocktake;
use App\InboundOrderStocktakeItem;
use App\InboundOrderWarehouseStorageBoxMap;
use App\InventoryLog;
use App\Models\InboundOrderStocktakeBox;
use App\Models\WarehouseStoragePutawayHoldLog;
use App\PutawayWarehouseCommodityBatch;
use App\PutawayWarehouseStorageBatch;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryBox;
use App\ReturnPlanEntryBoxItem;
use App\Services\Business\AsyncTask\ExcelWriter\Service\Inbound\InboundOrderWriter;
use App\Warehouse;
use App\WarehouseInventoryLog;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use App\WarehouseStorageHistory;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Mockery\MockInterface;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;

class AdminWarehouseEntriesControllerTest extends FeatureTestCase
{
    // 方便登陆
    use SignIn;

    public $commodity1;

    public function setUp(): void
    {
        parent::setUp();
        Http::fake([
            '*v1/pdf/warehouse-entry-print*' => Http::response(['url' => 'https://test.pdf'], 200)
        ]);
        $this->commodity1 = factory(Commodity::class)->create();
    }

    /**
     * 整理一下清点数据
     */
    public function arrangeStockTakeData()
    {
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();

        $item = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $this->commodity1,
            'count' => 20,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
        ]);

        return [$stockTake->id, $item->id];
    }

    /**
     * 测试一下没有释放锁定储位的情况
     * @test
     * @group zpc-test-no-hold-logs
     * @return void
     */
    public function testDoPutAwayWhenNoHoldLogs()
    {
        $shelvesData = [
            'id' => '720803610883133440',
            'stocktake_id' => '741482725722165248',
            'shelves_data' => [
                [
                    'id' => '556458004304760835',
                    'container_id' => '1130',
                    'warehouse_id' => 2,
                    'commodity_id' => '413503953456730112',
                    'user_id' => 81904,
                    'type' => null,
                    'source' => null,
                    'storage_area' => 'stack',
                    'release_at' => null,
                    'maxcount' => 1600,
                    'is_full' => false,
                    'lock_count' => 0,
                    'take_batch_id' => '713229220188393472',
                    'take_batch_time' => '2024-12-27 11:26:08',
                    'numeric_container_id' => null,
                    'created_at' => null,
                    'updated_at' => '2025-02-28T19:41:16.000000Z',
                    'letter_container_id' => null,
                    'container_type' => 'default',
                    'is_transport' => false,
                    'allow_type' => 'all',
                    'deleted_at' => null,
                    'total_mounted_count' => 8,
                    'join_container_id' => '1130',
                    'can_count' => 1592,
                    'isNewStorage' => false,
                    'force' => true,
                    'SKU' => 'A-93016-B',
                    'barCode' => 'A-93016-B',
                    'need_count' => 16,
                    'initialized' => true,
                    'cacheStorageTime' => 0,
                    'stock_count' => 16,
                    'stocktake_item_id' => '741482726837850112',
                    'count' => '16',
                ],
                [
                    'id' => 21130,
                    'container_id' => '1130',
                    'warehouse_id' => 2,
                    'commodity_id' => '504940519793758208',
                    'user_id' => 81904,
                    'type' => null,
                    'source' => null,
                    'storage_area' => 'rack',
                    'release_at' => null,
                    'maxcount' => '2100',
                    'is_full' => false,
                    'lock_count' => 0,
                    'take_batch_id' => '694752292909486080',
                    'take_batch_time' => '2024-11-06 11:45:26',
                    'numeric_container_id' => null,
                    'created_at' => '2022-03-26T14:20:20.000000Z',
                    'updated_at' => '2025-03-04T22:04:04.000000Z',
                    'letter_container_id' => null,
                    'container_type' => 'default',
                    'is_transport' => false,
                    'allow_type' => 'all',
                    'deleted_at' => null,
                    'total_mounted_count' => 1,
                    'join_container_id' => '1130',
                    'can_count' => 1799,
                    'isNewStorage' => false,
                    'force' => true,
                    'SKU' => 'TBS001-4-ORB',
                    'barCode' => 'TBS001-4-ORB',
                    'need_count' => 20,
                    'initialized' => true,
                    'cacheStorageTime' => 0,
                    'stock_count' => 20,
                    'stocktake_item_id' => '741482728763035648',
                    'count' => '20',
                ]
            ],
        ];
        // 开始整理上架数据
        // 首先是清点数据
        $stockTakeId = $shelvesData['stocktake_id'];
        $entryId = $shelvesData['id'];

        $entry = factory(InboundOrder::class)->create([
            'id' => $entryId,
            'warehouse_id' => 2,
        ]);

        $stockTake = factory(InboundOrderStocktake::class)->create([
            'id' => $stockTakeId,
            'status' => InboundOrderStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();

        // 整理清点详情
        foreach ($shelvesData['shelves_data'] as $data) {
            // 创建储位
            $storage = factory(WarehouseStorage::class)->create([
                'container_id' => $data['container_id'],
                'warehouse_id' => 2,
                'storage_area' => $data['storage_area'],
                'commodity_id' => null,
                'user_id' => null,
            ]);

            // 创建对应产品
            $commodity = factory(Commodity::class)->create([
                'id' => $data['commodity_id'],
                'SKU' => $data['SKU'],
                'barCode' => $data['barCode'],
                'user_id' => 81904,
            ]);

            $stockTakeItem = factory(InboundOrderStocktakeItem::class)->create([
                'id' => $data['stocktake_item_id'],
                'count' => $data['count'],
                'stocktake_id' => $stockTakeId,
                'warehouse_id' => 2,
                'put_item_count' => 0,
                'commodity_id' => $data['commodity_id'],
            ]);
        }

        $response = $this->adminSignIn()->post(route('admin.warehouse-entries.do-put-away'), $shelvesData);
        $response->assertOk();
        // 查看下储位锁定情况
        $logs = WarehouseStoragePutawayHoldLog::query()->get();
        $logs->each(function ($log) {
            $this->assertNotNull($log->released_at);
        });
    }

    /**
     * 多个产品上架一个储位的情况，在此处验证一下
     * @return void
     */
    public function testDoPutAwayWhenMultipleCommodityToOneStorage()
    {
        $commodity1 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $commodity2 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);

        // 整理清点数据
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1
        ]);
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();
        $item1 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity1->id,
            'count' => 30,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
        ]);
        $item2 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity2->id,
            'count' => 30,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
        ]);

        // 拿出来一个储位，整理上架数据
        $storage = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->where('allow_type', 'all')
            ->orderBy('id')
            ->first();

        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    'commodity_id' => $commodity1->id,
                    'SKU' => $commodity1->SKU,
                    'barCode' => $commodity1->barCode,
                    'storage_area' => Warehouse::AREA_STACK,
                    'container_id' => $storage->container_id,
                    'container_type' => $storage->container_type,
                    'count' => 30,
                    'maxcount' => '100',
                    'stocktake_item_id' => $item1->id,
                ],
                [
                    'commodity_id' => $commodity2->id,
                    'SKU' => $commodity2->SKU,
                    'barCode' => $commodity2->barCode,
                    'storage_area' => Warehouse::AREA_STACK,
                    'container_id' => $storage->container_id,
                    'container_type' => $storage->container_type,
                    'count' => 30,
                    'maxcount' => '100',
                    'stocktake_item_id' => $item2->id,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post(route('admin.warehouse-entries.do-put-away'), $requestData);
        $response->assertStatus(422);
        $this->assertEquals($response->json()['message'], "barCode：{$commodity1->barCode}、{$commodity2->barCode}，产品填写的储位是相同的，请进行检查");
    }

    /**
     * 上架的头程单有多个箱子， 不同的箱子里面有相同的产品
     * @return void
     */
    public function testDoPutAwayWhenMultipleBoxAndSameCommodity()
    {
        $commodity1 = factory(Commodity::class)->create();
        $commodity2 = factory(Commodity::class)->create();
        $commodity3 = factory(Commodity::class)->create();

        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        // 一号箱子，两个产品， 1， 和 2， 各10个
        $box1 = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
            'boxId' => 1,
        ]);
        $item1ForBox1 = factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity1->id,
            'count' => 10,
            'box_id' => $box1->id,
            'real_count' => 0,
            'mounted_count' => 0,
        ]);
        $item2ForBox1 = factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity2->id,
            'count' => 10,
            'box_id' => $box1->id,
            'real_count' => 0,
            'mounted_count' => 0,
        ]);

        // 二号箱子， 三个产品， 1,2,3 各10个
        $box2 = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
            'boxId' => 2,
        ]);
        $item1ForBox2 = factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity1->id,
            'count' => 10,
            'box_id' => $box2->id,
            'real_count' => 0,
            'mounted_count' => 0,
        ]);
        $item2ForBox2 = factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity2->id,
            'count' => 10,
            'box_id' => $box2->id,
            'real_count' => 0,
            'mounted_count' => 0,
        ]);
        $item3ForBox2 = factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity3->id,
            'count' => 10,
            'box_id' => $box2->id,
            'real_count' => 0,
            'mounted_count' => 0,
        ]);

        // 制作清点数据，
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();

        $item1 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity1->id,
            'count' => 30,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
            'box_id' => '1,2',
        ]);
        $item2 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity2->id,
            'count' => 20,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
            'box_id' => '1,2',
        ]);
        $item3 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity3->id,
            'count' => 10,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
            'box_id' => 2,
        ]);

        // 找三个密集区储位，准备上架使用
        $storage = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->where('allow_type', 'all')
            ->orderBy('id')
            ->limit(3)
            ->get();

        // 准备上架数据
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    'commodity_id' => $commodity1->id,
                    'SKU' => $commodity1->SKU,
                    'storage_area' => Warehouse::AREA_STACK,
                    'container_id' => $storage[0]->container_id,
                    'container_type' => $storage[0]->container_type,
                    'count' => 30,
                    'maxcount' => '100',
                    'stocktake_item_id' => $item1->id,
                ],
                [
                    'commodity_id' => $commodity2->id,
                    'SKU' => $commodity2->SKU,
                    'storage_area' => Warehouse::AREA_STACK,
                    'container_id' => $storage[1]->container_id,
                    'container_type' => $storage[1]->container_type,
                    'count' => 20,
                    'maxcount' => '100',
                    'stocktake_item_id' => $item2->id,
                ],
                [
                    'commodity_id' => $commodity3->id,
                    'SKU' => $commodity3->SKU,
                    'storage_area' => Warehouse::AREA_STACK,
                    'container_id' => $storage[2]->container_id,
                    'container_type' => $storage[2]->container_type,
                    'count' => 10,
                    'maxcount' => '100',
                    'stocktake_item_id' => $item3->id,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post(route('admin.warehouse-entries.do-put-away'), $requestData);
        $response->assertOk();

        $this->assertEquals(10, $item1ForBox1->refresh()->toArray()['real_count']);
        $this->assertEquals(20, $item1ForBox2->refresh()->toArray()['real_count']);
    }

    /**
     * 普通上架一个卡板区，查看能否上架成功，并且查看出入库日志是否正常
     * @group test-ordinary-tray-put-away
     */
    public function testDoPutAwayWhenOrdinaryTray()
    {
        $url = route('admin.warehouse-entries.do-put-away');

        // 拿取清点数据
        list($stockTakeId, $itemId) = $this->arrangeStockTakeData();

        $warehouseId = 1;
        // 整理新的头程数据
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => $warehouseId,
        ]);
        $warehouseEntryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
        ]);
        $warehouseEntryBoxItem = factory(InboundOrderBoxItem::class)->create([
            'box_id' => $warehouseEntryBox->id,
            'commodity_id' => $this->commodity1->id,
        ]);

        // 卡板区
        factory(WarehouseStorage::class)->create([
            'commodity_id' => null,
            'storage_area' => Warehouse::AREA_STACK,
            'warehouse_id' => $warehouseId,
            'container_id' => 11,
            'container_type' => Warehouse::CONTAINER_AREA_TYPE_TRAY
        ]);

        // 查找一个密集区储位
        $storage = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', $warehouseId)
            ->where('container_id', 11)
            ->orderBy('id')
            ->first();

        // 整理需要上架的商品数据
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTakeId,
            'shelves_data' => [
                [
                    'commodity_id' => $this->commodity1->id,
                    'SKU' => $this->commodity1->SKU,
                    'storage_area' => Warehouse::AREA_STACK,
                    'container_id' => $storage->container_id,
                    'container_type' => $storage->container_type,
                    'count' => 20,
                    'maxcount' => '20',
                    'stocktake_item_id' => $itemId,
                ]
            ],
        ];

        $response = $this->adminSignIn()->post($url, $requestData);

        // 查看下出入库日志
        $log = WarehouseInventoryLog::query()->orderByDesc('id')->first();
        // 出入库这里记载的应该就是卡板区了
        $this->assertEquals(Warehouse::CONTAINER_AREA_TYPE_TRAY, $log->container_type);
    }

    /**
     * 后续上架流通区相关的单元测试3
     * @test
     * @group test-follow-up-away-rack3-ok
     */
    public function testDoPutAwayWhenFollowUpRackWithStackNotFull()
    {
        // -------------- 测试异常情况 同一批上架，上了一部分流通区，一部分密集区，流通区未上满应该报错
        // 拿取清点数据
        list($stockTakeId, $itemId) = $this->arrangeStockTakeData();
        // 整理测试数据
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        // 拿一个流通区，一个密集区出来
        $storageRack = WarehouseStorage::query()
            ->whereNull('commodity_id')
            ->where([
                'warehouse_id' => 1,
                'storage_area' => Warehouse::AREA_RACK,
            ])
            ->first();

        $storageStack = WarehouseStorage::query()
            ->whereNull('commodity_id')
            ->where([
                'warehouse_id' => 1,
                'storage_area' => Warehouse::AREA_STACK,
            ])
            ->first();

        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTakeId,
            'shelves_data' => [
                [
                    'commodity_id' => $this->commodity1->id,
                    'SKU' => $this->commodity1->SKU,
                    'storage_area' => Warehouse::AREA_STACK,
                    'container_id' => $storageStack->container_id,
                    'count' => 12,
                    'maxcount' => '20',
                    'stocktake_item_id' => $itemId,
                ],
                [
                    'commodity_id' => $this->commodity1->id,
                    'SKU' => $this->commodity1->SKU,
                    'storage_area' => Warehouse::AREA_RACK,
                    'container_id' => $storageRack->container_id,
                    'count' => 8,
                    'maxcount' => '20',
                    'stocktake_item_id' => $itemId,
                ],
            ],
        ];
        $url = route('admin.warehouse-entries.do-put-away');
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertEquals($content['message'], "商品：{$this->commodity1->SKU} 发货区域为流通区首次上架流通区储位时必须放满");
    }

    /**
     * 后续上架流通区相关的单元测试2
     * @test
     * @group test-follow-up-away-rack2-ok
     */
    public function testDoPutAwayWhenFollowUpRackAlreadyExists()
    {
        // 拿取清点数据
        list($stockTakeId, $itemId) = $this->arrangeStockTakeData();
        // 整理测试数据
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        // -------------- 测试异常情况 此商品已经有流通区储位，不能开通新的流通区
        // 首先 清点的商品去流通区区占个储位，然后再尝试上架流通区试试
        $storageRack1 = WarehouseStorage::query()
            ->whereNull('commodity_id')
            ->where([
                'warehouse_id' => 1,
                'storage_area' => Warehouse::AREA_RACK,
            ])
            ->first();
        $storageRack1->commodity_id = $this->commodity1->id;
        $storageRack1->save();

        // 查找一个流通区储位准备开始上架
        $storageRack2 = WarehouseStorage::query()
            ->whereNull('commodity_id')
            ->where([
                'warehouse_id' => 1,
                'storage_area' => Warehouse::AREA_RACK,
            ])
            ->first();

        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTakeId,
            'shelves_data' => [
                [
                    'commodity_id' => $this->commodity1->id,
                    'SKU' => $this->commodity1->SKU,
                    'storage_area' => Warehouse::AREA_RACK,
                    'container_id' => $storageRack2->container_id,
                    'count' => 20,
                    'maxcount' => '20',
                    'stocktake_item_id' => $itemId,
                ]
            ],
        ];
        $url = route('admin.warehouse-entries.do-put-away');
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertEquals($content['message'], "SKU：{$this->commodity1->SKU} 单个商品只能占用一个流通区储位");

        // 继续尝试一种新的情况，继续往已上架的流通区上， 正常来说是能上上去的，
        // 只要容量不超就没事，
        // 但是现在 突然某种超自然因素介入，商品的发货区域变成了密集区，那么此时防止脏数据扩大，应该不能上架
        $commodityArea = CommodityWarehouse::query()
            ->where(["commodity_id" => $this->commodity1->id, 'warehouse_id' => 1])
            ->first();
        $commodityArea->storage_area = Warehouse::AREA_STACK;
        $commodityArea->save();

        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTakeId,
            'shelves_data' => [
                [
                    'commodity_id' => $this->commodity1->id,
                    'SKU' => $this->commodity1->SKU,
                    'storage_area' => Warehouse::AREA_RACK,
                    'container_id' => $storageRack1->container_id,
                    'count' => 20,
                    'maxcount' => '20',
                    'stocktake_item_id' => $itemId,
                ]
            ],
        ];
        $url = route('admin.warehouse-entries.do-put-away');
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertEquals($content['message'], "商品：{$this->commodity1->SKU} 发货区域为密集区只能上架密集区储位");
    }

    /**
     * 后续上架流通区相关的单元测试4
     * @test
     * @group test-follow-up-away-rack4-ok
     */
    public function testDoPutAwayWhenFollowUpRackNotExists()
    {
        // 拿取清点数据
        list($stockTakeId, $itemId) = $this->arrangeStockTakeData();
        // 整理测试数据
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        $storageStack = WarehouseStorage::query()
            ->whereNull('commodity_id')
            ->where([
                'warehouse_id' => 1,
                'storage_area' => Warehouse::AREA_STACK,
            ])
            ->first();
        $storageStack->commodity_id = $this->commodity1->id;
        $storageStack->save();

        //发货区域为流通区
        $commodityWarehouseInfo = CommodityWarehouse::query()->where([
            'warehouse_id' => 1,
            'commodity_id' => $this->commodity1->id,
        ])->first();
        $commodityWarehouseInfo->storage_area = Warehouse::AREA_RACK;
        $commodityWarehouseInfo->save();

        //流通区储位已不存在，则可再上架一个流通区储位
        $storageCommodityRack = WarehouseStorage::query()
            ->where([
                'warehouse_id' => 1,
                'storage_area' => Warehouse::AREA_RACK,
                'commodity_id' => $this->commodity1->id,
            ])
            ->first();

        if (!$storageCommodityRack) {
            // 查找一个流通区储位准备开始上架
            $storageRack = WarehouseStorage::query()
                ->whereNull('commodity_id')
                ->where([
                    'warehouse_id' => 1,
                    'storage_area' => Warehouse::AREA_RACK,
                ])
                ->first();

            $requestData = [
                'id' => $entry->id,
                'stocktake_id' => $stockTakeId,
                'shelves_data' => [
                    [
                        'commodity_id' => $this->commodity1->id,
                        'SKU' => $this->commodity1->SKU,
                        'storage_area' => Warehouse::AREA_RACK,
                        'container_id' => $storageRack->container_id,
                        'count' => 20,
                        'maxcount' => '20',
                        'stocktake_item_id' => $itemId,
                    ]
                ],
            ];
            $url = route('admin.warehouse-entries.do-put-away');
            $response = $this->adminSignIn()->post($url, $requestData);
            $content = json_decode($response->content(), true);
            $response->assertStatus(200);
        }
    }

    /**
     * 后续上架流通区相关的单元测试1
     * @test
     * @group test-follow-up-away-rack1-ok
     */
    public function testDoPutAwayWhenFollowUpRackWithStackExists()
    {
        // 拿取清点数据
        list($stockTakeId, $itemId) = $this->arrangeStockTakeData();
        // 整理测试数据
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        // -------------- 测试异常情况 此商品已经有密集区储位，不可以上架流通区
        // 首先 清点的商品去密集区占个储位，然后再尝试上架流通区试试（存在流通区储位，则不能再上架流通区储位）
        $storageStack = WarehouseStorage::query()
            ->whereNull('commodity_id')
            ->where([
                'warehouse_id' => 1,
                'storage_area' => Warehouse::AREA_RACK,
            ])
            ->first();
        $storageStack->commodity_id = $this->commodity1->id;
        $storageStack->save();
        $storageStack = WarehouseStorage::query()
            ->whereNull('commodity_id')
            ->where([
                'warehouse_id' => 1,
                'storage_area' => Warehouse::AREA_STACK,
            ])
            ->first();
        $storageStack->commodity_id = $this->commodity1->id;
        $storageStack->save();

        // 查找一个流通区储位准备开始上架
        $storageRack = WarehouseStorage::query()
            ->whereNull('commodity_id')
            ->where([
                'warehouse_id' => 1,
                'storage_area' => Warehouse::AREA_RACK,
            ])
            ->first();

        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTakeId,
            'shelves_data' => [
                [
                    'commodity_id' => $this->commodity1->id,
                    'SKU' => $this->commodity1->SKU,
                    'storage_area' => Warehouse::AREA_RACK,
                    'container_id' => $storageRack->container_id,
                    'count' => 20,
                    'maxcount' => '20',
                    'stocktake_item_id' => $itemId,
                ]
            ],
        ];
        $url = route('admin.warehouse-entries.do-put-away');
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertEquals($content['message'], "SKU：{$this->commodity1->SKU}，此商品已经有一个流通区储位，不可以再上架流通区");
    }

    /**
     * 商品首次上架之前，发货区域就已经存在，这时候验证一系列操作是否可行
     * @test
     * @group test-first-put-but-commodity-area-not-empty
     * @return void
     */
    public function testDoPutAwayWhenFirstPutButCommodityAreaNotEmpty()
    {
        // 首先给基础数据整理一下，
        // 拿取清点数据
        list($stockTakeId, $itemId) = $this->arrangeStockTakeData();
        // 开始进行上架操作
        // 整理测试数据
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        // -------------- 第一种情况 -------------
        // 测试商品首次上架之前， 就已经存在发货区域，并且发货区域是密集区，那么测试一下是否会报错
        // 查找一个空的流通区储位
        $storage = WarehouseStorage::query()
            ->where('warehouse_id', 1)
            ->whereNull('commodity_id')
            ->where('storage_area', Warehouse::AREA_RACK)
            ->first();

        $commodityArea = CommodityWarehouse::query()
            ->where(["commodity_id" => $this->commodity1->id, 'warehouse_id' => 1])
            ->first();
        $commodityArea->storage_area = Warehouse::AREA_STACK;
        $commodityArea->save();

        // 上架一个不存在的储位
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTakeId,
            'shelves_data' => [
                [
                    'commodity_id' => $this->commodity1->id,
                    'SKU' => $this->commodity1->SKU,
                    'storage_area' => Warehouse::AREA_RACK,
                    'container_id' => $storage->container_id,
                    'count' => 20,
                    'maxcount' => '20',
                    'stocktake_item_id' => $itemId,
                ]
            ],
        ];
        $url = route('admin.warehouse-entries.do-put-away');
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertEquals($content['message'], "SKU：{$this->commodity1->SKU} 发货区域为密集区只能上架密集区储位");

        // 测试另外一种情况， 如果首次上架要上架密集区， 但是发货区域是流通区，查看是否会报错
        $commodityArea->storage_area = Warehouse::AREA_RACK;
        $commodityArea->save();

        // 找一个新储位
        $storage = WarehouseStorage::query()
            ->where('warehouse_id', 1)
            ->whereNull('commodity_id')
            ->where('storage_area', Warehouse::AREA_STACK)
            ->first();
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTakeId,
            'shelves_data' => [
                [
                    'commodity_id' => $this->commodity1->id,
                    'SKU' => $this->commodity1->SKU,
                    'storage_area' => Warehouse::AREA_STACK,
                    'container_id' => $storage->container_id,
                    'count' => 20,
                    'maxcount' => '20',
                    'stocktake_item_id' => $itemId,
                ]
            ],
        ];
        $url = route('admin.warehouse-entries.do-put-away');
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertEquals($content['message'], "商品：{$this->commodity1->SKU} 发货区域为流通区首次上架流通区储位时必须放满");
    }

    /**
     * 商品首次上架，发货区域不存在，但用户配置了密集区独占，验证：1， 不能上架到流通区；2，上架到密集区，且会设置发货区域为密集区
     * @group test-first-put-but-commodity-area-is-empty-but-user-belong-stack
     */
    public function testDoPutAwayWhenFirstPutWithUserBelongStack()
    {
        // 首先给基础数据整理一下，
        // 拿取清点数据
        list($stockTakeId, $itemId) = $this->arrangeStockTakeData();
        // 开始进行上架操作
        // 整理测试数据
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);

        // 用户独占密集区配置
        Config::set('stack_storage', [
            'open' => true,
            $this->commodity1->user_id => [
                1 => [
                    'start' => 80,
                    'end' => 90,
                ]
            ]
        ]);

        // ---- 1: 配置了独占密集区的情况下，不能上架到流通区储位-----
        $containerRack = WarehouseStorage::query()
            ->where('warehouse_id', 1)
            ->whereNull('commodity_id')
            ->where('storage_area', Warehouse::AREA_RACK)
            ->first();
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTakeId,
            'shelves_data' => [
                [
                    'commodity_id' => $this->commodity1->id,
                    'SKU' => $this->commodity1->SKU,
                    'storage_area' => Warehouse::AREA_RACK,
                    'container_id' => $containerRack->container_id,
                    'count' => 20,
                    'maxcount' => '20',
                    'stocktake_item_id' => $itemId,
                ]
            ],
        ];
        $url = route('admin.warehouse-entries.do-put-away');
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertEquals($content['message'], "用户{$this->commodity1->user_id}只能上架到密集区的80-90储位");

        // 2, 上架到密集区储位，且会设置发货区域为密集区
        $containerStack = WarehouseStorage::query()
            ->where('warehouse_id', 1)
            ->whereNull('commodity_id')
            ->where('storage_area', Warehouse::AREA_STACK)
            ->where('container_id', '>', 80)
            ->where('container_id', '<', 90)
            ->first();
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTakeId,
            'shelves_data' => [
                [
                    'commodity_id' => $this->commodity1->id,
                    'SKU' => $this->commodity1->SKU,
                    'storage_area' => Warehouse::AREA_STACK,
                    'container_id' => $containerStack->container_id,
                    'count' => 20,
                    'maxcount' => '20',
                    'stocktake_item_id' => $itemId,
                ]
            ],
        ];
        $url = route('admin.warehouse-entries.do-put-away');
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertStatus(200);
        $this->assertEquals(Warehouse::AREA_STACK, Commodity::getOutboundAreaStatic($this->commodity1->id, 1));
    }

    /**
     * 走清点上架， 查看基本验证的情况
     * @group test-warehouse-entry-first-put-away-validate
     */
    public function testDoPutAwayWhenFirstPutValidate()
    {
        // -------------- 测试异常参数的验证情况
        // 拿取清点数据
        list($stockTakeId, $itemId) = $this->arrangeStockTakeData();
        // 整理测试数据
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        // 拿一个流通区，一个密集区出来
        $storageRack = WarehouseStorage::query()
            ->whereNull('commodity_id')
            ->where([
                'warehouse_id' => 1,
                'storage_area' => Warehouse::AREA_RACK,
            ])
            ->first();

        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTakeId,
            'shelves_data' => [
                [
                    'commodity_id' => $this->commodity1->id,
                    'SKU' => $this->commodity1->SKU,
                    'storage_area' => Warehouse::AREA_STACK,
                    'container_id' => $storageRack->container_id,
                    'count' => 12,
                    'maxcount' => '20',
                ],
            ],
        ];
        $url = route('admin.warehouse-entries.do-put-away');
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertEquals($content['message'], '清点详情字段必须填写');

        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTakeId,
            'shelves_data' => [
                [
                    'commodity_id' => $this->commodity1->id,
                    'SKU' => $this->commodity1->SKU,
                    'storage_area' => Warehouse::AREA_STACK,
                    'container_id' => $storageRack->container_id,
                    'count' => 12,
                    'maxcount' => '20',
                    'stocktake_item_id' => 333333333
                ],
            ],
        ];
        $url = route('admin.warehouse-entries.do-put-away');
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertEquals($content['message'], '清点详情 参数不合法。');

        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTakeId,
            'shelves_data' => [
                [
                    'commodity_id' => $this->commodity1->id,
                    'SKU' => $this->commodity1->SKU,
                    'storage_area' => Warehouse::AREA_RACK,
                    'container_id' => $storageRack->container_id,
                    'count' => 20,
                    'maxcount' => '20',
                    'stocktake_item_id' => 123
                ],
            ],
        ];
        $url = route('admin.warehouse-entries.do-put-away');
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertEquals($content['message'], '清点详情不存在');


        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();

        $item2 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $this->commodity1,
            'count' => 20,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
        ]);
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTakeId,
            'shelves_data' => [
                [
                    'commodity_id' => $this->commodity1->id,
                    'SKU' => $this->commodity1->SKU,
                    'storage_area' => Warehouse::AREA_RACK,
                    'container_id' => $storageRack->container_id,
                    'count' => 20,
                    'maxcount' => '20',
                    'stocktake_item_id' => $item2->id,
                ],
            ],
        ];
        $url = route('admin.warehouse-entries.do-put-away');
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertEquals($content['message'], '清点详情和清点单对应不上');
    }

    /**
     * 商品首次上架， 发货区域不存在，直接上架密集区，且会设置发货区域为密集区
     * @test
     * @group test-warehouse_entry-first-put-away-stack-test
     */
    public function testDoPutAwayWhenFirstPutToStack()
    {
        // 首先给基础数据整理一下，
        // 拿取清点数据
        list($stockTakeId, $itemId) = $this->arrangeStockTakeData();
        // 开始进行上架操作
        // 整理测试数据
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        // 找一个空的密集区储位，直接上架密集区
        $storage = WarehouseStorage::query()
            ->where('warehouse_id', 1)
            ->whereNull('commodity_id')
            ->where('storage_area', Warehouse::AREA_STACK)
            ->first();

        // 直接上架密集区
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTakeId,
            'shelves_data' => [
                [
                    'commodity_id' => $this->commodity1->id,
                    'SKU' => $this->commodity1->SKU,
                    'storage_area' => Warehouse::AREA_STACK,
                    'container_id' => $storage->container_id,
                    'count' => 20,
                    'maxcount' => '20',
                    'stocktake_item_id' => $itemId,
                ]
            ],
        ];
        $url = route('admin.warehouse-entries.do-put-away');
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertOk();
        // 查看下商品的发货区域
        $warehouseArea = CommodityWarehouse::query()
            ->where([
                'commodity_id' => $this->commodity1->id,
                'warehouse_id' => 1,
            ])->first();
        $this->assertEquals(Warehouse::AREA_STACK, $warehouseArea->storage_area);
    }

    /**
     * @test
     * @group test-warehouse_entry-first-put-away-test
     * @return void
     */
    public function testDoPutAwayWhenFirstPut()
    {
        // 拿取清点数据
        list($stockTakeId, $itemId) = $this->arrangeStockTakeData();
        $stockTake = InboundOrderStocktake::query()->find($stockTakeId);
        // 开始进行上架操作
        // 整理测试数据
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'user_id' => 80000,
        ]);

        // 上架一个不存在的储位
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTakeId,
            'shelves_data' => [
                [
                    'commodity_id' => $this->commodity1->id,
                    'SKU' => $this->commodity1->SKU,
                    'storage_area' => Warehouse::AREA_RACK,
                    'container_id' => 10000000,
                    'count' => 20,
                    'maxcount' => '20',
                    'stocktake_item_id' => $itemId,
                ]
            ],
        ];
        $url = route('admin.warehouse-entries.do-put-away');
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertEquals('储位：10000000 不存在', $content['message']);

        // 如果要上架的储位已经有其他商品了， 那么查看会怎么报错
        // 查找一个流通区储位
        $storage = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_RACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->first();
        $storage->commodity_id = factory(Commodity::class)->create()->id;
        $storage->save();
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTakeId,
            'shelves_data' => [
                [
                    'commodity_id' => $this->commodity1->id,
                    'SKU' => $this->commodity1->SKU,
                    'storage_area' => Warehouse::AREA_RACK,
                    'container_id' => $storage->container_id,
                    'count' => 20,
                    'maxcount' => '20',
                    'stocktake_item_id' => $itemId,
                ]
            ],
        ];
        $url = route('admin.warehouse-entries.do-put-away');
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertEquals('储位：' . $storage->container_id . ' 已被其它商品占用', $content['message']);

        // 首次上架，上架数量超过储位最大容量，查看怎么报错
        // 查找一个流通区储位
        $storage = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_RACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->first();
        $storage->maxcount = 1;
        $storage->save();
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTakeId,
            'shelves_data' => [
                [
                    'commodity_id' => $this->commodity1->id,
                    'SKU' => $this->commodity1->SKU,
                    'storage_area' => Warehouse::AREA_RACK,
                    'container_id' => $storage->container_id,
                    'count' => 20,
                    'maxcount' => '1',
                    'stocktake_item_id' => $itemId,
                ]
            ],
        ];
        $url = route('admin.warehouse-entries.do-put-away');
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertEquals('储位：' . $storage->container_id . ' 当前容量已超最大容量', $content['message']);

        // 正式上架
        // 查找一个流通区储位
        $storage = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_RACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->first();
        // 整理需要上架的商品数据
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTakeId,
        ];
        $shelvesData = [
            [
                'commodity_id' => $this->commodity1->id,
                'SKU' => $this->commodity1->SKU,
                'storage_area' => $storage->storage_area,
                'container_id' => $storage->container_id,
                'count' => 20,
                'maxcount' => '20',
                'stocktake_item_id' => $itemId,
            ]
        ];
        $requestData['shelves_data'] = $shelvesData;

        $url = route('admin.warehouse-entries.do-put-away');
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();
        // 首次上架成功，查看一些相关数据是否成功写入
        // 首先查看储位是否被占用
        $storage->refresh();
        $this->assertEquals($this->commodity1->id, $storage->commodity_id);
        $this->assertEquals(20, $storage->maxcount);
        $this->assertEquals(20, $storage->total_mounted_count);
        // 查看出入库日志是否有问题
        $log = WarehouseInventoryLog::query()
            ->where('warehouse_id', $storage->warehouse_id)
            ->where('container_id', $storage->container_id)
            ->orderBy('id', 'desc')
            ->first();
        // 批次是否成功被创建
        $warehouseStorageCommodity = WarehouseStorageBoxCommodity::query()
            ->where('container_id', $storage->container_id)
            ->where('commodity_id', $this->commodity1->id)
            ->first();

        if (empty($warehouseStorageCommodity)) {
            throw new \Exception('批次创建失败');
        }
        // 批次数据是否正确
        $this->assertEquals('warehouse-entry', $warehouseStorageCommodity->source);
        $this->assertEquals(20, $warehouseStorageCommodity->count);
        $this->assertEquals($warehouseStorageCommodity->source_id, $entry->id);

        // 查看箱子数据是否正常写入
        $storage->refresh();
        $box = WarehouseStorageBox::query()->where('container_id', $storage->id)->first();
        if (empty($box)) {
            throw new \Exception('创建箱子失败');
        }
        $this->assertEquals($box->tracking_no, 'commodity-' . $storage->commodity_id);
        $this->assertEquals($box->tracking_no, 'commodity-' . $warehouseStorageCommodity->commodity_id);
        $this->assertEquals($box->id, $warehouseStorageCommodity->box_id);

        // 查看批次数据是否写入
        $batch = PutawayWarehouseStorageBatch::query()->where([
            'source' => InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
            'source_id' => $entry->id,
        ])->first();
        $this->assertNotNull($batch);
        $this->assertEquals('80000', $batch->user_id);
        $this->assertEquals('1', $batch->warehouse_id);

        // 老批次的 批次id查看是否插入
        $this->assertEquals($warehouseStorageCommodity->storage_batch_id, $batch->id);


        // 查看批次详情是否写入
        $batchItem = $batch->getCommodityBatch($storage->commodity_id);
        $this->assertNotNull($batchItem);
        $this->assertNotNull($batchItem->currency);

        // 查看下储位历史是否正常创建
        $history = $storage->currentHistory();
        $this->assertNotNull($history);
        $this->assertEquals(WarehouseStorage::TYPE_BOX, $history->type);
        $this->assertEquals(80000, $history->user_id);
        $this->assertEquals(InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY, $history->source);
        $this->assertEquals('USD', $history->currency);

        // 查看发货区域表是否正常创建
        $warehouseCommodityArea = CommodityWarehouse::query()
            ->where('commodity_id', $this->commodity1->id)
            ->where('warehouse_id', 1)
            ->first();
        if (empty($warehouseCommodityArea)) {
            throw new \Exception('生成发货区域失败');
        }
        $this->assertEquals(Warehouse::AREA_RACK, $warehouseCommodityArea->storage_area);

        /**
         * 首次上架成功，继续测试后续上架
         */
        // 整理新的头程数据
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        // 查找一个密集区储位
        $storage = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->first();
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();

        $item2 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $this->commodity1,
            'count' => 20,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
        ]);
        // 整理需要上架的商品数据
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
        ];
        $shelvesData = [
            [
                'commodity_id' => $this->commodity1->id,
                'SKU' => $this->commodity1->SKU,
                'storage_area' => $storage->storage_area,
                'container_id' => $storage->container_id,
                'count' => 20,
                'maxcount' => '30',
                'stocktake_item_id' => $item2->id,
            ]
        ];
        $stockTake->refresh();
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();

        $requestData['shelves_data'] = $shelvesData;

        $url = route('admin.warehouse-entries.do-put-away');
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();
        // 首先查看储位是否被占用
        $storage->refresh();
        $this->assertEquals($this->commodity1->id, $storage->commodity_id);
        $this->assertEquals(30, $storage->maxcount);
        $this->assertEquals(20, $storage->total_mounted_count);
        // 批次是否成功被创建
        $warehouseStorageCommodity = WarehouseStorageBoxCommodity::query()
            ->where('container_id', $storage->container_id)
            ->where('commodity_id', $this->commodity1->id)
            ->first();

        if (empty($warehouseStorageCommodity)) {
            throw new \Exception('批次创建失败');
        }
        // 批次数据是否正确
        $this->assertEquals('warehouse-entry', $warehouseStorageCommodity->source);
        $this->assertEquals(20, $warehouseStorageCommodity->count);
        $this->assertEquals($warehouseStorageCommodity->source_id, $entry->id);

        // 查看发货区域表是否正常创建
        $warehouseCommodityArea = CommodityWarehouse::query()
            ->where('commodity_id', $this->commodity1->id)
            ->where('warehouse_id', 1)
            ->first();
        $this->assertEquals(Warehouse::AREA_RACK, $warehouseCommodityArea->storage_area);

        /**
         * 测试同一密集区，继续上架
         */
        // 整理新的头程数据
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();

        $item = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $this->commodity1,
            'count' => 20,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
        ]);
        // 沿用之前密集区储位
        // 整理需要上架的商品数据
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
        ];
        $shelvesData = [
            [
                'commodity_id' => $this->commodity1->id,
                'SKU' => $this->commodity1->SKU,
                'storage_area' => $storage->storage_area,
                'container_id' => $storage->container_id,
                'count' => 20,
                'maxcount' => '40',
                'stocktake_item_id' => $item->id,
            ]
        ];
        $requestData['shelves_data'] = $shelvesData;

        $stockTake->refresh();
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();

        $url = route('admin.warehouse-entries.do-put-away');
        $this->adminSignIn()->post($url, $requestData)->assertOk();
        // 首先查看储位是否被占用
        $storage->refresh();
        $this->assertEquals($this->commodity1->id, $storage->commodity_id);
        $this->assertEquals(40, $storage->maxcount);
        $this->assertEquals(40, $storage->total_mounted_count);
        // 批次是否成功被创建
        $warehouseStorageCommodity = WarehouseStorageBoxCommodity::query()
            ->where('container_id', $storage->container_id)
            ->where('commodity_id', $this->commodity1->id)
            ->orderBy('id', 'desc')
            ->first();

        if (empty($warehouseStorageCommodity)) {
            throw new \Exception('批次创建失败');
        }
        // 批次数据是否正确
        $this->assertEquals('warehouse-entry', $warehouseStorageCommodity->source);
        $this->assertEquals(20, $warehouseStorageCommodity->count);
        $this->assertEquals($warehouseStorageCommodity->source_id, $entry->id);

        // 查看发货区域表是否正常创建
        $warehouseCommodityArea = CommodityWarehouse::query()
            ->where('commodity_id', $this->commodity1->id)
            ->where('warehouse_id', 1)
            ->first();
        $this->assertEquals(Warehouse::AREA_RACK, $warehouseCommodityArea->storage_area);
    }

    /**
     * 走清点上架流程，看下item_real_count 是否正确更新，情况1
     * @test
     * @group test-warehouse-entry-item-real-count-ok1
     * @group zpc-test-231227
     */
    public function testDoPutAwayWhenItemRealCountUpdate()
    {
        // 首先给基础数据整理一下，
        // 拿取清点数据
        list($stockTakeId, $itemId) = $this->arrangeStockTakeData();
        // 开始进行上架操作
        // 整理测试数据
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);

        $containerRack = WarehouseStorage::query()
            ->where('warehouse_id', 1)
            ->whereNull('commodity_id')
            ->where('storage_area', Warehouse::AREA_RACK)
            ->first();
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTakeId,
            'shelves_data' => [
                [
                    'commodity_id' => $this->commodity1->id,
                    'SKU' => $this->commodity1->SKU,
                    'storage_area' => Warehouse::AREA_RACK,
                    'container_id' => $containerRack->container_id,
                    'count' => 20,
                    'maxcount' => '40',
                    'stocktake_item_id' => $itemId,
                ]
            ],
        ];
        $url = route('admin.warehouse-entries.do-put-away');
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();

        // 查看下real_count 是否成功更新
        $entry->refresh();
        $this->assertEquals(20, $entry->item_real_count);

        // 在此上架一次，看下real_count 是否成功更新
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();

        $item2 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $this->commodity1,
            'count' => 20,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
        ]);
        $requestData['stocktake_id'] = $stockTake->id;
        $requestData['shelves_data'][0]['stocktake_item_id'] = $item2->id;

        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();
        $entry->refresh();
        $this->assertEquals(40, $entry->item_real_count);
    }

    /**
     * 走清点上架流程，看下item_real_count 是否正确更新，情况2，一次清点上架多个商品
     * @test
     * @group test-warehouse-entry-item-real-count-ok
     * @group zpc-test-231227
     */
    public function testDoPutAwayWhenItemRealCountUpdateWithMultipleCommodity()
    {
        // 开始进行上架操作
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();

        $commodity1 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $commodity2 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $item1 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity1->id,
            'count' => 20,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
        ]);
        $item2 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity2->id,
            'count' => 20,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
        ]);

        // 整理测试数据
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);

        $containerRack1 = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => 1000,
        ]);
        $containerRack2 = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => 1001,
        ]);

        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    'commodity_id' => $commodity1->id,
                    'SKU' => $commodity1->SKU,
                    'storage_area' => Warehouse::AREA_RACK,
                    'container_id' => $containerRack1->container_id,
                    'count' => 20,
                    'maxcount' => '40',
                    'stocktake_item_id' => $item1->id,
                ],
                [
                    'commodity_id' => $commodity2->id,
                    'SKU' => $commodity2->SKU,
                    'storage_area' => Warehouse::AREA_RACK,
                    'container_id' => $containerRack2->container_id,
                    'count' => 20,
                    'maxcount' => '40',
                    'stocktake_item_id' => $item2->id,
                ]
            ],
        ];
        $url = route('admin.warehouse-entries.do-put-away');
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();

        // 查看下real_count 是否成功更新
        $entry->refresh();
        $this->assertEquals(40, $entry->item_real_count);
    }

    /**
     * 走清点上架流程，清点有个产品数量为0，进行上架看是否成功
     * @test
     * @group test-warehouse-entry-item-count-zero-ok
     * @group zpc-test-231227
     */
    public function testDoPutAwayWhenItemCountZero()
    {
        // 开始进行上架操作
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();

        $commodity1 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $commodity2 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        //其中一个产品清点数量为0
        $item1 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity1->id,
            'count' => 0,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
        ]);
        $item2 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity2->id,
            'count' => 20,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
        ]);

        // 整理测试数据
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);

        $containerRack1 = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => 1000,
        ]);
        $containerRack2 = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => 1001,
        ]);

        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    'commodity_id' => $commodity2->id,
                    'SKU' => $commodity2->SKU,
                    'storage_area' => Warehouse::AREA_RACK,
                    'container_id' => $containerRack2->container_id,
                    'count' => 20,
                    'maxcount' => '40',
                    'stocktake_item_id' => $item2->id,
                ]
            ],
        ];
        $url = route('admin.warehouse-entries.do-put-away');
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();

        // 查看下real_count 是否成功更新
        $entry->refresh();
        $this->assertEquals(20, $entry->item_real_count);
    }

    public function testIndexWhenNoFilterLimited3Months(): void
    {
        $recentCommodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $recentEntry = $this->createInboundOrderWithCommodity($recentCommodity);

        $oldCommodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $oldEntry = $this->createInboundOrderWithCommodity($oldCommodity, [
            'created_at' => now()->subMonths(4),
            'updated_at' => now()->subMonths(4),
        ]);

        $response = $this->adminSignIn()
            ->get(route('admin.warehouse-entries.index', [
                'warehouseId' => 1,
            ]));

        $response->assertSee((string)$recentEntry->id)
            ->assertDontSee((string)$oldEntry->id);
    }

    public function testIndexWhenSkuFilterNotLimited3Months(): void
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'SKU' => 'SKU-SEARCH-ADMIN-01',
        ]);
        $oldEntry = $this->createInboundOrderWithCommodity($commodity, [
            'created_at' => now()->subMonths(4),
            'updated_at' => now()->subMonths(4),
        ]);

        $response = $this->adminSignIn()
            ->get(route('admin.warehouse-entries.index', [
                'warehouseId' => 1,
                'multiSkuOrBarCode' => $commodity->SKU,
            ]));

        $response->assertSee((string)$oldEntry->id);
    }

    private function createInboundOrderWithCommodity(Commodity $commodity, array $entryOverrides = []): InboundOrder
    {
        $inboundOrder = factory(InboundOrder::class)->create(array_merge([
            'user_id' => $commodity->user_id,
            'warehouse_id' => 1,
        ], $entryOverrides));

        $box = factory(InboundOrderBox::class)->create([
            'entry_id' => $inboundOrder->id,
        ]);

        factory(InboundOrderBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $commodity->id,
        ]);

        return $inboundOrder;
    }

    private function getStockTakeBoxData($entry, $warehouseEntryBoxs)
    {
        $userId = 80000;
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
            'source' => InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT,
            'source_id' => $entry->id,
            'is_transport' => true,
            'load_type' => $entry->load_type,
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();

        //清点箱子
        $returnBoxItem = [];
        foreach ($warehouseEntryBoxs as $box) {
            $stockTakeBoxItem = factory(InboundOrderStocktakeBox::class)->create([
                'stocktake_id' => $stockTake->id,
                'user_id' => $userId,
                'box_id' => $box->id,
            ]);
            $returnBoxItem[] = $stockTakeBoxItem;
        }
        return [$stockTake, $returnBoxItem];
    }

    private function getEntryData($boxNum = 3, $oneBoxItemCount = 2, $isTruck = false, $isOfficialShipper = false, $entryType = InboundOrder::TYPE_EXPRESS, $hasLiveUnloadingCharge = false, $containerStandard = '', $arrivedTruckCount = 0)
    {
        // 整理测试数据
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'is_transport' => true,
            'is_truck' => $isTruck,
            'entry_type' => $entryType,
            'is_official_shipper' => $isOfficialShipper,
            'has_live_unloading_charge' => $hasLiveUnloadingCharge,
            'container_standard' => $containerStandard,
            'arrived_truck_count' => $arrivedTruckCount
        ]);
        $entry->state = $entryType == InboundOrder::TYPE_EXPRESS ? InboundOrder::STATE_SHIPPING : InboundOrder::STATE_RESERVED;
        $entry->save();
        $warehouseEntryBoxs = factory(InboundOrderBox::class, $boxNum)->create([
            'entry_id' => $entry->id,
            'state' => InboundOrderBox::STATE_WAIT,
        ]);
        foreach ($warehouseEntryBoxs as $box) {
            factory(InboundOrderBoxItem::class)->create([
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

    /**
     * 退仓批量上架，单个商品上架多个储位出现问题
     * @test
     * @group batch-return-plan-shelves-error
     */
    public function testDoPutAwayWhenBatchReturnPlanShelvesError()
    {
        $this->artisan('migrate');
        $this->mock('message_server', function (MockInterface $mock) {
            $mock->shouldReceive('createMessage')->withAnyArgs()->andReturn([]);
        });
        // 整理一下数据
        $userId = 80000;
        $warehouseId = 1;
        // 一个产品
        $commodity1 = factory(Commodity::class)->create([
            'user_id' => $userId,
        ]);

        // 两个退仓计划
        $returnPlan1 = factory(ReturnPlanEntry::class)->create([
            'user_id' => $userId,
            'warehouse_id' => $warehouseId,
        ]);
        $returnPlan2 = factory(ReturnPlanEntry::class)->create([
            'user_id' => $userId,
            'warehouse_id' => $warehouseId,
        ]);

        // 两个退仓箱子
        $returnPlanBox1 = factory(ReturnPlanEntryBox::class)->create([
            'entry_id' => $returnPlan1->id,
            'trackingNumber' => 'returnPlanBox1',
        ]);
        $returnPlanBox2 = factory(ReturnPlanEntryBox::class)->create([
            'entry_id' => $returnPlan2->id,
            'trackingNumber' => 'returnPlanBox2',
        ]);

        // 两个箱子详情
        $returnPlanBoxItem1 = factory(ReturnPlanEntryBoxItem::class)->create([
            'count' => 1,
            'commodity_id' => $commodity1->id,
            'box_id' => $returnPlanBox1->id,
        ]);

        $returnPlanBoxItem2 = factory(ReturnPlanEntryBoxItem::class)->create([
            'count' => 10,
            'commodity_id' => $commodity1->id,
            'box_id' => $returnPlanBox2->id,
        ]);

        // 两个清点单
        $stockTake1 = factory(InboundOrderStocktake::class)->create([
            'status' => 'printed',
            'source' => InboundOrderStocktake::SOURCE_TYPE_RETURN_PLAN,
            'source_id' => $returnPlan1->id,
            'user_id' => $userId,
            'is_robot_job' => false,
        ]);
        $stockTake2 = factory(InboundOrderStocktake::class)->create([
            'status' => 'printed',
            'source' => InboundOrderStocktake::SOURCE_TYPE_RETURN_PLAN,
            'source_id' => $returnPlan2->id,
            'user_id' => $userId,
            'is_robot_job' => false,
        ]);

        // 两个清点详情
        $stockTakeItem1 = factory(InboundOrderStocktakeItem::class)->create([
            'stocktake_id' => $stockTake1->id,
            'commodity_id' => $returnPlanBoxItem1->commodity_id,
            'warehouse_id' => $warehouseId,
            'count' => $returnPlanBoxItem1->count,
            'user_id' => $userId,
            'box_id' => $returnPlanBoxItem1->box_id,
            'put_item_count' => 0,
        ]);
        $stockTakeItem2 = factory(InboundOrderStocktakeItem::class)->create([
            'stocktake_id' => $stockTake2->id,
            'commodity_id' => $returnPlanBoxItem2->commodity_id,
            'warehouse_id' => $warehouseId,
            'count' => $returnPlanBoxItem2->count,
            'user_id' => $userId,
            'box_id' => $returnPlanBoxItem2->box_id,
            'put_item_count' => 0,
        ]);

        // 整理出来两个储位 来进行上架
        $storage = WarehouseStorage::query()
            ->where([
                'warehouse_id' => $warehouseId,
                'storage_area' => Warehouse::AREA_STACK,
            ])->whereNull('commodity_id')
            ->limit(2)
            ->get();

        // 整理上架数据
        $requestData = [
            'shelves_data' => [
                [
                    'commodity_id' => $commodity1->id,
                    'container_id' => $storage[0]->container_id,
                    'count' => 1,
                    'maxcount' => 1,
                    'SKU' => $commodity1->SKU,
                    'storage_area' => Warehouse::AREA_STACK,
                ],
                [
                    'commodity_id' => $commodity1->id,
                    'container_id' => $storage[1]->container_id,
                    'count' => 10,
                    'maxcount' => 10,
                    'SKU' => $commodity1->SKU,
                    'storage_area' => Warehouse::AREA_STACK,
                ]
            ],
            'stocktake_id' => "{$stockTake1->id},{$stockTake2->id}",
        ];

        // 开始上架
        $batchUrl = 'admin.return-plan-entries.put-away-batch-shelves';
        $response = $this->adminSignIn()->post(route($batchUrl), $requestData);
        $response->assertOk();
    }

    public function testDoPutAwayWhenExpressDoPut()
    {
        // 测试一下快递类型的入库单，上架的时候，箱子状态是否改变， 以及在上架之前的数量判断
        $entry = factory(InboundOrder::class)->create([
            'entry_type' => InboundOrder::TYPE_EXPRESS,
            'warehouse_id' => 1,
        ]);
        $commodity = factory(Commodity::class)->create();
        $box = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
            'boxId' => 1,
        ]);
        $item = factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $box->id,
            'count' => 30,
        ]);
        $box->state = InboundOrderBox::STATE_STOCKTAKE;
        $box->save();

        // 整理上架数据
        // 拿出来一个储位，整理上架数据
        $storage = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->where('allow_type', 'all')
            ->orderBy('id')
            ->first();
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();
        $item1 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity->id,
            'count' => 30,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
        ]);

//        $requestData = [
//            'id' => $entry->id,
//            'stocktake_id' => $stockTake->id,
//            'shelves_data' => [
//                [
//                    'commodity_id' => $commodity->id,
//                    'SKU' => $commodity->SKU,
//                    'barCode' => $commodity->barCode,
//                    'storage_area' => Warehouse::AREA_STACK,
//                    'container_id' => $storage->container_id,
//                    'container_type' => $storage->container_type,
//                    'count' => 40,
//                    'maxcount' => '100',
//                    'stocktake_item_id' => $item1->id,
//                ],
//            ],
//        ];
//        $response = $this->adminSignIn()->post(route('admin.warehouse-entries.do-put-away'), $requestData);
//        $response->assertStatus(422)
//            ->assertJson([
//                'message' => '本次清点需要上架的数量，加上此入库单已经上架的数量，已经超过了已签收箱子内产品的数量'
//            ]);

        // 在正常上架一次试试
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    'commodity_id' => $commodity->id,
                    'SKU' => $commodity->SKU,
                    'barCode' => $commodity->barCode,
                    'storage_area' => Warehouse::AREA_STACK,
                    'container_id' => $storage->container_id,
                    'container_type' => $storage->container_type,
                    'count' => 30,
                    'maxcount' => '100',
                    'stocktake_item_id' => $item1->id,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post(route('admin.warehouse-entries.do-put-away'), $requestData);
        $response->assertOk();

        // 查看一下箱子状态，
        $box->refresh();
        $this->assertEquals(InboundOrderBox::STATE_CHECKED, $box->state);

//        $requestData = [
//            'id' => $entry->id,
//            'stocktake_id' => $stockTake->id,
//            'shelves_data' => [
//                [
//                    'commodity_id' => $commodity->id,
//                    'SKU' => $commodity->SKU,
//                    'barCode' => $commodity->barCode,
//                    'storage_area' => Warehouse::AREA_STACK,
//                    'container_id' => $storage->container_id,
//                    'container_type' => $storage->container_type,
//                    'count' => 30,
//                    'maxcount' => '100',
//                    'stocktake_item_id' => $item1->id,
//                ],
//            ],
//        ];
//        $response = $this->adminSignIn()->post(route('admin.warehouse-entries.do-put-away'), $requestData);
//        $response->assertStatus(422)
//            ->assertJson([
//                'message' => '箱子 1 已经上架过，不能再次上架'
//            ]);

        // 修改1号箱子的状态，再试一次
//        $box->state = InboundOrderBox::STATE_STOCKTAKE;
//        $box->save();
//        $response = $this->adminSignIn()->post(route('admin.warehouse-entries.do-put-away'), $requestData);
//        $response->assertStatus(422)
//            ->assertJson([
//                'message' => '本次清点需要上架的数量，加上此入库单已经上架的数量，已经超过了已签收箱子内产品的数量'
//            ]);
    }

    /**
     * 测试一下，一个商品先上架一次，然后第二次上架两个储位，查看第二个储位的上架数量是否会收到第一个储位的牵连
     * @test
     * @group test-put-away-one-commodity-two-put
     */
    public function testDoPutAwayWhenPutAwayOneComodityTwoPut()
    {
        $url = route('admin.warehouse-entries.do-put-away');
        $commodity1 = factory(Commodity::class)->create();
        // 整理第一次上架数据
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();
        $item1 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity1->id,
            'count' => 20,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
        ]);
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        // 查找一个流通区储位
        $storageRack = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_RACK)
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
        $storageRack->fresh();
        $this->assertEquals(20, $storageRack->total_mounted_count);

        // --------------------- 开始第二次上架
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();
        $item1 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity1->id,
            'count' => 100,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
        ]);
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        // 查找一个 密集区储位
        $storageStack = WarehouseStorage::query()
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

        $storageStack->refresh();
        $storageRack->fresh();
        $this->assertEquals(20, $storageStack->total_mounted_count);
        $this->assertEquals(100, $storageRack->total_mounted_count);
    }

    /**
     * 1. 后续上架，流通区没放满就去放了密集区，查看是否会报错
     * @test
     * @group test-not-full-do-put-away-two
     * @return void
     */
    public function testDoPutAwayWhenNotFullDoPutAwayTwo()
    {
        $url = route('admin.warehouse-entries.do-put-away');
        // 先测试第一种情况
        $commodity1 = factory(Commodity::class)->create();
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();

        $item1 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity1->id,
            'count' => 5,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
        ]);
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        // 查找一个流通区储位
        $storageRack = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_RACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->first();
        // 先给流通区上架5个, 最大数量填 10
        // 整理需要上架的商品数据
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    'commodity_id' => $commodity1->id,
                    'SKU' => $commodity1->SKU,
                    'storage_area' => $storageRack->storage_area,
                    'container_id' => $storageRack->container_id,
                    'count' => 5,
                    'maxcount' => '10',
                    'stocktake_item_id' => $item1->id,
                ],
            ]
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();

        // ok 上架成功，现在流通区不满，同一个商品直接上架密集区，查看是否会报错
        // 查找一个密集区储位
        $storageStack = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->first();
        $item3 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity1->id,
            'count' => 5,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
        ]);
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    'commodity_id' => $commodity1->id,
                    'SKU' => $commodity1->SKU,
                    'storage_area' => $storageStack->storage_area,
                    'container_id' => $storageStack->container_id,
                    'count' => 5,
                    'maxcount' => '10',
                    'stocktake_item_id' => $item3->id,
                ],
            ]
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        // ok 正常报错，捕获一下错误
        $response->assertStatus(422);
        $content = json_decode($response->content(), true);
        $this->assertEquals('商品：' . $commodity1->SKU . ' 发货区域为流通区首次上架流通区储位时必须放满', $content['message']);
        // 再试一下， 极端情况，上架的有流通和密集，加起来流通区方面，看下这种情况能否上架
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();

        $item2 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity1->id,
            'count' => 10,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
        ]);
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    'commodity_id' => $commodity1->id,
                    'SKU' => $commodity1->SKU,
                    'storage_area' => $storageStack->storage_area,
                    'container_id' => $storageStack->container_id,
                    'count' => 5,
                    'maxcount' => '10',
                    'stocktake_item_id' => $item2->id,
                ],
                [
                    'commodity_id' => $commodity1->id,
                    'SKU' => $commodity1->SKU,
                    'storage_area' => $storageRack->storage_area,
                    'container_id' => $storageRack->container_id,
                    'count' => 5,
                    'maxcount' => '10',
                    'stocktake_item_id' => $item2->id,
                ],
            ]
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        // ok 成功上架
        $response->assertOk();
    }

    /**
     * 2. 首次上架， 同时上架了流通区和密集区，流通区没放满是否会报错
     * @test
     * @group test-not-full-do-put-away
     * @return void
     */
    public function testDoPutAwayWhenNotFullDoPutAway()
    {
        $url = route('admin.warehouse-entries.do-put-away');
        // 先测试第一种情况
        $commodity1 = factory(Commodity::class)->create();
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();

        $item1 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity1->id,
            'count' => 10,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
        ]);
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        // 清点10个, 上 5个流通，5个密集，流通区设置最大数量10
        // 查找一个流通区储位
        $storageRack = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_RACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->first();
        // 查找一个密集区储位
        $storageStack = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->first();

        // 进行头程上架操作
        // 整理需要上架的商品数据
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
        ];
        $shelvesData = [
            [
                'commodity_id' => $commodity1->id,
                'SKU' => $commodity1->SKU,
                'storage_area' => $storageRack->storage_area,
                'container_id' => $storageRack->container_id,
                'count' => 5,
                'maxcount' => '10',
                'stocktake_item_id' => $item1->id,
            ],
            [
                'commodity_id' => $commodity1->id,
                'SKU' => $commodity1->SKU,
                'storage_area' => $storageStack->storage_area,
                'container_id' => $storageStack->container_id,
                'count' => 5,
                'maxcount' => '5',
                'stocktake_item_id' => $item1->id,
            ],
        ];
        $requestData['shelves_data'] = $shelvesData;

        // 开始上架，查看是否报错
        $response = $this->adminSignIn()->post($url, $requestData);
        // ok 正常报出来了错误, 验证下错误
        $response->assertStatus(422);
        $content = json_decode($response->content(), true);
        $this->assertEquals('商品：' . $commodity1->SKU . ' 发货区域为流通区首次上架流通区储位时必须放满', $content['message']);

        // 再试下正确上架情况，看下是否影响到了 正常的上架流程
        $requestData['shelves_data'] = [
            [
                'commodity_id' => $commodity1->id,
                'SKU' => $commodity1->SKU,
                'storage_area' => $storageRack->storage_area,
                'container_id' => $storageRack->container_id,
                'count' => 5,
                'maxcount' => '5',
                'stocktake_item_id' => $item1->id,
            ],
            [
                'commodity_id' => $commodity1->id,
                'SKU' => $commodity1->SKU,
                'storage_area' => $storageStack->storage_area,
                'container_id' => $storageStack->container_id,
                'count' => 5,
                'maxcount' => '5',
                'stocktake_item_id' => $item1->id,
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();
    }

    /**
     * 非转运首次上架现只能上到密集区
     * @group test-bulk-warehouse_entry-first-put-away
     *
     */
    public function testDoPutAwayWhenFirstPutAway()
    {
        // 拿取清点数据
        list($stockTakeId, $itemId) = $this->arrangeStockTakeData();
        $stockTake = InboundOrderStocktake::query()->find($stockTakeId);
        // 开始进行上架操作
        // 整理测试数据
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'user_id' => 80000,
            'is_transport' => false,
            'is_truck' => false,
        ]);
        $url = route('admin.warehouse-entries.do-put-away');

        // 上架一个不存在的储位
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTakeId,
            'shelves_data' => [
                [
                    'commodity_id' => $this->commodity1->id,
                    'SKU' => $this->commodity1->SKU,
                    'storage_area' => Warehouse::AREA_STACK,
                    'container_id' => 10000000,
                    'count' => 20,
                    'maxcount' => '20',
                    'stocktake_item_id' => $itemId,
                ]
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertEquals('储位：10000000 不存在', $content['message']);

        // 如果要上架的储位已经有其他商品了， 那么查看会怎么报错
        // 查找一个流通区储位
        $storage = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->first();
        $storage->commodity_id = factory(Commodity::class)->create()->id;
        $storage->save();
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTakeId,
            'shelves_data' => [
                [
                    'commodity_id' => $this->commodity1->id,
                    'SKU' => $this->commodity1->SKU,
                    'storage_area' => Warehouse::AREA_STACK,
                    'container_id' => $storage->container_id,
                    'count' => 20,
                    'maxcount' => '20',
                    'stocktake_item_id' => $itemId,
                ]
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertEquals('储位：' . $storage->container_id . ' 已被其它商品占用', $content['message']);

        // 首次上架，上架数量超过储位最大容量，查看怎么报错
        // 查找一个密集区储位
        $storage = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->first();
        $storage->maxcount = 1;
        $storage->save();
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTakeId,
            'shelves_data' => [
                [
                    'commodity_id' => $this->commodity1->id,
                    'SKU' => $this->commodity1->SKU,
                    'storage_area' => Warehouse::AREA_STACK,
                    'container_id' => $storage->container_id,
                    'count' => 20,
                    'maxcount' => '1',
                    'stocktake_item_id' => $itemId,
                ]
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertEquals('储位：' . $storage->container_id . ' 当前容量已超最大容量', $content['message']);

        // 正式上架
        // 查找一个密集区储位
        $storage = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->first();
        // 整理需要上架的商品数据
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTakeId,
        ];
        $shelvesData = [
            [
                'commodity_id' => $this->commodity1->id,
                'SKU' => $this->commodity1->SKU,
                'storage_area' => $storage->storage_area,
                'container_id' => $storage->container_id,
                'count' => 20,
                'maxcount' => '20',
                'stocktake_item_id' => $itemId,
            ]
        ];
        $requestData['shelves_data'] = $shelvesData;

        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();
        // 首次上架成功，查看一些相关数据是否成功写入
        // 首先查看储位是否被占用
        $storage->refresh();
        $this->assertEquals($this->commodity1->id, $storage->commodity_id);
        $this->assertEquals(20, $storage->maxcount);
        $storage = WarehouseStorage::query()->find($storage->id);
        $this->assertEquals(20, $storage->total_mounted_count);

        // 查看出入库日志是否有问题
        $log = WarehouseInventoryLog::query()
            ->where('warehouse_id', $storage->warehouse_id)
            ->where('container_id', $storage->container_id)
            ->orderBy('id', 'desc')
            ->first();
        // 批次是否成功被创建
        $warehouseStorageCommodity = WarehouseStorageBoxCommodity::query()
            ->where('container_id', $storage->container_id)
            ->where('commodity_id', $this->commodity1->id)
            ->first();

        if (empty($warehouseStorageCommodity)) {
            throw new \Exception('批次创建失败');
        }
        // 批次数据是否正确
        $this->assertEquals(InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY, $warehouseStorageCommodity->source);
        $this->assertEquals(20, $warehouseStorageCommodity->count);
        $this->assertEquals($warehouseStorageCommodity->source_id, $entry->id);

        // 查看箱子数据是否正常写入
        $storage->refresh();
        $box = WarehouseStorageBox::query()->where('container_id', $storage->id)->first();
        if (empty($box)) {
            throw new \Exception('创建箱子失败');
        }
        $this->assertEquals($box->tracking_no, 'commodity-' . $storage->commodity_id);
        $this->assertEquals($box->tracking_no, 'commodity-' . $warehouseStorageCommodity->commodity_id);
        $this->assertEquals($box->id, $warehouseStorageCommodity->box_id);

        // 查看批次数据是否写入
        $batch = PutawayWarehouseStorageBatch::query()->where([
            'source' => InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
            'source_id' => $entry->id,
        ])->first();
        $this->assertNotNull($batch);
        $this->assertEquals('80000', $batch->user_id);
        $this->assertEquals('1', $batch->warehouse_id);

        // 老批次的 批次id查看是否插入
        $this->assertEquals($warehouseStorageCommodity->storage_batch_id, $batch->id);


        // 查看批次详情是否写入
        $batchItem = $batch->getCommodityBatch($storage->commodity_id);
        $this->assertNotNull($batchItem);
        $this->assertNotNull($batchItem->currency);

        // 查看下储位历史是否正常创建
        $history = $storage->currentHistory();
        $this->assertNotNull($history);
        $this->assertEquals(WarehouseStorage::TYPE_BOX, $history->type);
        $this->assertEquals(80000, $history->user_id);
        $this->assertEquals(InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY, $history->source);
        $this->assertEquals('USD', $history->currency);

        // 查看发货区域表是否正常创建
        $warehouseCommodityArea = CommodityWarehouse::query()
            ->where('commodity_id', $this->commodity1->id)
            ->where('warehouse_id', 1)
            ->first();
        if (empty($warehouseCommodityArea)) {
            throw new \Exception('生成发货区域失败');
        }
        $this->assertEquals(Warehouse::AREA_STACK, $warehouseCommodityArea->storage_area);

        /**
         * 首次上架成功，继续测试后续上架
         */
        // 整理新的头程数据
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'user_id' => 80000,
            'is_transport' => false,
            'is_truck' => false,
        ]);
        // 查找一个密集区储位
        $storage = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->first();
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();

        $item = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $this->commodity1,
            'count' => 20,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
        ]);
        // 整理需要上架的商品数据
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
        ];
        $shelvesData = [
            [
                'commodity_id' => $this->commodity1->id,
                'SKU' => $this->commodity1->SKU,
                'storage_area' => $storage->storage_area,
                'container_id' => $storage->container_id,
                'count' => 20,
                'maxcount' => '30',
                'stocktake_item_id' => $item->id,
            ]
        ];
        $stockTake->refresh();
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();

        $requestData['shelves_data'] = $shelvesData;

        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();
        // 首先查看储位是否被占用
        $storage = WarehouseStorage::query()->find($storage->id);
        $this->assertEquals($this->commodity1->id, $storage->commodity_id);
        $this->assertEquals(30, $storage->maxcount);
        $this->assertEquals(20, $storage->total_mounted_count);
        // 批次是否成功被创建
        $warehouseStorageCommodity = WarehouseStorageBoxCommodity::query()
            ->where('container_id', $storage->container_id)
            ->where('commodity_id', $this->commodity1->id)
            ->first();

        if (empty($warehouseStorageCommodity)) {
            throw new \Exception('批次创建失败');
        }
        // 批次数据是否正确
        $this->assertEquals(InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY, $warehouseStorageCommodity->source);
        $this->assertEquals(20, $warehouseStorageCommodity->count);
        $this->assertEquals($warehouseStorageCommodity->source_id, $entry->id);

        // 查看发货区域表是否正常创建
        $warehouseCommodityArea = CommodityWarehouse::query()
            ->where('commodity_id', $this->commodity1->id)
            ->where('warehouse_id', 1)
            ->first();
        $this->assertEquals(Warehouse::AREA_STACK, $warehouseCommodityArea->storage_area);

        /**
         * 测试同一密集区，继续上架
         */
        // 整理新的头程数据
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'user_id' => 80000,
            'is_transport' => false,
            'is_truck' => false,
        ]);
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();

        $item = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $this->commodity1,
            'count' => 20,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
        ]);
        // 沿用之前密集区储位
        // 整理需要上架的商品数据
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
        ];
        $shelvesData = [
            [
                'commodity_id' => $this->commodity1->id,
                'SKU' => $this->commodity1->SKU,
                'storage_area' => $storage->storage_area,
                'container_id' => $storage->container_id,
                'count' => 20,
                'maxcount' => '40',
                'stocktake_item_id' => $item->id,
            ]
        ];
        $requestData['shelves_data'] = $shelvesData;

        $stockTake->refresh();
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();

        $this->adminSignIn()->post($url, $requestData)->assertOk();
        // 首先查看储位是否被占用
        $storage = WarehouseStorage::query()->find($storage->id);
        $this->assertEquals($this->commodity1->id, $storage->commodity_id);
        $this->assertEquals(40, $storage->maxcount);
        $this->assertEquals(40, $storage->total_mounted_count);
        // 批次是否成功被创建
        $warehouseStorageCommodity = WarehouseStorageBoxCommodity::query()
            ->where('container_id', $storage->container_id)
            ->where('commodity_id', $this->commodity1->id)
            ->orderBy('id', 'desc')
            ->first();

        if (empty($warehouseStorageCommodity)) {
            throw new \Exception('批次创建失败');
        }
        // 批次数据是否正确
        $this->assertEquals(InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY, $warehouseStorageCommodity->source);
        $this->assertEquals(20, $warehouseStorageCommodity->count);
        $this->assertEquals($warehouseStorageCommodity->source_id, $entry->id);

        // 查看发货区域表是否正常创建
        $warehouseCommodityArea = CommodityWarehouse::query()
            ->where('commodity_id', $this->commodity1->id)
            ->where('warehouse_id', 1)
            ->first();
        $this->assertEquals(Warehouse::AREA_STACK, $warehouseCommodityArea->storage_area);
    }

    /**
     * 走清点上架， 查看基本验证的情况
     * @group TransportEntryPuaAwayTest-testFirstPutAwayValidate
     */
    public function testDoPutAwayWhenFirstPutAwayValidate2Error()
    {
        $url = route('admin.warehouse-entries.do-put-away');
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
        $response->assertStatus(422);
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
        $storageStack = factory(WarehouseStorage::class)->create([
            'commodity_id' => null,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK,
            'allow_type' => 'outbound',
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
        $storage = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->orderBy('id')
            ->first();
        $storage->commodity_id = $this->commodity1->id;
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
        $storage = WarehouseStorage::query()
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
        $this->assertStringContainsString("转运不可以上到流通区", $content['message']);
        //$this->assertStringContainsString("大宗上架不可以上架到流通区", $content['message']);

        list($stockTake, $stockTakeBoxItems) = $this->getStockTakeBoxData($entry, [$warehouseEntryBoxs[0]]);
        $stockTakeBox2Item1 = $stockTakeBoxItems[0];
        //不能上到历史储位
        $storage = factory(WarehouseStorage::class)->create([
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
    public function testDoPutAwayWhenPutFirstIsTransportFalseStorage()
    {
        $url = route('admin.warehouse-entries.do-put-away');
        list($entry, $warehouseEntryBoxs) = $this->getEntryData(4, 2);
        $entryBoxs = [$warehouseEntryBoxs[0]];
        list($stockTake, $stockTakeBoxItems) = $this->getStockTakeBoxData($entry, $entryBoxs);
        $stockTakeBoxItem1 = $stockTakeBoxItems[0];

        $storages = WarehouseStorage::query()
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
    public function testDoPutAwayWhenFirstPutAwayStack1()
    {
        $url = route('admin.warehouse-entries.do-put-away');
        list($entry, $warehouseEntryBoxs) = $this->getEntryData(4, 2);
        $entryBoxs = [$warehouseEntryBoxs[0], $warehouseEntryBoxs[1]];
        list($stockTake, $stockTakeBoxItems) = $this->getStockTakeBoxData($entry, $entryBoxs);
        $stockTakeBoxItem1 = $stockTakeBoxItems[0];
        $stockTakeBoxItem2 = $stockTakeBoxItems[1];

        $storage = WarehouseStorage::query()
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
        $this->assertEquals($entry->state, InboundOrder::STATE_ON_SHELVES);
        //验证item_real_count
        $this->assertEquals($entry->item_real_count, 4);
        //验证box状态和item数据
        foreach ($entryBoxs as $box) {
            $box->refresh();
            $this->assertNotNull($box->items);
            $this->assertEquals($box->state, InboundOrderBox::STATE_CHECKED);
            foreach ($box->items as $item) {
                $item->refresh();
                $this->assertNotNull($item->put_on_at);
                $this->assertEquals($item->real_count, 2);
            }
        }

        //再次上架，不能对已上架的箱子重复上架
        $storage = WarehouseStorage::query()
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
        $storage = WarehouseStorage::query()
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
    public function testDoPutAwayWhenPutAwaySuccessInventory()
    {
        $url = route('admin.warehouse-entries.do-put-away');
        list($entry, $warehouseEntryBoxs) = $this->getEntryData(4, 2);
        $entryBoxs = [$warehouseEntryBoxs[0], $warehouseEntryBoxs[1]];
        list($stockTake, $stockTakeBoxItems) = $this->getStockTakeBoxData($entry, $entryBoxs);
        $stockTakeBoxItem1 = $stockTakeBoxItems[0];
        $stockTakeBoxItem2 = $stockTakeBoxItems[1];
        $storage = WarehouseStorage::query()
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
        $log = WarehouseInventoryLog::query()->where([
            'warehouse_id' => 1,
            'commodity_id' => $this->commodity1->id,
            'container' => $storage->container_id,
        ])->orderBy('created_at', 'desc')->first();
        $this->assertEquals($log->change_method, InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY);
        $this->assertEquals($log->add_quantity, 2);
        $this->assertEquals($log->container, $storage->container_id);
        $this->assertEquals($log->storage_area, $storage->storage_area);
    }

    /**
     * 转运上架多个箱子和多个储位成功后验证箱子表数据和bulk_storage_box_maps表数据
     * @group TransportEntryPuaAwayTest-testPutAwaySuccessOtherTableData
     */
    public function testDoPutAwayWhenPutAwaySuccessOtherTableData()
    {
        $url = route('admin.warehouse-entries.do-put-away');
        list($entry, $warehouseEntryBoxs) = $this->getEntryData(4, 2);
        $entryBoxs = $warehouseEntryBoxs;
        list($stockTake, $stockTakeBoxItems) = $this->getStockTakeBoxData($entry, $entryBoxs);
        $stockTakeBoxItem1 = $stockTakeBoxItems[0];
        $stockTakeBoxItem2 = $stockTakeBoxItems[1];
        $stockTakeBoxItem3 = $stockTakeBoxItems[2];
        $stockTakeBoxItem4 = $stockTakeBoxItems[3];
        $storages = WarehouseStorage::query()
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
                    "box_id" => $stockTakeBoxItem3->box_id . ',' . $stockTakeBoxItem4->box_id,
                    "storage_area" => $storage2->storage_area,
                    "container_id" => $storage2->container_id,
                    "is_full" => true,
                ],
                [
                    "box_id" => $stockTakeBoxItem1->box_id . ',' . $stockTakeBoxItem2->box_id,
                    "storage_area" => $storage1->storage_area,
                    "container_id" => $storage1->container_id,
                    "is_full" => false,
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
        $this->assertEquals($entry->state, InboundOrder::STATE_ON_SHELVES);
        //验证item_real_count
        $this->assertEquals($entry->item_real_count, 8);
        //验证box状态和item数据
        foreach ($entryBoxs as $box) {
            $box->refresh();
            $this->assertNotNull($box->items);
            $this->assertEquals($box->state, InboundOrderBox::STATE_CHECKED);
            foreach ($box->items as $item) {
                $item->refresh();
                $this->assertNotNull($item->put_on_at);
                $this->assertEquals($item->real_count, 2);
            }
        }

        //验证上架箱子数和头程箱子数一致
        $storageBoxs = WarehouseStorageBox::query()->whereIn('container_id', [
            $storage1->id, $storage2->id
        ])->get();
        $this->assertEquals($storageBoxs->count(), 4);

        //箱子物品表
        $boxItems = WarehouseStorageBoxCommodity::query()->where('warehouse_id', 1)
            ->whereIn('container_id', [$storage1->container_id, $storage1->container_id])
            ->where('commodity_id', $this->commodity1->id)
            ->whereNull('released_at')->get();
        $this->assertEquals($boxItems->count(), 2);

        //验证储位上架历史
        $historyCount = WarehouseStorageHistory::query()->whereIn('container_id', [
            $storage1->id, $storage2->id
        ])->count();
        $this->assertEquals($historyCount, 2);

        //验证储位上架批次
        $batchCount = PutawayWarehouseStorageBatch::query()->whereIn('id', $boxItems->pluck('storage_batch_id'))->count();
        $batchCommodityCount = PutawayWarehouseCommodityBatch::query()->whereIn('parent_batch_id', $boxItems->pluck('storage_batch_id'))->count();
        $this->assertEquals($batchCount, 1);
        $this->assertEquals($batchCommodityCount, 1);

        //bulk_storage_box_maps
        $entryBoxIds = $warehouseEntryBoxs->pluck('id');
        $storageBoxIds = $storageBoxs->pluck('id');
        $boxMaps = InboundOrderWarehouseStorageBoxMap::query()->whereIn('bulk_warehouse_entry_box_id', $entryBoxIds)->get();
        $this->assertEquals($boxMaps->count(), 4);
        foreach ($boxMaps as $maps) {
            $this->assertTrue(in_array($maps->bulk_storage_box_id, $storageBoxIds->toArray()), true);
        }
        $boxMaps = InboundOrderWarehouseStorageBoxMap::query()->whereIn('bulk_storage_box_id', $storageBoxIds)->get();
        $this->assertEquals($boxMaps->count(), 4);
        foreach ($boxMaps as $maps) {
            $this->assertTrue(in_array($maps->bulk_warehouse_entry_box_id, $entryBoxIds->toArray()), true);
        }
    }

    /**
     * 转运上架成功后验证各表的type是否正确
     * @group TransportEntryPuaAwayTest-testPutAwaySuccessTableType
     */
    public function testDoPutAwayWhenPutAwaySuccessTableType()
    {
        $url = route('admin.warehouse-entries.do-put-away');
        list($entry, $warehouseEntryBoxs) = $this->getEntryData(3, 2, true);
        list($stockTake, $stockTakeBoxItems) = $this->getStockTakeBoxData($entry, [$warehouseEntryBoxs[0]]);
        $stockTakeBoxItem1 = $stockTakeBoxItems[0];
        $storages = WarehouseStorage::query()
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
        $historys = WarehouseStorageHistory::query()->whereIn('container_id', [
            $storage1->id
        ])->get();
        foreach ($historys as $his) {
            $this->assertEquals($his->type, WarehouseStorage::TYPE_TRANSPORT_TRUCK);
            $this->assertEquals($his->source, InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY);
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
        $historys = WarehouseStorageHistory::query()->whereIn('container_id', [
            $storage2->id
        ])->get();
        foreach ($historys as $his) {
            $this->assertEquals($his->type, WarehouseStorage::TYPE_TRANSPORT_BOX);
            $this->assertEquals($his->source, InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY);
        }
    }

    /**
     * 转运上架影响的计费项验证
     * @group TransportEntryPuaAwayTest-testPutAwaySuccessCharge
     */
    public function testDoPutAwayWhenPutAwaySuccessCharge()
    {
        $url = route('admin.warehouse-entries.do-put-away');
        // 整理测试数据
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'is_transport' => true,
            'is_truck' => true,
            'entry_type' => InboundOrder::TYPE_PARTLY,
            'is_official_shipper' => false,
            'has_live_unloading_charge' => true,
            'container_standard' => '',
            'arrived_truck_count' => 2,
        ]);
        $entry->currency = 'CAD';
        $entry->state = InboundOrder::STATE_RESERVED;
        $entry->save();
        $warehouseEntryBoxs = factory(InboundOrderBox::class, 3)->create([
            'entry_id' => $entry->id,
            'state' => InboundOrderBox::STATE_WAIT,
        ]);
        foreach ($warehouseEntryBoxs as $box) {
            factory(InboundOrderBoxItem::class)->create([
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
        $storages = WarehouseStorage::query()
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

        $entry->refresh();
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();

        // 整理测试数据
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'is_transport' => true,
            'is_truck' => false,
            'entry_type' => InboundOrder::TYPE_FULL,
            'is_official_shipper' => false,
            'has_live_unloading_charge' => true,
            'container_standard' => '20GP',
            'arrived_truck_count' => 0,
            'load_type' => InboundOrder::LOAD_TYPE_FLOOR,
        ]);
        $entry->state = InboundOrder::STATE_RESERVED;
        $entry->save();
        $warehouseEntryBoxs = factory(InboundOrderBox::class, 3)->create([
            'entry_id' => $entry->id,
            'state' => InboundOrderBox::STATE_WAIT,
        ]);
        foreach ($warehouseEntryBoxs as $box) {
            factory(InboundOrderBoxItem::class)->create([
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

        $entry->refresh();
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();
    }

    /**
     * 只有第一次上架时，才根据实到卡板数收卸柜费
     * 只有： 第三方、加币、卡车、散卡，这几个条件满足才会收这个费用
     * @group testUnloadingChargeWhenFirstPutAway
     */
    public function testDoPutAwayWhenUnloadingChargeWhenFirstPutAway()
    {
        $bulkCommodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $CADWarehouse = factory(Warehouse::class)->create([
            'currency' => "CAD"
        ]);
        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => $CADWarehouse->id,
        ]);
        $warehouseEntry = factory(InboundOrder::class)->create([
            'user_id' => $bulkCommodity->user_id,
            'warehouse_id' => $CADWarehouse->id,
            'entryId' => $this->faker->word(),
            'is_transport' => true,
            'is_truck' => true,
            'entry_type' => InboundOrder::TYPE_PARTLY,
            'is_official_shipper' => false,
        ]);
        $warehouseEntryBox = factory(InboundOrderBox::class, 2)->create([
            'entry_id' => $warehouseEntry->id,
            'state' => InboundOrderBox::STATE_WAIT,
        ]);
        $warehouseEntryBox->each(function (InboundOrderBox $box) use ($bulkCommodity) {
            $box->state = InboundOrderBox::STATE_WAIT;
            $box->save();
        });

        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $warehouseEntryBox->first()->id,
            'mounted_count' => 0,
            'real_count' => 0,
            'count' => 2,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $warehouseEntryBox->last()->id,
            'mounted_count' => 0,
            'real_count' => 0,
            'count' => 2,
        ]);
        $warehouseEntry->runEvent('confirm_shipping');
        $stockBody = [
            'boxes' => [[
                'id' => $warehouseEntryBox->first()->id,
                'weight' => 10,
                'length' => 10,
                'width' => 10,
                'height' => 10,
            ]],
            'source_id' => $warehouseEntry->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT,
            'container_standard' => "40GP",
            'has_live_unloading_charge' => false,
            "is_truck" => true,
            "arrivedTruckCount" => 1
        ];
        $response = $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), $stockBody);
        $response->assertOk();
        $stockId = $response->json('data.id');

        // 对第一次清点进行上架
        $bulkWarehouseStorage = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->where('is_full', false)
            ->orderBy('id')->first();
        $bulkWarehouseStorage->warehouse_id = $CADWarehouse->id;
        $bulkWarehouseStorage->save();

        $warehouseEntry->refresh();
        $this->adminSignIn()->post(route('admin.warehouse-entries.do-put-away'), [
            'id' => $warehouseEntry->id,
            'stocktake_id' => $stockId,
            'shelves_data' => [
                [
                    "box_id" => $warehouseEntryBox->first()->id,
                    "storage_area" => $bulkWarehouseStorage->storage_area,
                    "container_id" => $bulkWarehouseStorage->container_id,
                    "is_full" => false,
                ],
            ]
        ])->assertOk();

        // 清点第二个箱子
        $stockBody = [
            'boxes' => [[
                'id' => $warehouseEntryBox->last()->id,
                'weight' => 10,
                'length' => 10,
                'width' => 10,
                'height' => 10,
            ]],
            'source_id' => $warehouseEntry->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT,
            'container_standard' => "40GP",
            'has_live_unloading_charge' => false,
            "is_truck" => true,
            "arrivedTruckCount" => 1
        ];
        $response = $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), $stockBody);
        $response->assertOk();
        $stockId = $response->json('data.id');
        $this->adminSignIn()->post(route('admin.warehouse-entries.do-put-away'), [
            'id' => $warehouseEntry->id,
            'stocktake_id' => $stockId,
            'shelves_data' => [
                [
                    "box_id" => $warehouseEntryBox->last()->id,
                    "storage_area" => $bulkWarehouseStorage->storage_area,
                    "container_id" => $bulkWarehouseStorage->container_id,
                    "is_full" => false,
                ],
            ]
        ])->assertOk();
    }

    /**
     * 测试：一个完整的 清点 和 上架流程
     * @group TransportEntryStockTakeAndPutAwayTest-testStockTakeAndPutaway
     */
    public function testDoPutAwayWhenStockTakeAndPutaway()
    {
        $bulkCommodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $warehouseEntry = factory(InboundOrder::class)->create([
            'user_id' => $bulkCommodity->user_id,
            'warehouse_id' => 1,
            'entryId' => $this->faker->word(),
            'is_transport' => true,
            'is_truck' => false,
            'is_official_shipper' => false,
            'entry_type' => InboundOrder::TYPE_EXPRESS
        ]);
        $warehouseEntryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $warehouseEntry->id,
            'state' => InboundOrderBox::STATE_WAIT,
        ]);
        $warehouseEntryBox->state = InboundOrderBox::STATE_WAIT;
        $warehouseEntryBox->save();

        $item = factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $warehouseEntryBox->id,
            'mounted_count' => 0,
            'real_count' => 0,
            'count' => 2,
        ]);
        $warehouseEntry->runEvent('confirm_shipping');
        $stockBody = [
            'boxes' => [[
                'id' => $warehouseEntryBox->id,
                'weight' => 10,
                'length' => 10,
                'width' => 10,
                'height' => 10,
            ]],
            'source_id' => $warehouseEntry->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT,
            'container_standard' => "40GP",
            'has_live_unloading_charge' => false,
        ];
        $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), $stockBody)->assertOk();

        $warehouseEntryBox->refresh();

        // 断言标记箱子被标记为了清点, 并且记录了长宽高重量
        $this->assertEquals(InboundOrderBox::STATE_STOCKTAKE, $warehouseEntryBox->state);
        $this->assertEquals(10, $warehouseEntryBox->length);
        $this->assertEquals(10, $warehouseEntryBox->width);
        $this->assertEquals(10, $warehouseEntryBox->height);
        $this->assertEquals(10, $warehouseEntryBox->weight);

        // 同时有创建了清点记录
        $stock = InboundOrderStocktake::query()->where('source_id', $warehouseEntry->id)
            ->where('source', InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT)
            ->where('is_transport', true)
            ->first();
        $this->assertNotNull($stock);

        // 有记录了清点的箱子明细
        $stockBox = $stock->boxes()->where('box_id', $warehouseEntryBox->id)->first();
        $this->assertNotNull($stockBox);

        //推荐储位
        $requestData = [
            'stocktake_id' => $stock->id,
        ];
        $httpBuildQuery = http_build_query($requestData);
        $response = $this->adminSignIn()->get(route('admin.warehouse-entries.recommend') . '?' . $httpBuildQuery);
        $response->assertOk();
        $containers = $response->json('data.data');
        $this->assertCount(1, $containers);
        //$this->assertEquals($containers[0]['storage_area'], Warehouse::AREA_STACK);

        // 对清点进行上架
        $bulkWarehouseStorage = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->where('is_full', false)
            ->orderBy('id')->first();
        $response = $this->adminSignIn()->post(route('admin.warehouse-entries.do-put-away'), [
            'id' => $warehouseEntry->id,
            'stocktake_id' => $stock->id,
            'shelves_data' => [
                [
                    "box_id" => $stockBox->box_id,
                    "storage_area" => $bulkWarehouseStorage->storage_area,
                    "container_id" => $bulkWarehouseStorage->container_id,
                    "is_full" => false,
                ],
            ]
        ]);
        $response->assertOk();
        // 看各种数量是否正确：
        $this->assertEquals($item->refresh()->mounted_count, 2);
        $this->assertEquals($warehouseEntry->refresh()->item_real_count, 2);
        $this->assertEquals($warehouseEntry->state, InboundOrder::STATE_ON_SHELVES);
        $this->assertEquals($stock->refresh()->status, InboundOrderStocktake::STATUS_FINISHED);
        $this->assertEquals($warehouseEntryBox->refresh()->state, InboundOrderBox::STATE_CHECKED);
    }

    /**
     * 只有清点之前，才能修改转运属性
     * @group BulkEntryStockTakeAndPuaAwayTest
     */
    public function testUpdateWhenCanChangeTransportBeforeStockTake()
    {
        $warehouseEntry = factory(InboundOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
            'entryId' => $this->faker->word(),
            'is_transport' => false,
            'is_truck' => false,
        ]);

        // 未清点时，可以修改转运属性
        $this->adminSignIn()->patch(route('admin.warehouse-entries.update', [
            'warehouse_entry' => $warehouseEntry->id,
        ]), [
            'data' => [
                'is_transport' => true,
            ]
        ])->assertStatus(200);
        $this->assertEquals($warehouseEntry->refresh()->is_transport, true);

        // 如果已有清点，则不能修改
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'source' => InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_NON_TRANSPORT,
            'source_id' => $warehouseEntry->id,
            'status' => InboundOrderStocktake::STATUS_PRINTED,
        ]);
        $response = $this->adminSignIn()->patch(route('admin.warehouse-entries.update', [
            'warehouse_entry' => $warehouseEntry->id,
        ]), [
            'data' => [
                'is_transport' => false,
            ]
        ]);
        $response->assertStatus(400);
        $this->assertStringContainsString("当前头程已经开始清点，不可修改转运属性", $response->json('message'));
    }

    /**
     * @test
     * @group unit-http-admin-warehouse-entries-controller
     */
    public function testIndexWhenExportSku()
    {
        $this->adminSignIn();
        $commodityList = [
            'com1' => factory(Commodity::class)->create([
                'user_id' => 80000,
            ]),
            'com2' => factory(Commodity::class)->create([
                'user_id' => 80000,
            ])
        ];
        // 组织一下测试数据
        $order = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'user_id' => 80000,
        ]);
        $box = factory(InboundOrderBox::class)->create([
            'entry_id' => $order->id,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $commodityList['com1']->id,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => $commodityList['com2']->id,
        ]);
        $order->load('items');
        $order = collect([$order]);
        $entries = InboundOrder::getFirstPutOnTimeBatch($order);

        $export = (new InboundOrderWriter($entries, '小包头程单导出'));
        $exportData = $export->toDataArray();
        $order = $order->first()->load('items.commodity');
        $commoditySku = '';
        foreach ($order->items as $boxItem) {
            $commoditySku .= $boxItem->commodity->SKU . '*' . $boxItem->count . ';';
        }
        // 查看到导出的数据中是否有SKU * 数量;
        $this->assertEquals($exportData[0][9], $commoditySku);
    }

    /**
     * @test
     * @group admin-filter-warehouse-entry-order-stocking-test
     * @return void
     */
    public function testIndexWhenFilterReturnOrderStocking()
    {
        $warehouseEntryOrder1 = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        $warehouseEntryOrder1->state = InboundOrder::STATE_CONFIRMED;
        $warehouseEntryOrder1->save();

        // 普通查询看下效果
        $url = '/admin/warehouse-entries';

        $response = $this->adminSignIn()->get($url);
        $content = json_decode($response->content(), true);
        $response->assertOk();
        // 数据能够正常地查找出来
        $this->assertEquals(1, $content['data']['total']);
        // 看下数据状态
        $this->assertEquals(InboundOrder::STATE_CONFIRMED, $content['data']['data'][0]['show_state']);

        // 接下来加入参数筛选，筛选一个清点中的单，看看返回结果
        $query = [
            'state' => InboundOrder::SHOW_STATE_STOCKING,
        ];
        $response = $this->adminSignIn()->get($url . '?' . http_build_query($query));
        $response->assertOk();

        $content = json_decode($response->content(), true);
        // 这个时候查询 出来0个数据是正常的
        $this->assertEquals(0, $content['data']['total']);
        // 接下来构建一个有清点状态的订单，看看能否查询的到。
        $entryOrder2 = factory(InboundOrder::class)->create([
            'state' => InboundOrder::STATE_CONFIRMED,
            'warehouse_id' => 1,
        ]);

        $stockTake2 = factory(InboundOrderStocktake::class)->create([
            'source' => InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'source_id' => $entryOrder2->id,
            'status' => InboundOrderStocktake::STATUS_PRINTED,
        ]);
        // 手动修改一些属性
        $entryOrder2->state = InboundOrder::STATE_CONFIRMED;
        $entryOrder2->save();
        $stockTake2->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake2->save();

        // 进行一次 普通查询看看是否能查出来两单
        $response = $this->adminSignIn()->get($url);
        $response->assertOk();
        $content = json_decode($response->content(), true);
        $this->assertEquals(2, $content['data']['total']);

        // 这个时候加上状态筛选,看能否查询到以清点的订单
        $response = $this->adminSignIn()->get($url . '?' . http_build_query($query));
        $response->assertOk();
        $content = json_decode($response->content(), true);
        // 检查一下数据是否正常
        $data = $content['data'];
        // 首先现在查出来的这一单肯定是刚才构造出来的这一单
        $this->assertEquals(1, $data['total']);
        $count = collect($data['data'])->filter(function ($row) use ($entryOrder2) {
            return $row['id'] == $entryOrder2->id;
        })->count();
        $this->assertEquals(1, $count);

        // 查看返回回来的状态
        $this->assertEquals(InboundOrder::SHOW_STATE_STOCKING, $data['data'][0]['show_state']);

        // 测试查询 已删除的订单
        $entryOrder3 = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        $entryOrder3->deleted_at = now();
        $entryOrder3->save();

        // 查询已删除的订单
        $query = [
            'state' => InboundOrder::SHOW_STATE_DELETED,
        ];
        $response = $this->adminSignIn()->get($url . '?' . http_build_query($query));
        $response->assertOk();
        $content = json_decode($response->content(), true);
        // 检查一下数据是否正常
        $data = $content['data'];
        $this->assertEquals(1, $data['total']);
        $this->assertEquals(InboundOrder::SHOW_STATE_DELETED, $data['data'][0]['show_state']);
    }
}
