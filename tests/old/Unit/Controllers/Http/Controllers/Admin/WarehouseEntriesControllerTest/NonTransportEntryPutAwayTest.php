<?php

namespace Tests\old\Unit\Controllers\Http\Controllers\Admin\WarehouseEntriesControllerTests;

use App\Commodity;
use App\CommodityWarehouse;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\InboundOrderStocktake;
use App\InboundOrderStocktakeItem;
use App\InventoryLog;
use App\PutawayWarehouseStorageBatch;
use App\Warehouse;
use App\WarehouseInventoryLog;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\FeatureTestCase;
use Tests\old\Traits\SignIn;

/**
 * 非转运头程：上架测试
 */
// @codingStandardsIgnoreStart
class NonTransportEntryPutAwayTest extends FeatureTestCase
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
        $this->mockMessageServer();
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
        $this->artisan('migrate');
        $this->seed(TestingSeeder::class);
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
     * 普通上架一个卡板区，查看能否上架成功，并且查看出入库日志是否正常
     * @group test-bulk-ordinary-tray-put-away
     */
    public function testOrdinaryTrayPutAway()
    {
        $url = route('admin.warehouse-entries.do-put-away');

        // 拿取清点数据
        list($stockTakeId, $itemId) = $this->arrangeStockTakeData();

        $warehouseId = 1;
        // 整理新的头程数据
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => $warehouseId,
            'is_transport' => false,
            'is_truck' => false,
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
        $response->assertOk();

        // 查看下出入库日志
        $log = WarehouseInventoryLog::query()->orderByDesc('id')->first();
        // 出入库这里记载的应该就是卡板区了
        $this->assertEquals(Warehouse::CONTAINER_AREA_TYPE_TRAY, $log->container_type);
    }


    /**
     * 后续上架流通区相关的单元测试3
     * @test
     * @group test-bulk-follow-up-away-rack3-ok
     */
    public function testFollowUpAwayRack3()
    {
        // -------------- 测试异常情况 同一批上架，上了一部分流通区，一部分密集区，流通区未上满应该报错
        // 拿取清点数据
        list($stockTakeId, $itemId) = $this->arrangeStockTakeData();
        // 整理测试数据
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'is_transport' => false,
            'is_truck' => false,
        ]);
        // 拿2个密集区出来
        $storageRack = WarehouseStorage::query()
            ->whereNull('commodity_id')
            ->where([
                'warehouse_id' => 1,
                'storage_area' => Warehouse::AREA_STACK,
            ])
            ->first();

        $storageStack = WarehouseStorage::query()
            ->whereNull('commodity_id')
            ->where([
                'warehouse_id' => 1,
                'storage_area' => Warehouse::AREA_STACK,
            ])->whereNotIn('id', [$storageRack->id])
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
                    'storage_area' => Warehouse::AREA_STACK,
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
        $response->assertStatus(200);
        //$this->assertEquals($content['message'], "商品：{$this->commodity1->SKU} 发货区域为流通区首次上架流通区储位时必须放满");
    }

    /**
     * 商品首次上架之前，发货区域就已经存在，这时候验证一系列操作是否可行
     * @test
     * @group test-bulk-first-put-but-commodity-area-not-empty
     * @return void
     */
    public function testFirstPutButCommodityAreaNotEmpty()
    {
        // 首先给基础数据整理一下，
        // 拿取清点数据
        $url = route('admin.warehouse-entries.do-put-away');
        list($stockTakeId, $itemId) = $this->arrangeStockTakeData();
        // 开始进行上架操作
        // 整理测试数据
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'is_transport' => false,
            'is_truck' => false,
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

        /*// 上架一个不存在的储位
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
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertEquals($content['message'], "SKU：{$this->commodity1->SKU} 发货区域为密集区只能上架密集区储位");*/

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
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertEquals($content['message'], "商品：{$this->commodity1->SKU} 发货区域为流通区首次上架流通区储位时必须放满");
    }

    /**
     * 走清点上架， 查看基本验证的情况
     * @group test-bulk-warehouse-entry-first-put-away-validate
     */
    public function testFirstPutAwayValidate()
    {
        // -------------- 测试异常参数的验证情况
        // 拿取清点数据
        list($stockTakeId, $itemId) = $this->arrangeStockTakeData();
        // 整理测试数据
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'is_transport' => false,
            'is_truck' => false,
        ]);
        // 拿一个密集区出来
        $storageStack = WarehouseStorage::query()
            ->whereNull('commodity_id')
            ->where([
                'warehouse_id' => 1,
                'storage_area' => Warehouse::AREA_STACK,
            ])
            ->first();
        $url = route('admin.warehouse-entries.do-put-away');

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
                    'container_id' => $storageStack->container_id,
                    'count' => 12,
                    'maxcount' => '20',
                    'stocktake_item_id' => 333333333
                ],
            ],
        ];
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
                    'storage_area' => Warehouse::AREA_STACK,
                    'container_id' => $storageStack->container_id,
                    'count' => 20,
                    'maxcount' => '20',
                    'stocktake_item_id' => 123
                ],
            ],
        ];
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
                    'storage_area' => Warehouse::AREA_STACK,
                    'container_id' => $storageStack->container_id,
                    'count' => 20,
                    'maxcount' => '20',
                    'stocktake_item_id' => $item2->id,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertEquals($content['message'], '清点详情和清点单对应不上');

        //发现清点中的商品没有进行上架
        $commodity1 = factory(Commodity::class)->create();
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTakeId,
            'shelves_data' => [
                [
                    'commodity_id' => $commodity1->id,
                    'SKU' => $commodity1->SKU,
                    'storage_area' => Warehouse::AREA_STACK,
                    'container_id' => $storageStack->container_id,
                    'count' => 20,
                    'maxcount' => '20',
                    'stocktake_item_id' => $item2->id,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertEquals($content['message'], '发现清点中的商品没有进行上架');

        //清点和上架数量不一致
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    'commodity_id' => $this->commodity1->id,
                    'SKU' => $this->commodity1->SKU,
                    'storage_area' => Warehouse::AREA_STACK,
                    'container_id' => $storageStack->container_id,
                    'count' => 10,
                    'maxcount' => '20',
                    'stocktake_item_id' => $item2->id,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertStringContainsString('商品：' . $this->commodity1->barCode . ' 清点剩余数量和预计上架数量不一致', $content['message']);
    }

    /**
     * 商品首次上架， 发货区域不存在，直接上架密集区，且会设置发货区域为密集区
     * @test
     * @group test-bulk-warehouse_entry-first-put-away-stack-test
     */
    public function testFirstPutAwayStack()
    {
        // 首先给基础数据整理一下，
        // 拿取清点数据
        list($stockTakeId, $itemId) = $this->arrangeStockTakeData();
        // 开始进行上架操作
        // 整理测试数据
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'is_transport' => false,
            'is_truck' => false,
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
     * 非转运首次上架现只能上到密集区
     * @group test-bulk-warehouse_entry-first-put-away
     *
     */
    public function testFirstPutAway()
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
     * 走清点上架流程，看下item_real_count 是否正确更新，情况2，一次清点上架多个商品
     * @test
     * @group test-bulk-warehouse-entry-item-real-count-ok
     * @group zpc-test-231227
     */
    public function testWarehouseEntryItemRealCount2Ok()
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
            'is_transport' => false,
            'is_truck' => false,
        ]);

        $containerRack = WarehouseStorage::query()->where([
            'warehouse_id' => 1,
            'commodity_id' => null,
            'storage_area' => Warehouse::AREA_STACK,
        ])->limit(2)->get();
        $containerRack1 = $containerRack[0];
        $containerRack2 = $containerRack[1];

        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    'commodity_id' => $commodity1->id,
                    'SKU' => $commodity1->SKU,
                    'storage_area' => Warehouse::AREA_STACK,
                    'container_id' => $containerRack1->container_id,
                    'count' => 20,
                    'maxcount' => '40',
                    'stocktake_item_id' => $item1->id,
                ],
                [
                    'commodity_id' => $commodity2->id,
                    'SKU' => $commodity2->SKU,
                    'storage_area' => Warehouse::AREA_STACK,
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
}
// @codingStandardsIgnoreEnd
