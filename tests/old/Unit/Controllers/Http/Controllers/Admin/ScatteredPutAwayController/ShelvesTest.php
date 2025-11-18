<?php

namespace Http\Controllers\Admin\ScatteredPutAwayController;

use App\Commodity;
use App\CommodityWarehouse;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\InventoryLog;
use App\Models\Acl\WarehouseCommodity;
use App\Models\Acl\WarehouseUser;
use App\PutawayWarehouseStorageBatch;
use App\Warehouse;
use App\WarehouseInventoryLog;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Config;
use Tests\old\TestCase;
use Tests\old\Traits\SignIn;

// @codingStandardsIgnoreStart
class ShelvesTest extends TestCase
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
    }

    /**
     * @test
     * @group test-scattered-put-away-test
     * @return void
     * @throws \Exception
     */
    public function testFirstPutAway()
    {
        $warehouse = factory(Warehouse::class)->create();
        $warehouseId = $warehouse->id;

        $url = route('admin.scattered-put-away.shelves');

        // 整理测试数据
        $commodity1 = factory(Commodity::class)->create();
        factory(WarehouseStorage::class)->create([
            'storage_area' => Warehouse::AREA_RACK,
            'warehouse_id' => $warehouseId,
            'commodity_id' => null
        ]);
        // 查找一个流通区储位
        $storage = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_RACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', $warehouseId)
            ->orderBy('id')
            ->first();
        // 整理需要上架的商品数据
        $requestData = [
            'warehouse_id' => $warehouseId,
        ];
        $shelvesData = [
            [
                'commodity_id' => $commodity1->id,
                'SKU' => $commodity1->SKU,
                'storage_area' => $storage->storage_area,
                'container_id' => $storage->container_id,
                'count' => 20,
                'maxcount' => '20',
            ]
        ];
        $requestData['shelves_data'] = $shelvesData;


        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();

        // 首次上架成功，查看一些相关数据是否成功写入
        // 首先查看储位是否被占用
        $storage->refresh();
        $this->assertEquals($commodity1->id, $storage->commodity_id);
        $this->assertEquals(20, $storage->maxcount);
        $this->assertEquals(20, $storage->total_mounted_count);
        // 批次是否成功被创建
        $warehouseStorageCommodity = WarehouseStorageBoxCommodity::query()
            ->where([
                'container_id' => $storage->container_id,
                'commodity_id' => $commodity1->id,
                'warehouse_id' => $warehouseId,
            ])
            ->first();

        if (empty($warehouseStorageCommodity)) {
            throw new \Exception('批次创建失败');
        }
        $this->assertEquals($warehouseStorageCommodity->id, $storage->take_batch_id);
        $this->assertEquals($warehouseStorageCommodity->put_on_at, $storage->take_batch_time);
        // 批次数据是否正确
        $this->assertEquals(InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY, $warehouseStorageCommodity->source);
        $this->assertEquals(20, $warehouseStorageCommodity->count);
        $this->assertEquals($warehouseStorageCommodity->source_id, $commodity1->id);
        $this->assertEquals($warehouseStorageCommodity->storage_area, $storage->storage_area);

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
            'source' => InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY,
            'source_id' => $commodity1->id,
        ])->first();
        $this->assertNotNull($batch);
        $this->assertEquals($commodity1->user_id, $batch->user_id);
        $this->assertEquals($warehouseId, $batch->warehouse_id);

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
        $this->assertEquals(InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY, $history->source);
        $this->assertEquals('USD', $history->currency);

        // 查看一下出入库日志
        $log = WarehouseInventoryLog::query()->orderByDesc('id')->first();
        $this->assertEquals(Warehouse::CONTAINER_AREA_TYPE_DEFAULT, $log->container_type);

        // 查看发货区域表是否正常创建
        $warehouseCommodityArea = CommodityWarehouse::query()
            ->where('commodity_id', $commodity1->id)
            ->where('warehouse_id', $warehouseId)
            ->first();
        if (empty($warehouseCommodityArea)) {
            throw new \Exception('生成发货区域失败');
        }
        $this->assertEquals(Warehouse::AREA_RACK, $warehouseCommodityArea->storage_area);

        // 仓库-产品关系，仓库客户关系是否建立
        $this->assertTrue(
            WarehouseCommodity::query()
                ->where([
                    'warehouse_id' => $warehouseId,
                    'commodity_id' => $commodity1->id,
                ])
                ->exists()
        );

        $this->assertTrue(
            WarehouseUser::query()
                ->where([
                    'warehouse_id' => $warehouseId,
                    'user_id' => $commodity1->user_id,
                ])
                ->exists()
        );

        /**
         * 首次上架成功，继续测试后续上架
         */
        // 整理新的头程数据
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => $warehouseId,
        ]);
        $warehouseEntryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
        ]);
        $warehouseEntryBoxItem = factory(InboundOrderBoxItem::class)->create([
            'box_id' => $warehouseEntryBox->id,
            'commodity_id' => $commodity1->id,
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
            ->orderBy('id')
            ->first();

        // 整理需要上架的商品数据
        $requestData = [
            'warehouse_id' => $warehouseId,
        ];
        $shelvesData = [
            [
                'commodity_id' => $commodity1->id,
                'SKU' => $commodity1->SKU,
                'storage_area' => $storage->storage_area,
                'container_id' => $storage->container_id,
                'count' => 10,
                'maxcount' => '30',
                'container_type' => $storage->container_type,
            ]
        ];
        $requestData['shelves_data'] = $shelvesData;

        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();
        // 首先查看储位是否被占用
        $storage->refresh();
        $this->assertEquals($commodity1->id, $storage->commodity_id);
        $this->assertEquals(30, $storage->maxcount);
        $this->assertEquals(10, $storage->total_mounted_count);
        // 批次是否成功被创建
        $warehouseStorageCommodity = WarehouseStorageBoxCommodity::query()
            ->where('container_id', $storage->container_id)
            ->where('commodity_id', $commodity1->id)
            ->where('warehouse_id', $warehouseId)
            ->first();

        if (empty($warehouseStorageCommodity)) {
            throw new \Exception('批次创建失败');
        }
        // 批次数据是否正确
        $this->assertEquals(InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY, $warehouseStorageCommodity->source);
        $this->assertEquals(10, $warehouseStorageCommodity->count);
        $this->assertEquals($warehouseStorageCommodity->source_id, $commodity1->id);

        // 查看下出入库日志
        $log = WarehouseInventoryLog::query()->orderByDesc('id')->first();
        // 出入库这里记载的应该就是卡板区了
        $this->assertEquals(Warehouse::CONTAINER_AREA_TYPE_TRAY, $log->container_type);

        // 查看发货区域表是否正常创建
        $warehouseCommodityArea = CommodityWarehouse::query()
            ->where('commodity_id', $commodity1->id)
            ->where('warehouse_id', $warehouseId)
            ->first();
        $this->assertEquals(Warehouse::AREA_RACK, $warehouseCommodityArea->storage_area);

        /**
         * 测试同一密集区，继续上架
         */
        // 整理新的头程数据
        // 沿用之前密集区储位
        // 整理需要上架的商品数据
        $requestData = [
            'warehouse_id' => $warehouseId,
        ];
        $shelvesData = [
            [
                'commodity_id' => $commodity1->id,
                'SKU' => $commodity1->SKU,
                'storage_area' => $storage->storage_area,
                'container_id' => $storage->container_id,
                'count' => 5,
                'maxcount' => '40',
                'container_type' => $storage->container_type,
            ]
        ];
        $requestData['shelves_data'] = $shelvesData;

        // 创建太快，put_on_at会相同，所以这里等待一秒
        sleep(1);
        $this->adminSignIn()->post($url, $requestData)->assertOk();
        // 首先查看储位是否被占用
        $storage->refresh();
        $this->assertEquals($commodity1->id, $storage->commodity_id);
        $this->assertEquals(40, $storage->maxcount);
        $this->assertEquals(15, $storage->total_mounted_count);
        // 批次是否成功被创建
        $warehouseStorageCommodity = WarehouseStorageBoxCommodity::query()
            ->where('container_id', $storage->container_id)
            ->where('commodity_id', $commodity1->id)
            ->where('warehouse_id', $warehouseId)
            ->orderBy('put_on_at', 'desc')
            ->first();

        if (empty($warehouseStorageCommodity)) {
            throw new \Exception('批次创建失败');
        }
        // 批次数据是否正确
        $this->assertEquals(InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY, $warehouseStorageCommodity->source);
        $this->assertEquals(5, $warehouseStorageCommodity->count);
        $this->assertEquals($warehouseStorageCommodity->source_id, $commodity1->id);

        // 查看发货区域表是否正常创建
        $warehouseCommodityArea = CommodityWarehouse::query()
            ->where('commodity_id', $commodity1->id)
            ->where('warehouse_id', $warehouseId)
            ->first();
        $this->assertEquals(Warehouse::AREA_RACK, $warehouseCommodityArea->storage_area);

        /** 测试这个用户有配置了密集区储位，然后上到了一个不在配置中的储位，应当无法上架成功 */
        Config::set('stack_storage', [
            'open' => true,
            $commodity1->user_id => [
                $warehouseId => [
                    'start' => 80,
                    'end' => 90,
                ]
            ],
        ]);
        $requestData = [
            'warehouse_id' => $warehouseId,
        ];
        $shelvesData = [
            [
                'commodity_id' => $commodity1->id,
                'SKU' => $commodity1->SKU,
                'storage_area' => $storage->storage_area,
                'container_id' => $storage->container_id,
                'count' => 5,
                'maxcount' => '40',
            ]
        ];
        $requestData['shelves_data'] = $shelvesData;
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertStatus(422);

        factory(WarehouseStorage::class)->create([
            'commodity_id' => null,
            'storage_area' => Warehouse::AREA_STACK,
            'warehouse_id' => $warehouseId,
            'container_id' => 80,
        ]);
        // 但是上架到归属其的配置，应当成功
        $requestData = [
            'warehouse_id' => $warehouseId,
        ];
        $shelvesData = [
            [
                'commodity_id' => $commodity1->id,
                'SKU' => $commodity1->SKU,
                'storage_area' => Warehouse::AREA_STACK,
                'container_id' => 80,
                'count' => 5,
                'maxcount' => '1000',
            ]
        ];
        $requestData['shelves_data'] = $shelvesData;
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertStatus(200);

        /** 测试这个用户没有配置过储位，但是上架到了归属别人的储位，应当无法上架成功 */
        Config::set('stack_storage', [
            'open' => true,
            80000 => [
                $warehouseId => [
                    'start' => 51,
                    'end' => 90,
                ]
            ],
        ]);

        factory(WarehouseStorage::class)->create([
            'commodity_id' => null,
            'storage_area' => Warehouse::AREA_STACK,
            'warehouse_id' => $warehouseId,
            'container_id' => 51,
        ]);
        $requestData = [
            'warehouse_id' => $warehouseId,
        ];
        $shelvesData = [
            [
                'commodity_id' => $commodity1->id,
                'SKU' => $commodity1->SKU,
                'storage_area' => Warehouse::AREA_STACK,
                'container_id' => 51,
                'count' => 5,
                'maxcount' => '40',
            ]
        ];
        $requestData['shelves_data'] = $shelvesData;
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertStatus(422);

        // 但是上架到一个未分配给别人的储位，应当能成功
        $requestData = [
            'warehouse_id' => $warehouseId,
        ];

        factory(WarehouseStorage::class)->create([
            'commodity_id' => null,
            'storage_area' => Warehouse::AREA_STACK,
            'warehouse_id' => $warehouseId,
            'container_id' => 91,
        ]);
        $shelvesData = [
            [
                'commodity_id' => $commodity1->id,
                'SKU' => $commodity1->SKU,
                'storage_area' => Warehouse::AREA_STACK,
                'container_id' => 91,
                'count' => 5,
                'maxcount' => '40',
            ]
        ];
        $requestData['shelves_data'] = $shelvesData;
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertStatus(200);

        /** 如果没有启用，那么应当随意上架，不受限制 */
        Config::set('stack_storage', [
            'open' => false,
            80000 => [
                $warehouseId => [
                    'start' => 51,
                    'end' => 90,
                ]
            ],
        ]);
        $requestData = [
            'warehouse_id' => $warehouseId,
        ];
        $shelvesData = [
            [
                'commodity_id' => $commodity1->id,
                'SKU' => $commodity1->SKU,
                'storage_area' => Warehouse::AREA_STACK, //因为是顺序取的，这里应当是密集区50号储位
                'container_id' => 51,
                'count' => 5,
                'maxcount' => '40',
            ]
        ];
        $requestData['shelves_data'] = $shelvesData;
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertStatus(200);
    }

    public function testValidateShelvesArray()
    {
        $url = route('admin.scattered-put-away.shelves');
        $requestData = [
            'warehouse_id' => 1,
        ];
        $shelvesData = '';
        $requestData['shelves_data'] = $shelvesData;
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertStatus(400);
        $this->assertEquals('上架数据不存在', $response->json('message'));

        $shelvesData = '123';
        $requestData['shelves_data'] = $shelvesData;
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertStatus(400);
        $this->assertEquals('上架数据格式错误', $response->json('message'));

        $shelvesData = [
            [
            ]
        ];
        $requestData['shelves_data'] = $shelvesData;
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertStatus(400);
        $this->assertEquals('商品id必须传递', $response->json('message'));

        $shelvesData = [
            [
                'commodity_id' => 1,
            ]
        ];
        $requestData['shelves_data'] = $shelvesData;
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertStatus(400);
        $this->assertEquals('商品数量必须填写', $response->json('message'));

        $shelvesData = [
            [
                'commodity_id' => 1,
                'count' => 1,
            ]
        ];
        $requestData['shelves_data'] = $shelvesData;
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertStatus(400);
        $this->assertEquals('区域类型必须填写', $response->json('message'));

        $shelvesData = [
            [
                'commodity_id' => 1,
                'count' => 1,
                'storage_area' => Warehouse::AREA_STACK
            ]
        ];
        $requestData['shelves_data'] = $shelvesData;
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertStatus(400);
        $this->assertEquals('最大存放数量必须填写', $response->json('message'));

        $shelvesData = [
            [
                'commodity_id' => 1,
                'count' => 1,
                'storage_area' => Warehouse::AREA_STACK,
                'maxcount' => 1,
            ]
        ];
        $requestData['shelves_data'] = $shelvesData;
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertStatus(400);
        $this->assertEquals('存放储位信息必须填写', $response->json('message'));

        $commodity = factory(Commodity::class)->create();
        $shelvesData = [
            [
                'commodity_id' => $commodity->id,
                'count' => 1,
                'storage_area' => Warehouse::AREA_STACK,
                'maxcount' => 1,
                'container_id' => 51,
            ]
        ];
        $requestData['shelves_data'] = $shelvesData;
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertStatus(200);
    }

    /**
     * 测试一下预处理头程上架
     * @return void
     */
    public function testPreprocessInboundBox()
    {
        $url = route('admin.scattered-put-away.shelves');
        $warehouseId = 1;
        $commodity1 = factory(Commodity::class)->create();

        // 查找一个流通区储位
        $storage = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_RACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', $warehouseId)
            ->orderBy('id')
            ->first();
        // 整理需要上架的商品数据
        $requestData = [
            'warehouse_id' => $warehouseId,
            'is_preprocess' => true,
        ];
        $shelvesData = [
            [
                'commodity_id' => $commodity1->id,
                'SKU' => $commodity1->SKU,
                'storage_area' => $storage->storage_area,
                'container_id' => $storage->container_id,
                'count' => 10,
                'maxcount' => '10',
            ]
        ];
        $requestData['shelves_data'] = $shelvesData;

        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertStatus(400)
            ->assertJson([
                'message' => '入库单零星上架，入库单编码不能为空',
            ]);

        $requestData['entry_id'] = '1234567890';
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertStatus(400)
            ->assertJson([
                'message' => '入库单零星上架，入库单箱子号不能为空',
            ]);

        $requestData['box_id'] = '1';
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertStatus(422)
            ->assertJson([
               'message' => '指定上架的入库单不存在',
            ]);

        $inbound = factory(InboundOrder::class)->create([
            'warehouse_id' => $warehouseId,
        ]);
        $inbound->state = InboundOrder::STATE_SHIPPING;
        $inbound->save();
        $requestData['entry_id'] = $inbound->entryId;
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertStatus(422)
            ->assertJson([
              'message' => '只有快递类型头程单可以进行入库单零星上架',
            ]);

        $inbound = factory(InboundOrder::class)->create([
            'warehouse_id' => $warehouseId,
            'entry_type' => InboundOrder::TYPE_EXPRESS,
            'item_mounted_count' => 0,
            'item_real_count' => 0,
        ]);
        $inbound->state = InboundOrder::STATE_SHIPPING;
        $inbound->save();
        $requestData['entry_id'] = $inbound->entryId;
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertStatus(422)
            ->assertJson([
              'message' => '指定上架的入库单箱子不存在',
            ]);

        $box = factory(InboundOrderBox::class)->create([
            'entry_id' => $inbound->id,
            'boxId' => 1,
        ]);
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertStatus(422)
            ->assertJson([
                'message' => '指定的入库单箱子状态不正确，请先完成入库单签收操作',
            ]);

        // 处理箱子状态，改为预处理
        $box->state = InboundOrderBox::STATE_RECEIVED;
        $box->save();
        // 生成一下箱子内的商品
        $boxItem = factory(InboundOrderBoxItem::class)->create([
            'box_id' => $box->id,
            'commodity_id' => 1234567890,
            'count' => 10,
            'mounted_count' => 0,
            'real_count' => 0,
        ]);
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertStatus(422)
            ->assertJson([
                'message' => '本次上架的产品，不在指定的头程箱子中',
            ]);

        $boxItem->commodity_id = $commodity1->id;
        $boxItem->save();
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();

        // 查看一下上架后的一些状态
        $inbound->refresh();
        $this->assertEquals(10, $inbound->item_mounted_count);
        $this->assertEquals(10, $inbound->item_real_count);

        $boxItem->refresh();
        $this->assertEquals(10, $boxItem->mounted_count);
        $this->assertEquals(10, $boxItem->real_count);
    }
}
// @codingStandardsIgnoreEnd
