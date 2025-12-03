<?php

namespace Tests\Feature\Admin;

use App\BackendTask;
use App\Commodity;
use App\CommodityWarehouse;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\Models\Async\ExportOrder;
use App\OrderItem;
use App\OutboundOrder;
use App\Services\Internal\Notify\Feishu;
use App\User;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Redis;
use Illuminate\Testing\TestResponse;
use Tests\old\FeatureTestCase;

class WarehouseCommoditiesControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $user = User::query()->first();
        $this->user = $user;
        factory(Commodity::class)->createMany([
            [
                'user_id' => $user->id,
                'barCode' => 'rem',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'et',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'ea',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'blanditiis',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'aliquam',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'mollitia',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'aut',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'fuga',
                'state' => 'enabled',
            ],
            [
                'user_id' => $user->id,
                'barCode' => 'fuga1',
                'state' => 'disabled',
            ]
        ]);
    }

    public function tearDown(): void
    {
        \Mockery::close(); // 确保 Mockery 在测试结束后清理
        parent::tearDown();
    }

    /**
     * 测试查看批次信息
     */
    public function testBatch()
    {
        $commodity = factory(Commodity::class)->create();
        $container = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $storageBox = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container->id,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        for ($i = 0; $i < 10; $i++) {
            factory(WarehouseStorageBoxCommodity::class)->create([
                'user_id' => 80000,
                'warehouse_id' => $container->warehouse_id,
                'commodity_id' => $commodity->id,
                'storage_area' => Warehouse::AREA_RACK,
                'container_id' => $container->container_id,
                'mounted_count' => $this->faker->randomDigitNotNull(),
                'box_id' => $storageBox->id,
            ]);
        }

        $resp = $this->adminSignIn()->get(route('admin.warehouse-commodities.batch', ['id' => $commodity->id]))
            ->assertStatus(200)->json('data.data');
        $sortedMountedCounts = $mountedCounts = array_column($resp, 'mounted_count');
        rsort($sortedMountedCounts);
        // 断言返回的数据是根据 mounted_count 逆序排序的
        $this->assertEquals($sortedMountedCounts, $mountedCounts);
    }

    /**
     * 验证在途数量，会取对比缓存
     * @group testShippingCount
     */
    public function testShippingCount()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $entry = factory(InboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);
        $entry->state = InboundOrder::STATE_CONFIRMED;
        $entry->save();
        $entryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
        ]);
        // 上架数量超过最大数量
        $entryBoxItem = factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $entryBox->id,
            'count' => 99,
        ]);
        $keys = InboundOrder::shippingCountWarehouseSequinGlobalCacheKeys([
            [
                'warehouse_id' => 1,
                'commodity_id' => $commodity->id,
            ],
        ]);
        $tKey = $keys[0];
        Redis::set($tKey, json_encode([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'shipping_count' => 99,
        ]));
        $resp = $this->adminSignIn()->get(route('admin.warehouse-commodities.index', ['multiSkuOrBarCode' => $commodity->barCode]))
            ->assertStatus(200)->json('data.data.0');
        $this->assertEquals(99, $resp['shipping_count']);
    }

    /**
     * 验证在途数量，会取对比缓存数量和数据库数据
     * @group testShippingFeishuCount
     */
    public function testShippingFeishuCount()
    {
        $feiShuMock = \Mockery::mock(Feishu::class)->makePartial();
        $feiShuMock->shouldReceive('sendNotifyText')->withAnyArgs();
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $entry = factory(InboundOrder::class)->create([
            'user_id' => 80000,
            'warehouse_id' => 1,
        ]);
        $entry->state = InboundOrder::STATE_CONFIRMED;
        $entry->save();
        $entryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
        ]);
        // 上架数量超过最大数量
        $entryBoxItem = factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $entryBox->id,
            'count' => 99,
        ]);
        $keys = InboundOrder::shippingCountWarehouseSequinGlobalCacheKeys([
            [
                'warehouse_id' => 1,
                'commodity_id' => $commodity->id,
            ],
        ]);
        $tKey = $keys[0];
        Redis::set($tKey, json_encode([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'shipping_count' => 90,
        ]));
        $resp = $this->adminSignIn()->get(route('admin.warehouse-commodities.index', ['multiSkuOrBarCode' => $commodity->barCode]))
            ->assertStatus(200)->json('data.data.0');
        $this->assertEquals(99, $resp['shipping_count']);
    }

    /**
     * 测试获取需求数量
     */
    public function testNeedCount()
    {
        $this->withoutExceptionHandling();
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $container = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'commodity_id' => $commodity->id,
        ]);
        $container2 = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_STACK,
            'commodity_id' => $commodity->id,
        ]);
        $storageBox = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container->id,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $storageBox2 = factory(WarehouseStorageBox::class)->create([
            'container_id' => $container2->id,
            'storage_area' => Warehouse::AREA_STACK,
        ]);
        factory(WarehouseStorageBoxCommodity::class)->create([
            'user_id' => $commodity->user_id,
            'warehouse_id' => $container->warehouse_id,
            'commodity_id' => $commodity->id,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => $container->container_id,
            'mounted_count' => $this->faker->randomDigitNotNull(),
            'box_id' => $storageBox->id,
        ]);
        factory(WarehouseStorageBoxCommodity::class)->create([
            'user_id' => $commodity->user_id,
            'warehouse_id' => $container2->warehouse_id,
            'commodity_id' => $commodity->id,
            'storage_area' => Warehouse::AREA_STACK,
            'container_id' => $container2->container_id,
            'mounted_count' => $this->faker->randomDigitNotNull(),
            'box_id' => $storageBox2->id,
        ]);
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $commodity->user_id,
            'warehouse_id' => $container->warehouse_id,
        ]);
        $item = factory(OrderItem::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => OutboundOrder::class,
            'count' => $this->faker->randomDigitNotNull(),
            'commodity_id' => $commodity->id
        ]);
        $order->state = $this->faker->randomElement([OutboundOrder::STATE_WAITING_FOR_SORT, OutboundOrder::STATE_SORTING, OutboundOrder::STATE_SORTED, OutboundOrder::STATE_UNCHARGED]);
        $order->save();

        $resp = $this->adminSignIn()->get(route('admin.warehouse-commodities.index', ['multiSkuOrBarCode' => $commodity->barCode]))
            ->assertStatus(200)->json('data.data.0');
        // 断言need_count是所有未完成的出库单中的需求数量
        $this->assertEquals($item->count, $resp['need_count']);
    }


    /**
     * 查询大宗库存 - 成功
     * @test
     * @group feature/admin
     */
    public function testGetWarehouseCommoditiesSuccess()
    {
        $bulkCommodities = Commodity::query()->where(["barCode" => "fuga", "state" => "enabled", "user_id" => $this->user->id])->first();
        $params = [
            'barCode' => $bulkCommodities->barCode,
            //'categoryId' => 1,
            'isEnabled' => 'true',
            'warehouseId' => 1,
            'userId' => $this->user->id,
            'name' => $bulkCommodities->declareEnglishName
        ];

        $response = $this->adminSignIn()->get(
            route('admin.warehouse-commodities.index', $params)
        );
        $response->assertStatus(200);
        $data = $response->json("data");
        $this->assertEquals(1, $data["total"]);

        //验证declareChineseName
        $params['name'] = $bulkCommodities->declareChineseName;
        $response = $this->adminSignIn()->get(
            route('admin.warehouse-commodities.index', $params)
        );
        $response->assertStatus(200);
        $data = $response->json("data");
        $this->assertEquals(1, $data["total"]);
    }

    /**
     * 查询大宗库存 - 并校验各个类型的库存数量是否正确
     * @test
     * @group feature/admin112
     */
    public function testGetBulkWarehouseCommoditiesCheckCount()
    {
        $bulkCommodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'barCode' => date('ymdH') . rand(1000, 9999),
        ]);

        // 初始化非转运库存 100
        $boxItem1 = factory(WarehouseStorageBoxCommodity::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => factory(WarehouseStorageBox::class)->create([
                'container_id' => factory(WarehouseStorage::class)->create([
                    'warehouse_id' => 1,
                    'type' => WarehouseStorage::TYPE_BOX,
                    'user_id' => $this->user->id,
                    'storage_area' => Warehouse::AREA_RACK,
                    'commodity_id' => $bulkCommodity->id,
                    'is_transport' => false,
                    'letter_container_id' => 'J100',
                    'container_id' => 108,
                ]),
            ]),
            'container_id' => 108,
            'mounted_count' => 88,
            'storage_area' => Warehouse::AREA_RACK,
            'warehouse_id' => 1,
            'source' => WarehouseStorage::SOURCE_WAREHOUSE_ENTRY,
            'released_at' => null,
        ]);

        // 初始化转运库存 200
        factory(WarehouseStorageBoxCommodity::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => factory(WarehouseStorageBox::class)->create([
                'container_id' => factory(WarehouseStorage::class)->create([
                    'warehouse_id' => 1,
                    'type' => WarehouseStorage::TYPE_TRANSPORT_BOX,
                    'user_id' => $this->user->id,
                    'commodity_id' => $bulkCommodity->id,
                    'storage_area' => Warehouse::AREA_RACK,
                    'is_transport' => true,
                    'container_id' => 209,
                ]),
            ]),
            'container_id' => 209,
            'mounted_count' => 99,
            'storage_area' => Warehouse::AREA_RACK,
            'warehouse_id' => 1,
            'source' => WarehouseStorage::SOURCE_RETURN_PLAN_ENTRY,
            'released_at' => null,
        ]);

        // 初始化分拣锁定库存 10
        CommodityWarehouse::updateOrCreate([
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => 1,
        ], [
            'sorting_count' => 10
        ]);

        $response = $this->adminSignIn()->get(
            route('admin.warehouse-commodities.index', [
                'multiSkuOrBarCode' => $bulkCommodity->barCode,
                'warehouseId' => 1,
                'userId' => $this->user->id,
            ])
        );
        $response->assertStatus(200);
        $this->assertStockCount($response);

        // 数组储位编号查询
        $response = $this->adminSignIn()->get(
            route('admin.warehouse-commodities.index', [
                'container_id' => $boxItem1->box->container->container_id,
                'warehouseId' => 1,
            ])
        );
        $response->assertStatus(200);
        $this->assertStockCount($response);

        // 字母储位编号查询
        $response = $this->adminSignIn()->get(
            route('admin.warehouse-commodities.index', [
                'container_id' => $boxItem1->box->container->letter_container_id,
            ])
        );
        $response->assertStatus(200);
        $this->assertStockCount($response);

        // 字母储位编号查询和发货区域同时查询
        $response = $this->adminSignIn()->get(
            route('admin.warehouse-commodities.index', [
                'container_id' => $boxItem1->box->container->letter_container_id,
                'storage_area' => Warehouse::AREA_RACK,
            ])
        );
        $response->assertStatus(200);
        $this->assertStockCount($response);

        // 发货区域查询
        $response = $this->adminSignIn()->get(
            route('admin.warehouse-commodities.index', [
                'storage_area' => Warehouse::AREA_RACK,
            ])
        );
        $response->assertStatus(200);
        $this->assertStockCount($response);
    }

    private function assertStockCount(TestResponse $response)
    {
        $data = $response->json('data.data.0');

        // 断言各个库存情况
        $this->assertEquals(187, $data['in_stock_count']);
        $this->assertEquals(88, $data['in_stock_count_detail']['bulk_warehouse_entry']);
        $this->assertEquals(0, $data['in_stock_count_detail']['from_commodity']);
        $this->assertEquals(99, $data['in_stock_count_detail']['return_plan_entry']);
        $this->assertEquals(187, $data['in_stock_count_detail']['total']);
        $this->assertEquals(10, $data['in_stock_count_detail']['sorting_count']);
        $this->assertEquals(99, $data['in_stock_count_detail']['transport']);
        $this->assertEquals(88, $data['in_stock_count_detail']['non_transport']);
        $this->assertEquals(78, $data['in_stock_count_detail']['non_transport_available']);

        // 断言是否存在新增的字段
        $response->assertSee('has_container_rack');
        $response->assertSee('container_rack');
        $response->assertSee('has_container_stack');
    }

    /**
     * 大宗库存 - 导出 - 成功
     * @test
     * @group feature/admin
     * @group ExcelExport2223
     */
    public function testGetWarehouseCommoditiesExportSuccess()
    {
        $params = [
            'warehouseId' => 1,
            'userId' => $this->user->id,
            'exportExcel' => true,
        ];

        $response = $this->adminSignIn()->get(
            route('admin.warehouse-commodities.index', $params)
        );

        $bulkCommodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'barCode' => date('ymdH') . rand(1000, 9999),
        ]);
        $response->assertStatus(200);
        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);
        $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
        $this->assertTrue($res);
        $taskId = $responseArray['data']['id'];
        // 插入到确认出库单 ID 表
        $response = $this->withHeader('Authorization', 'Bearer ' . config('async_api.api_token'))
            ->post('/async-excel-writer-task-data', [
            'taskId' => $taskId,
            'exportExcel' => true,
            'ids' => $bulkCommodity->id,
            'identifying' => 'AsyncTask',
            'AdminUserId' => 1,
        ]);
        $response->assertStatus(200);
        // 检查数据是否正确
        $res = ExportOrder::query()->where('task_id', $taskId)
            ->first();
        $this->assertEquals($res->order_ids[0], $bulkCommodity->id);
        // 获取导出订单信息 - 成功
        $response = $this->withHeader('Authorization', 'Bearer ' . config('async_api.api_token'))
            ->get('/async-excel-writer-task-get-data?' . http_build_query([
                'taskId' => $taskId, 'exportExcel' => true,
                'identifying' => 'AsyncTask', 'getExportList' => true, 'AdminUserId' => 1
            ]));
        $this->assertEquals(200, $response->getStatusCode());
        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);

        $this->assertEquals(1, count($responseArray['data']));
        $this->assertEquals('continue', $responseArray['state']);
        //获取导出订单信息 - 获取完成 应该返回 end
        $response = $this->withHeader('Authorization', 'Bearer ' . config('async_api.api_token'))->get('/async-excel-writer-task-get-data?' . http_build_query([
                'taskId' => $taskId, 'exportExcel' => true,
                'identifying' => 'AsyncTask', 'getExportList' => true, 'AdminUserId' => 1
            ]));
        $this->assertEquals(200, $response->getStatusCode());
        $responseContent2 = $response->getContent();
        $responseArray2 = json_decode($responseContent2, true);
        $this->assertEquals('end', $responseArray2['state']);
    }
}
