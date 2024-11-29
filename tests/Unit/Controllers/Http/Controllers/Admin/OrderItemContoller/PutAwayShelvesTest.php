<?php

namespace Http\Controllers\Admin\OrderItemContoller;

use App\Commodity;
use App\InventoryLog;
use App\Models\WarehouseStoragePutawayHoldLog;
use App\OrderAddress;
use App\OrderItem;
use App\ReturnOrder;
use App\WarehouseStorageBox;
use App\Warehouse;
use App\WarehouseCommoditiesArea;
use App\InboundOrderStocktake;
use App\WarehouseInventoryLog;
use App\PutawayWarehouseStorageBatch;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Testing\Assert;
use Tests\TestCase;
use Tests\Traits\SignIn;

class PutAwayShelvesTest extends TestCase
{
    // 重置数据
    use DatabaseTransactions;

    // 方便登陆
    use SignIn;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('pay')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs([
                'balance' => 10,
                'credit' => 10,
                'wallets' => [],
            ]);
            $mock->shouldReceive('getUsers')->withAnyArgs()->andReturn([
                'balance' => 10,
                'credit' => 10,
                'wallets' => [],
            ]);
            $mock->shouldReceive('getVendorConfig')->withAnyArgs();
            $mock->shouldReceive('getOneDiscount')->withAnyArgs();
            $mock->shouldReceive('getChargeNames')->withAnyArgs()->andReturn([
                [
                    'key' => 'CHARGE_NAME_SHIPPING',
                    'chinese_name' => 'CHARGE_NAME_SHIPPING',
                    'name' => 'CHARGE_NAME_SHIPPING',
                ],
                [
                    'key' => 'CHARGE_NAME_HANDLE',
                    'chinese_name' => 'CHARGE_NAME_HANDLE',
                    'name' => 'CHARGE_NAME_HANDLE',
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_LONG',
                    'chinese_name' => 'CHARGE_NAME_OVER_LONG',
                    'name' => 'CHARGE_NAME_OVER_LONG',
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_WEIGHT',
                    'chinese_name' => 'CHARGE_NAME_OVER_WEIGHT',
                    'name' => 'CHARGE_NAME_OVER_WEIGHT',
                ],
                [
                    'key' => 'CHARGE_NAME_OVER_LARGE',
                    'chinese_name' => 'CHARGE_NAME_OVER_LARGE',
                    'name' => 'CHARGE_NAME_OVER_LARGE',
                ],
                [
                    'key' => 'CHARGE_NAME_BUSY_SEASON',
                    'chinese_name' => 'CHARGE_NAME_BUSY_SEASON',
                    'name' => 'CHARGE_NAME_BUSY_SEASON',
                ]
            ]);
        });
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
        $this->artisan('migrate');
    }

    /**
     * @test
     * @group test-ordinary-return-order-tray-put-away
     */
    public function tesstOrdinaryReturnOrderTrayPutAway()
    {
        $commodity1 = factory(Commodity::class)->create();
        /** @var ReturnOrder $returnOrder */
        $returnOrder = factory(ReturnOrder::class)->create([
            'warehouse_id' => 1,
            'orderId' => '123456789',
            'shipping_channel_key' => 'UPS_GRD',
            'created_at' => Carbon::now()->subDays(),
            'user_id' => $commodity1->user_id,
        ]);
        $orderItem = factory(OrderItem::class)->create([
            'orderable_id' => $returnOrder->id,
            'orderable_type' => ReturnOrder::class,
            'commodity_id' => $commodity1->id,
            'count' => 10,
        ]);
        $orderAddress = factory(OrderAddress::class)->create([
            'orderable_type' => ReturnOrder::class,
            'orderable_id' => $returnOrder->id,
        ]);
        $returnOrder->items()->save($orderItem);
        // 确认订单
        $returnOrder->state = ReturnOrder::STATE_CONFIRMED;
        $returnOrder->save();

        // 走清点流程
        $requestData = [
            'source_id' => $orderItem->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_RETURN_ORDER,
            'container_standard' => '规格数据',
            'has_live_unloading_charge' => false,
            'commodities' => [
                [
                    'id' => $commodity1->id,
                    'count' => 10,
                    'unqualified_count' => 2,
                    'length' => 1,
                    'width' => 2,
                    'height' => 3,
                    'weight' => 10,
                ]
            ],
        ];
        $url = route('admin.warehouse-storage.stock-take');
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();

        $stockTakeId = InboundOrderStocktake::query()->orderBy('id', 'desc')->first()->id;
        factory(WarehouseStorage::class)->create([
            'commodity_id' => null,
            'storage_area' => Warehouse::AREA_STACK,
            'warehouse_id' => 1,
            'container_id' => 11,
            'container_type' => Warehouse::CONTAINER_AREA_TYPE_TRAY
        ]);

        // 查找一个密集区储位
        $storage = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->where('container_id', 11)
            ->orderBy('id')
            ->first();

        $url = route('admin.order-items.put-away-shelves', [
            'id' => $orderItem->id,
        ]);

        $requestData = [
            'stocktake_id' => $stockTakeId,
            'shelves_data' => [
                [
                    'commodity_id' => $commodity1->id,
                    'SKU' => $commodity1->SKU,
                    'storage_area' => $storage->storage_area,
                    'container_id' => $storage->container_id,
                    'container_type' => $storage->container_type,
                    'count' => 10,
                    'maxcount' => 10,
                ]
            ],
        ];
        $response = $this->adminSignIn()->patch($url, $requestData);
        $response->assertOk();

        // 查看下出入库日志
        $log = WarehouseInventoryLog::query()->orderByDesc('id')->first();
        // 出入库这里记载的应该就是卡板区了
        $this->assertEquals(Warehouse::CONTAINER_AREA_TYPE_TRAY, $log->container_type);
    }

    /**
     * @test
     * @group test-return-order-put-away-shelves-test
     * @return void
     */
    public function testPutAwayShelvesTest()
    {
        $commodity1 = factory(Commodity::class)->create();
        /** @var ReturnOrder $returnOrder */
        $returnOrder = factory(ReturnOrder::class)->create([
            'warehouse_id' => 1,
            'orderId' => '123456789',
            'shipping_channel_key' => 'UPS_GRD',
            'created_at' => Carbon::now()->subDays(),
            'user_id' => $commodity1->user_id,
        ]);
        $orderItem = factory(OrderItem::class)->create([
            'orderable_id' => $returnOrder->id,
            'orderable_type' => ReturnOrder::class,
            'commodity_id' => $commodity1->id,
            'count' => 10,
        ]);
        $orderAddress = factory(OrderAddress::class)->create([
            'orderable_type' => ReturnOrder::class,
            'orderable_id' => $returnOrder->id,
        ]);
        $returnOrder->items()->save($orderItem);
        // 确认订单
        $returnOrder->state = ReturnOrder::STATE_CONFIRMED;
        $returnOrder->save();
//        $returnOrder->runEvent('confirm');

        // 走清点流程
        $requestData = [
            'source_id' => $orderItem->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_RETURN_ORDER,
            'container_standard' => '规格数据',
            'has_live_unloading_charge' => false,
            'commodities' => [
                [
                    'id' => $commodity1->id,
                    'count' => 10,
                    'unqualified_count' => 2,
                ]
            ],
        ];
        $url = route('admin.warehouse-storage.stock-take');
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        // 判断没有长宽高属性
        $this->assertEquals('清点时，长宽高、重量属性必须填写', $content['message']);
        // 填写正常的长宽高属性
        $requestData['commodities'] = [
            [
                'id' => $commodity1->id,
                'count' => 10,
                'unqualified_count' => 2,
                'length' => 1,
                'width' => 2,
                'height' => 3,
                'weight' => 10,
            ]
        ];
        $url = route('admin.warehouse-storage.stock-take');
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();

        $returnOrder->refresh();
        $extendInfo = $returnOrder->extend_info;
        $this->assertEquals(3, $extendInfo['actualLength']);
        $this->assertEquals(2, $extendInfo['actualWidth']);
        $this->assertEquals(1, $extendInfo['actualHeight']);
        $this->assertEquals(10, $extendInfo['actualWeight']);

        $stockTakeId = InboundOrderStocktake::query()->orderBy('id', 'desc')->first()->id;
        // 查找一个流通区储位
        $storage = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_RACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->first();

        $url = route('admin.order-items.put-away-shelves', [
            'id' => $orderItem->id,
        ]);
        // 记录退件上架前的库存数量
        $beforeMountedCount = WarehouseStorageBoxCommodity::query()
            ->where('commodity_id', $commodity1->id)
            ->sum('mounted_count');

        $requestData = [
            'stocktake_id' => $stockTakeId,
            'shelves_data' => [
                [
                    'commodity_id' => $commodity1->id,
                    'SKU' => $commodity1->SKU,
                    'storage_area' => $storage->storage_area,
                    'container_id' => $storage->container_id,
                    'count' => 10,
                    'maxcount' => 10,
                ]
            ],
        ];
        $response = $this->adminSignIn()->patch($url, $requestData);
        $response->assertOk();
        // 记录上架后库存数量
        $afterMountedCount = WarehouseStorageBoxCommodity::query()
            ->where('commodity_id', $commodity1->id)
            ->sum('mounted_count');
        $this->assertEquals($afterMountedCount, $beforeMountedCount + 10);

        // 验证是否占用到储位了，
        $storage = WarehouseStorage::query()->where('id', $storage->id)->first();
        $this->assertEquals($commodity1->id, $storage->commodity_id);

        // 验证记录了上架时间
        $this->assertNotNull($returnOrder->refresh()->put_on_at);

        $warehouseStorageCommodity = WarehouseStorageBoxCommodity::query()
            ->where('container_id', $storage->container_id)
            ->where('commodity_id', $storage->commodity_id)
            ->first();

        // 查看箱子数据是否正常写入
        $storage->refresh();
        $box = WarehouseStorageBox::query()->where('container_id', $storage->id)->first();
        if (empty($box)) {
            throw new \Exception('创建箱子失败');
        }
        $this->assertEquals($box->tracking_no, 'commodity-' . $storage->commodity_id);
        $this->assertEquals($box->tracking_no, 'commodity-' . $warehouseStorageCommodity->commodity_id);
        $this->assertEquals($box->id, $warehouseStorageCommodity->box_id);
        $this->assertEquals('commodity', $box->data_type);

        // 查看批次数据是否写入
        $batch = PutawayWarehouseStorageBatch::query()->where([
            'source' => InventoryLog::CHANGE_METHOD_RETURN_ORDER,
            'source_id' => $returnOrder->id,
        ])->first();
        $this->assertNotNull($batch);
        $this->assertEquals($commodity1->user_id, $batch->user_id);
        $this->assertEquals($returnOrder->warehouse_id, $batch->warehouse_id);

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
        $this->assertEquals($commodity1->user_id, $history->user_id);
        $this->assertEquals(InventoryLog::CHANGE_METHOD_RETURN_ORDER, $history->source);
        $this->assertEquals('USD', $history->currency);

        // 看下出入库日志
        $log = WarehouseInventoryLog::query()->orderBy('id', 'desc')->first();
        // 看下储位区域写进来了没有
        $this->assertEquals(Warehouse::CONTAINER_AREA_TYPE_DEFAULT, $log->container_type);

        // 测试费用
        $chargeDetails = $returnOrder->chargeDetails()->getResults()->toArray();
        Assert::assertNotEmpty($chargeDetails);
        $chargeDetails = array_reverse($chargeDetails);
        $checkCHARGESHIPPING = false;
        foreach ($chargeDetails as $charge) {
            if (isset($charge['name']) && $charge['name'] == 'CHARGE_NAME_SHIPPING') {
                $checkCHARGESHIPPING = true;
                break;
            }
        }
        $this->assertTrue($checkCHARGESHIPPING);
    }

    /**
     * 测试退件上架异常释放排他锁
     * @group test-return-order-put-away-shelves-test
     * @return void
     */
    public function testPutAwayShelvesException()
    {
        $commodity1 = factory(Commodity::class)->create();
        $returnOrder = factory(ReturnOrder::class)->create([
            'warehouse_id' => 1,
            'orderId' => '123456789',
            'shipping_channel_key' => 'UPS_GRD',
            'created_at' => Carbon::now()->subDays(),
        ]);
        $orderItem = factory(OrderItem::class)->create([
            'orderable_id' => $returnOrder->id,
            'orderable_type' => ReturnOrder::class,
            'commodity_id' => $commodity1->id,
            'count' => 10,
        ]);
        $stockTake = factory(InboundOrderStocktake::class)->create();
        // 已被占用的储位
        $storage = factory(WarehouseStorage::class)->create([
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => 123,
        ]);

        $url = route('admin.order-items.put-away-shelves', [
            'id' => $orderItem->id,
        ]);

        $requestData = [
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    'commodity_id' => $commodity1->id,
                    'SKU' => $commodity1->SKU,
                    'storage_area' => $storage->storage_area,
                    'container_id' => $storage->container_id,
                    'count' => 10,
                    'maxcount' => 10,
                ]
            ],
        ];
        // 上架异常
        $this->adminSignIn()->patch($url, $requestData)->assertStatus(422);
        // 没有未释放的排他锁
        $this->assertEquals(0, WarehouseStoragePutawayHoldLog::whereNull('released_at')->count());
    }

    /**
     * 测试退件Item.Meta.MountCount等于上架数量
     * @group test-return-order-put-away-shelves-test
     * @return void
     */
    public function testPutAwayShelvesOrderItemMetaMountCount()
    {
        // 创建一个商品
        $commodity1 = factory(Commodity::class)->create();
        // 一个退件订单
        /** @var ReturnOrder $returnOrder */
        $returnOrder = factory(ReturnOrder::class)->create([
            'warehouse_id' => 1,
            'orderId' => '123456789',
            'shipping_channel_key' => 'UPS_GRD',
            'created_at' => Carbon::now()->subDays(),
            'user_id' => $commodity1->user_id,
        ]);

        // 一条退件订单商品记录
        $orderItem = factory(OrderItem::class)->create([
            'orderable_id' => $returnOrder->id,
            'orderable_type' => ReturnOrder::class,
            'commodity_id' => $commodity1->id,
            'count' => 10,
        ]);
        $orderAddress = factory(OrderAddress::class)->create([
            'orderable_type' => ReturnOrder::class,
            'orderable_id' => $returnOrder->id,
        ]);
        $returnOrder->items()->save($orderItem);
        // 确认订单
        $returnOrder->state = ReturnOrder::STATE_CONFIRMED;
        $returnOrder->save();
        // 填写正常的长宽高属性
        $requestData1 = [
            'source_id' => $orderItem->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_RETURN_ORDER,
            'container_standard' => '规格数据',
            'has_live_unloading_charge' => false,
            'commodities' => [
                [
                    'id' => $commodity1->id,
                    'count' => 10,
                    'unqualified_count' => 2,
                    'length' => 1,
                    'width' => 2,
                    'height' => 3,
                    'weight' => 10,
                ]
            ],
        ];
        // 调用清点接口
        $url = route('admin.warehouse-storage.stock-take');
        $this->adminSignIn()->post($url, $requestData1);
        $stockTakeId = InboundOrderStocktake::query()->orderBy('id', 'desc')->first()->id;

        $storage = factory(WarehouseStorage::class)->createMany([[
            'storage_area' => Warehouse::AREA_STACK,
            'commodity_id' => $commodity1->id,
            'warehouse_id' => 1,
            'container_id' => 60,
        ],[
            'storage_area' => Warehouse::AREA_STACK,
            'commodity_id' => $commodity1->id,
            'warehouse_id' => 1,
            'container_id' => 70,
        ]]);
        // 需要创建历史商品区域
        factory(WarehouseCommoditiesArea::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => $commodity1->id,
            'storage_area' => Warehouse::AREA_STACK
        ]);

        // box的container_id是storage的id
        factory(WarehouseStorageBox::class)->createMany([[
            'container_id' => $storage->first()->id,
            'data_type' => 'commodity',
            'storage_area' => Warehouse::AREA_STACK,
        ],[
            'container_id' => $storage->last()->id,
            'data_type' => 'commodity',
            'storage_area' => Warehouse::AREA_STACK,
        ]]);

        $url = route('admin.order-items.put-away-shelves', [
            'id' => $orderItem->id,
        ]);
        $requestData = [
            'stocktake_id' => $stockTakeId,
            'shelves_data' => [
                [
                    'commodity_id' => $commodity1->id,
                    'SKU' => $commodity1->SKU,
                    'storage_area' => $storage->first()->storage_area,
                    'container_id' => $storage->first()->container_id,
                    'count' => 8,
                    'maxcount' => 10,
                ],
                [
                    'commodity_id' => $commodity1->id,
                    'SKU' => $commodity1->SKU,
                    'storage_area' => $storage->last()->storage_area,
                    'container_id' => $storage->last()->container_id,
                    'count' => 2,
                    'maxcount' => 10,
                ]
            ],
        ];
        $response = $this->adminSignIn()->patch($url, $requestData);
        $response->assertOk();
        $orderItem->refresh();
        // 验证是否和上架数量一致
        $this->assertEquals(10, $orderItem->meta['mount_count']);
    }
}
