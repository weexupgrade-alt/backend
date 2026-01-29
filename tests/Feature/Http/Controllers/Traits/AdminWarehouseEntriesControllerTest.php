<?php

namespace Tests\Feature\Http\Controllers\Traits;

use App\Commodity;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\CommodityWarehouse;
use App\InboundOrderStocktake;
use App\InboundOrderStocktakeItem;
use App\InventoryLog;
use App\Models\WarehouseStoragePutawayHoldLog;
use App\PutawayWarehouseStorageBatch;
use App\Warehouse;
use App\WarehouseInventoryLog;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use Illuminate\Support\Facades\Config;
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
}
