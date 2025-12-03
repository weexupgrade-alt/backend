<?php

namespace Tests\old\Unit\Controllers\Http\Controllers\Admin;

use App\BackendTask;
use App\Commodity;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\Models\WarehouseStorageCommodityBacklog;
use App\Models\WarehouseStorageTask;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\TestCase;
use Tests\old\Traits\SignIn;

// @codingStandardsIgnoreStart
class WarehouseCommoditiesControllerTest extends TestCase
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
        });
    }

    public function testIndexLikeName()
    {
        $commodity = factory(Commodity::class)->create([
            'declareChineseName' => '中文名称',
            'declareEnglishName' => 'english name',
            'user_id' => 80000,
        ]);
        $container1 = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $storageBox1 = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container1->id,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        factory(WarehouseStorageBoxCommodity::class)->create([
            'user_id' => 80000,
            'commodity_id' => $commodity,
            'warehouse_id' => 1,
            'container_id' => $container1->container_id,
            'storage_area' => Warehouse::AREA_RACK,
            'box_id' => $storageBox1->id,
        ]);
        // 进行登陆
        $this->adminSignIn();

        $response = $this->get('/admin/warehouse-commodities');
        $this->assertCount(1, $response->json()['data']['data']);

        // 进行搜索
        $response = $this->get('/admin/warehouse-commodities?' . http_build_query([
                'name' => '不相干的名称',
            ]));
        $this->assertCount(0, $response->json()['data']['data']);

        // 模糊搜索中文名称
        $response = $this->get('/admin/warehouse-commodities?' . http_build_query([
                'name' => '文名',
            ]));
        $this->assertCount(1, $response->json()['data']['data']);
        // 中文全称搜索
        $response = $this->get('/admin/warehouse-commodities?' . http_build_query([
                'name' => '中文名称',
            ]));
        $this->assertCount(1, $response->json()['data']['data']);

        // 英文模糊搜索
        $response = $this->get('/admin/warehouse-commodities?' . http_build_query([
                'name' => 'ish na',
            ]));
        $this->assertCount(1, $response->json()['data']['data']);
        // 英文全称搜索
        $response = $this->get('/admin/warehouse-commodities?' . http_build_query([
                'name' => 'english name',
            ]));
        $this->assertCount(1, $response->json()['data']['data']);
    }

    /**
     * @group WarehouseCommodities
     * @return void
     */
    public function testIndexBatchQuery(): void
    {
        $arrData = [
            'commodity1' => factory(Commodity::class)->create([
                'SKU' => 'SKU_001',
                'barCode' => 'BARCODE_001',
                'user_id' => 80000,
            ]),
            'commodity2' => factory(Commodity::class)->create([
                'SKU' => 'SKU_002',
                'barCode' => 'BARCODE_002',
                'user_id' => 80000,
            ]),
        ];

        $container1 = factory(WarehouseStorage::class)->create([
            'commodity_id' => $arrData['commodity1']->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $storageBox1 = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container1->id,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $container2 = factory(WarehouseStorage::class)->create([
            'commodity_id' => $arrData['commodity1']->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $storageBox2 = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container2->id,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $arrWarehouseData = [
            'ware1' => factory(WarehouseStorageBoxCommodity::class)->create([
                'user_id' => 80000,
                'commodity_id' => $arrData['commodity1'],
                'warehouse_id' => 1,
                'container_id' => $container1->container_id,
                'storage_area' => Warehouse::AREA_RACK,
                'box_id' => $storageBox1->id,
            ]),
            'ware2' => factory(WarehouseStorageBoxCommodity::class)->create([
                'user_id' => 80000,
                'commodity_id' => $arrData['commodity2'],
                'warehouse_id' => 1,
                'container_id' => $container2->container_id,
                'storage_area' => Warehouse::AREA_RACK,
                'box_id' => $storageBox2->id,
            ]),
        ];

        // 进行登陆
        $this->adminSignIn();
        // 查询一个sku
        $response = $this->get('/admin/warehouse-commodities?' . http_build_query([
                'multiSkuOrBarCode' => $arrData['commodity1']->SKU,
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(1, $content['data']['total']);

        //  查询多个sku
        $response = $this->get('/admin/warehouse-commodities?' . http_build_query([
                'multiSkuOrBarCode' => $arrData['commodity1']->SKU . ',' . $arrData['commodity2']->SKU,
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(2, $content['data']['total']);

        //  查询一个 barCode
        $response = $this->get('/admin/warehouse-commodities?' . http_build_query([
                'multiSkuOrBarCode' => $arrData['commodity1']->barCode,
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(1, $content['data']['total']);

        // 查询多个codeBar
        $response = $this->get('/admin/warehouse-commodities?' . http_build_query([
                'multiSkuOrBarCode' => $arrData['commodity1']->barCode . ',' . $arrData['commodity2']->barCode,
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(2, $content['data']['total']);
    }

    /**
     * 测试库存查询
     * @group WarehouseCommodities
     * @return void
     */
    public function testIndexQueries(): void
    {
        $arrData = [
            factory(Commodity::class)->create([
                'state' => 'enabled',
            ]),
            factory(Commodity::class)->create([
                'state' => 'disabled',
            ]),
        ];
        $containers = [];

        foreach ($arrData as $commodity) {
            $container = factory(WarehouseStorage::class)->create([
                'commodity_id' => $commodity->id,
                'warehouse_id' => 1,
                'storage_area' => Warehouse::AREA_RACK,
            ]);
            $storageBox = factory(WarehouseStorageBox::class)->create([
                'container_id' => $container->id,
                'storage_area' => Warehouse::AREA_RACK,
            ]);
            factory(WarehouseStorageBoxCommodity::class)->create([
                'user_id' => $commodity->user_id,
                'commodity_id' => $commodity->id,
                'warehouse_id' => 1,
                'container_id' => $container->container_id,
                'storage_area' => Warehouse::AREA_RACK,
                'released_at' => null,
                'box_id' => $storageBox->id,
            ]);
            $containers[$commodity->id] = $container;
        }

        // 查询用户产品库存
        foreach ($arrData as $commodity) {
            $response = $this->adminSignIn()->get(route('admin.warehouse-commodities.index', ['user_id' => $commodity->user_id]));
            $response->assertSee($commodity->id);
        }
        // 查询用户 禁用/启用 的产品库存
        foreach ($arrData as $commodity) {
            $isEnabled = $commodity->state == 'enabled' ? 'false' : 'true';
            $response = $this->adminSignIn()->get(route('admin.warehouse-commodities.index', ['isEnabled' => $isEnabled]));
            $response->assertDontSee($commodity->id);
        }
        // 查询产品中文名称库存
        foreach ($arrData as $commodity) {
            $response = $this->adminSignIn()->get(route('admin.warehouse-commodities.index', ['name' => $commodity->declareChineseName]));
            $response->assertSee($commodity->id);
        }
        // 查询产品英文名称库存
        foreach ($arrData as $commodity) {
            $response = $this->adminSignIn()->get(route('admin.warehouse-commodities.index', ['name' => $commodity->declareEnglishName]));
            $response->assertSee($commodity->id);
        }
        // 查询仓库的产品库存
        foreach ($arrData as $commodity) {
            $container = $containers[$commodity->id];
            $response = $this->adminSignIn()->get(route('admin.warehouse-commodities.index', ['warehouseId' => $container->warehouse_id]));
            $response->assertSee($commodity->id);
        }
        // 查询储位的产品库存
        foreach ($arrData as $commodity) {
            $container = $containers[$commodity->id];
            $response = $this->adminSignIn()->get(
                route(
                    'admin.warehouse-commodities.index',
                    [
                        'storage_area' => $container->storage_area
                    ]
                )
            );
            $response->assertSee($commodity->id);
        }
        // 查询储位的产品库存
        foreach ($arrData as $commodity) {
            $container = $containers[$commodity->id];
            $response = $this->adminSignIn()->get(
                route(
                    'admin.warehouse-commodities.index',
                    [
                        'container_id' => $container->container_id,
                    ]
                )
            );
            $response->assertSee($commodity->id);
        }
        // 查询储位的产品库存
        foreach ($arrData as $commodity) {
            $container = $containers[$commodity->id];
            $response = $this->adminSignIn()->get(
                route(
                    'admin.warehouse-commodities.index',
                    [
                        'container_id' => $container->container_id,
                        'storage_area' => $container->storage_area
                    ]
                )
            );
            $response->assertSee($commodity->id);
        }
    }

    /**
     * 测试库存查询按照库存数排序
     * @group WarehouseCommodities
     * @return void
     */
    public function testIndexOrderByInStockCount(): void
    {
        $arrData = factory(Commodity::class, 3)->create();

        foreach ($arrData as $key => $commodity) {
            $container = factory(WarehouseStorage::class)->create([
                'commodity_id' => $commodity->id,
                'warehouse_id' => 1,
                'storage_area' => Warehouse::AREA_RACK,
            ]);
            $storageBox = factory(WarehouseStorageBox::class)->create([
                'container_id' => $container->id,
                'storage_area' => Warehouse::AREA_RACK,
            ]);
            factory(WarehouseStorageBoxCommodity::class)->create([
                'user_id' => $commodity->user_id,
                'commodity_id' => $commodity->id,
                'warehouse_id' => 1,
                'container_id' => $container->container_id,
                'storage_area' => Warehouse::AREA_RACK,
                'released_at' => null,
                'mounted_count' => ($key + 1) * 10,
                'box_id' => $storageBox->id,
            ]);
        }

        // 查询用户产品库存
        $response = $this->adminSignIn()->get(route('admin.warehouse-commodities.index', ['orderBy' => 'in_stock_count', 'orderDir' => 'desc']));
        $content = $response->decodeResponseJson();
        // 返回的数据按 in_stock_count 逆序排列
        $length = $arrData->count();
        foreach ($arrData as $key => $commodity) {
            $assertCount = ($length - $key) * 10;
            $this->assertEquals($assertCount, $content['data']['data'][$key]['in_stock_count']);
        }
    }

    /**
     * 测试库存查询获取运输中产品数量
     * @group WarehouseCommodities
     * @return void
     */
    public function testIndexQueryShippingCount(): void
    {
        $commodity = factory(Commodity::class)->create();
        $container = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $storageBox = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container->id,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        factory(WarehouseStorageBoxCommodity::class)->create([
            'user_id' => $commodity->user_id,
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'container_id' => $container->container_id,
            'storage_area' => Warehouse::AREA_RACK,
            'released_at' => null,
            'box_id' => $storageBox->id,
        ]);
        $stateList = [InboundOrder::STATE_CONFIRMED, InboundOrder::STATE_SHIPPING, InboundOrder::STATE_RESERVED];
        $shippingCount = count($stateList);
        for ($i = 0; $i < $shippingCount; $i++) {
            $entry = factory(InboundOrder::class)->create([
                'user_id' => $commodity->user_id,
                'warehouse_id' => 1,
            ]);
            $state = $stateList[$i];
            $entry->changeState($state);
            factory(InboundOrderBoxItem::class)->create([
                'commodity_id' => $commodity->id,
                'count' => 1,
                'box_id' => factory(InboundOrderBox::class)->create([
                    'entry_id' => $entry->id
                ])
            ]);
        }

        // 查询用户产品库存
        $this->adminSignIn()->get(route('admin.warehouse-commodities.index', ['user_id' => $commodity->user_id]))
            ->assertStatus(200)
            ->assertJsonFragment(['shipping_count' => $shippingCount]);
    }

    /**
     * 测试库存查询仅在途产品
     * @group WarehouseCommodities
     * @return void
     */
    public function testIndexQueryShippingOnlyCount(): void
    {
        $commodity = factory(Commodity::class)->create();
        $shippingCount = 3;
        $entry = factory(InboundOrder::class)->create([
            'user_id' => $commodity->user_id,
            'warehouse_id' => 1,
        ]);
        $entry->changeState(InboundOrder::STATE_SHIPPING);
        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'count' => $shippingCount,
            'box_id' => factory(InboundOrderBox::class)->create([
                'entry_id' => $entry->id
            ])
        ]);

        // 只有在途产品时，仍能查询到
        $this->adminSignIn()->get(route('admin.warehouse-commodities.index', ['multiSkuOrBarCode' => $commodity->barCode]))
            ->assertStatus(200)
            ->assertJsonFragment(['shipping_count' => $shippingCount]);
    }

    /**
     * 测试库存查询获取在途产品数量 - 已删除的头程要排除
     * @group WarehouseCommodities
     * @return void
     */
    public function testIndexQueryDeletedShippingCount(): void
    {
        $commodity = factory(Commodity::class)->create();
        $entry = factory(InboundOrder::class)->create([
            'user_id' => $commodity->user_id,
            'warehouse_id' => 1,
        ]);
        $entry->changeState(InboundOrder::STATE_SHIPPING);
        $entry->delete();
        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'count' => 100,
            'box_id' => factory(InboundOrderBox::class)->create([
                'entry_id' => $entry->id
            ])
        ]);
        // 查询用户产品库存
        $this->adminSignIn()->get(route('admin.warehouse-commodities.index', ['user_id' => $commodity->user_id]))
            ->assertStatus(200)
            ->assertJsonFragment(['shipping_count' => 0]);
    }

    /**
     * 测试导出库存显示多个密集区储位
     * @group WarehouseCommodities
     * @return void
     * @group ExcelExport
     */
    public function testExport(): void
    {
        $commodity = factory(Commodity::class)->create([
            'state' => 'enabled',
        ]);
        $container = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $storageBox = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container->id,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        factory(WarehouseStorageBoxCommodity::class)->create([
            'user_id' => $commodity->user_id,
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'container_id' => $container->container_id,
            'storage_area' => Warehouse::AREA_RACK,
            'released_at' => null,
            'box_id' => $storageBox->id,
        ]);
        $stackContainers = [];

        for ($i = 0; $i < 3; $i++) {
            $stackContainer = factory(WarehouseStorage::class)->create([
                'commodity_id' => $commodity->id,
                'warehouse_id' => 1,
                'storage_area' => Warehouse::AREA_STACK,
            ]);
            $storageBox = factory(WarehouseStorageBox::class)->create([
                'container_id' => $stackContainer->id,
                'storage_area' => Warehouse::AREA_RACK,
            ]);
            factory(WarehouseStorageBoxCommodity::class)->create([
                'user_id' => $commodity->user_id,
                'commodity_id' => $commodity->id,
                'warehouse_id' => 1,
                'container_id' => $stackContainer->container_id,
                'storage_area' => Warehouse::AREA_STACK,
                'released_at' => null,
                'box_id' => $storageBox->id,
            ]);
            $stackContainers[] = $stackContainer;
        }
        $response = $this->adminSignIn()->get(
            route(
                'admin.warehouse-commodities.index',
                [
                    'user_id' => $commodity->user_id,
                    'exportExcel' => true
                ]
            )
        );
        $response->assertStatus(200);//异步导出只会返回状态码200，无法断言具体内容
        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);
        $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
        $this->assertTrue($res);
//        $response->assertDownload();
//        // 显示流通区储位的ID
//        $response->assertSee($container->conainer_id);
//        // 显示密集区储位的ID
//        foreach ($stackContainers as $stackContainer) {
//            $response->assertSee($stackContainer->conainer_id);
//        }
    }

    /**
     * 测试储位筛选
     * @group WarehouseCommodities
     */
    public function testIndexWithContainerFilter()
    {
        $commodity = factory(Commodity::class)->create([
            'SKU' => 'SKU_001',
            'barCode' => 'BARCODE_001',
            'user_id' => 80000,
        ]);
        $containerRack = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $storageBox = factory(WarehouseStorageBox::class)->create([
            'container_id' => $containerRack->id,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $commodity->user_id,
            'commodity_id' => $commodity->id,
            'container_id' => $containerRack->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'box_id' => $storageBox->id,
        ]);
        $containerStack = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_STACK,
        ]);
        $storageBox = factory(WarehouseStorageBox::class)->create([
            'container_id' => $containerStack->id,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $commodity->user_id,
            'commodity_id' => $commodity->id,
            'container_id' => $containerStack->container_id,
            'warehouse_id' => 1,
            'released_at' => null,
            'storage_area' => Warehouse::AREA_STACK,
            'box_id' => $storageBox->id,
        ]);

        // 查询流通区、密集区 域，应当能查到；
        $response = $this->adminSignIn()->get('/admin/warehouse-commodities?' . http_build_query([
                'warehouseId' => 1,
                'storage_area' => Warehouse::AREA_RACK,
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(1, $content['data']['total']);

        $response = $this->adminSignIn()->get('/admin/warehouse-commodities?' . http_build_query([
                'warehouseId' => 1,
                'storage_area' => Warehouse::AREA_STACK,
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(1, $content['data']['total']);

        // 查询流通区 + 流通区储位，应当能查到：
        $response = $this->adminSignIn()->get('/admin/warehouse-commodities?' . http_build_query([
                'warehouseId' => 1,
                'storage_area' => Warehouse::AREA_RACK,
                'container_id' => $containerRack->container_id
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(1, $content['data']['total']);

        // 查询流通区 + 密集区储位，应当查不到：
        $response = $this->adminSignIn()->get('/admin/warehouse-commodities?' . http_build_query([
                'warehouseId' => 1,
                'storage_area' => Warehouse::AREA_RACK,
                'container_id' => $containerStack->container_id
            ]));
        $content = json_decode($response->content(), true);
        $this->assertEquals(0, $content['data']['total']);
    }

    /**
     * 大宗头程上级列表，进行一些补充测试
     * @group warehouse-commodities-test
     */
    public function testWarehouseCommodities()
    {
        // 整理一些数据
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);

        // 大宗储位表
        $storage = factory(WarehouseStorage::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'type' => WarehouseStorage::TYPE_BOX,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $commodity->id,
            'is_transport' => false,
        ]);

        // 大宗箱子表
        $box = factory(WarehouseStorageBox::class)->create([
            'container_id' => $storage->id,
        ]);

        // 大宗箱子物品表
        factory(WarehouseStorageBoxCommodity::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $box->id,
            'mounted_count' => 20,
            'storage_area' => Warehouse::AREA_RACK,
            'warehouse_id' => 1,
            'source' => WarehouseStorage::SOURCE_WAREHOUSE_ENTRY,
            'box_id' => $box->id,
        ]);

        // 开始进行查询
        $baseUrl = 'admin.warehouse-commodities.index';

        $response = $this->adminSignIn()->get(route($baseUrl))->assertOk();
        $content = json_decode($response->content(), true);
        // 首先 应该只能查出来一条库存记录
        $this->assertEquals(1, $content['data']['total']);
        // 设置的来源是 source, 那么 source 这里应该有储位数据
        $this->assertEquals(20, $content['data']['data'][0]['in_stock_count_detail']['bulk_warehouse_entry']);

        // 加一个排序条件查看结果是否符合预期
        $response = $this->adminSignIn()->get(route($baseUrl, [
            'orderBy' => 'bulk_warehouse_entry'
        ]))->assertOk();
        $content = json_decode($response->content(), true);
        // 首先 应该只能查出来一条库存记录
        $this->assertEquals(1, $content['data']['total']);
        // 设置的来源是 source, 那么 source 这里应该有储位数据
        $this->assertEquals(20, $content['data']['data'][0]['in_stock_count_detail']['bulk_warehouse_entry']);
    }

    /**
     * 库存锁定数量
     * @group testWarehouseCommoditiesLockTotalCount
     * @return void
     */
    public function testWarehouseCommoditiesLockTotalCount()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        // 大宗储位表
        $storage = factory(WarehouseStorage::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
            'type' => WarehouseStorage::TYPE_BOX,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $commodity->id,
            'is_transport' => false,
        ]);

        // 大宗箱子表
        $box = factory(WarehouseStorageBox::class)->create([
            'container_id' => $storage->id,
        ]);

        // 大宗箱子物品表
        factory(WarehouseStorageBoxCommodity::class)->create([
            'commodity_id' => $commodity->id,
            'mounted_count' => 20,
            'storage_area' => Warehouse::AREA_RACK,
            'warehouse_id' => 1,
            'source' => WarehouseStorage::SOURCE_WAREHOUSE_ENTRY,
            'box_id' => $box->id,
        ]);
        // 开始进行查询
        $baseUrl = 'admin.warehouse-commodities.index';

        $response = $this->adminSignIn()->get(route($baseUrl))->assertOk();
        $content = json_decode($response->content(), true);
        // 首先 应该只能查出来一条库存记录
        $this->assertEquals(1, $content['data']['total']);
        //锁定数为 0
        $this->assertEquals(0, $content['data']['data'][0]['in_stock_count_detail']['lock_total_count']);

        //出库单
        factory(WarehouseStorageCommodityBacklog::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => $commodity->id,
            'count' => 10,
            'warehouses_storages_id' => $storage->id,
            'status' => WarehouseStorageCommodityBacklog::STATUS_DRAFT,
            'source' => WarehouseStorageCommodityBacklog::SOURCE_ORDER,
        ]);

        //弃置
        factory(WarehouseStorageCommodityBacklog::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => $commodity->id,
            'count' => 10,
            'warehouses_storages_id' => $storage->id,
            'status' => WarehouseStorageCommodityBacklog::STATUS_DRAFT,
            'source' => WarehouseStorageCommodityBacklog::SOURCE_COMMODITY_DISCARD,
        ]);

        //零星下架
        factory(WarehouseStorageCommodityBacklog::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => $commodity->id,
            'count' => 10,
            'warehouses_storages_id' => $storage->id,
            'status' => WarehouseStorageCommodityBacklog::STATUS_DRAFT,
            'source' => WarehouseStorageTask::SOURCE_SCATTERED_PUT_AWAY,
        ]);

        //跨区转移
        factory(WarehouseStorageCommodityBacklog::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => $commodity->id,
            'count' => 10,
            'warehouses_storages_id' => $storage->id,
            'status' => WarehouseStorageCommodityBacklog::STATUS_DRAFT,
            'source' => WarehouseStorageTask::SOURCE_COMMODITY_CROSS_AREA_TRANSFER,
        ]);

        //同区转移只生成 task
        factory(WarehouseStorageTask::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => $commodity->id,
            'count' => 10,
            'status' => WarehouseStorageCommodityBacklog::STATUS_DRAFT,
            'source_type' => WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER,
        ]);

        $response = $this->adminSignIn()->get(route($baseUrl))->assertOk();
        $content = json_decode($response->content(), true);
        $this->assertEquals(1, $content['data']['total']);
        //库存锁定数=50，同区转移+Backlog锁定之和
        $this->assertEquals(50, $content['data']['data'][0]['in_stock_count_detail']['lock_total_count']);
    }
}
// @codingStandardsIgnoreEnd
