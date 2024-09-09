<?php

namespace Tests\Feature\Admin;

use App\BackendTask;
use App\BulkCommodity;
use App\BulkCommodityWarehouse;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehouseBox;
use App\BulkWarehouseEntry;
use App\BulkWarehouseEntryBox;
use App\BulkWarehouseEntryBoxItem;
use App\BulkWarehouseStorage;
use App\User;
use App\Commodity;
use App\CommodityPlan;
use App\Warehouse;
use App\WarehouseEntriesStocktake;
use App\WarehouseEntry;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\FeatureTestCase;

class BulkWarehouseEntriesControllerTest extends FeatureTestCase
{
    use DatabaseTransactions;
    use WithFaker;

    private $user = null;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $user = User::query()->first();
        $this->user = $user;
        factory(BulkCommodity::class)->createMany([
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

    /**
     * 大宗头程校验：卡车 + 非转运 批次，必填实到卡板数
     * @deprecated 将会在 tests/Unit/Controllers/Http/Controllers/Admin/BulkWarehouseEntriesControllerTests/NonTransportEntryStockTakeAndPuaAwayTest.php 中测试
     */
//    public function testPutawayMustHaveArrived()
//    {
//        // 先创建一个大宗入库单
//        $bulkEntry = factory(BulkWarehouseEntry::class)->create([
//            'state' => WarehouseEntry::STATE_CONFIRMED
//        ]);
//
//        $response = $this->adminSignIn()->post(route('admin.bulk-warehouse-entries.do-put-away'), [
//            'id' => $bulkEntry->id,
//            'isTruck' => true,
//            'isTransport' => false,
//        ]);
//        $response->assertStatus(400);
//        $response->assertSee('实到卡板数必填');
//    }

    /**
     * 查询大宗库存 - 成功
     * @test
     * @group feature/admin
     */
    public function testGetBulkWarehouseCommoditiesSuccess()
    {
        $bulkCommodities = BulkCommodity::query()->where(["barCode" => "fuga", "state" => "enabled", "user_id" => $this->user->id])->first();
        $params = [
            'barCode' => $bulkCommodities->barCode,
            //'categoryId' => 1,
            'isEnabled' => 'true',
            'warehouseId' => 1,
            'userId' => $this->user->id,
            'name' => $bulkCommodities->declareEnglishName
        ];

        $response = $this->adminSignIn()->get(
            route('admin.bulk-warehouse-commodities', $params)
        );
        $response->assertStatus(200);
        $data = $response->json("data");
        $this->assertEquals(1, $data["total"]);

        //验证declareChineseName
        $params['name'] = $bulkCommodities->declareChineseName;
        $response = $this->adminSignIn()->get(
            route('admin.bulk-warehouse-commodities', $params)
        );
        $response->assertStatus(200);
        $data = $response->json("data");
        $this->assertEquals(1, $data["total"]);
    }

    /**
     * 查询大宗库存 - 并校验各个类型的库存数量是否正确
     * @test
     * @group feature/admin
     */
    public function testGetBulkWarehouseCommoditiesCheckCount()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
            'barCode' => date('ymdH') . rand(1000, 9999),
        ]);

        // 初始化非转运库存 100
        $boxItem1 = factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => factory(BulkStorageBox::class)->create([
                'container_id' => factory(BulkWarehouseStorage::class)->create([
                    'warehouse_id' => 1,
                    'type' => BulkWarehouseStorage::TYPE_BOX,
                    'user_id' => $this->user->id,
                    'storage_area' => Warehouse::AREA_RACK,
                    'commodity_id' => $bulkCommodity->id,
                    'is_transport' => false,
                ]),
            ]),
            'mounted_count' => 88,
            'storage_area' => Warehouse::AREA_RACK,
            'warehouse_id' => 1,
            'source' => BulkWarehouseStorage::SOURCE_WAREHOUSE_ENTRY,
        ]);

        // 初始化转运库存 200
        factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => factory(BulkStorageBox::class)->create([
                'container_id' => factory(BulkWarehouseStorage::class)->create([
                    'warehouse_id' => 1,
                    'type' => BulkWarehouseStorage::TYPE_TRANSPORT_BOX,
                    'user_id' => $this->user->id,
                    'commodity_id' => $bulkCommodity->id,
                    'storage_area' => Warehouse::AREA_RACK,
                    'is_transport' => true,
                ]),
            ]),
            'mounted_count' => 99,
            'storage_area' => Warehouse::AREA_RACK,
            'warehouse_id' => 1,
            'source' => BulkWarehouseStorage::SOURCE_RETURN_PLAN_ENTRY,
        ]);

        // 初始化分拣锁定库存 10
        BulkCommodityWarehouse::updateOrCreate([
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => 1,
            'data_type' => 'bulk_commodity',
        ], [
            'sorting_count' => 10
        ]);

        $response = $this->adminSignIn()->get(
            route('admin.bulk-warehouse-commodities', [
                'multiSkuOrBarCode' => $bulkCommodity->barCode,
                'warehouseId' => 1,
                'userId' => $this->user->id,
            ])
        );
        $response->assertStatus(200);
        $this->assertStockCount($response);

        // 数组储位编号查询
        $response = $this->adminSignIn()->get(
            route('admin.bulk-warehouse-commodities', [
                'containerId' => $boxItem1->box->container->container_id,
            ])
        );
        $response->assertStatus(200);
        $this->assertStockCount($response);

        // 字母储位编号查询
        $response = $this->adminSignIn()->get(
            route('admin.bulk-warehouse-commodities', [
                'containerId' => $boxItem1->box->container->letter_container_id,
            ])
        );
        $response->assertStatus(200);
        $this->assertStockCount($response);

        // 字母储位编号查询和发货区域同时查询
        $response = $this->adminSignIn()->get(
            route('admin.bulk-warehouse-commodities', [
                'containerId' => $boxItem1->box->container->letter_container_id,
                'storageArea' => Warehouse::AREA_RACK,
            ])
        );
        $response->assertStatus(200);
        $this->assertStockCount($response);

        // 发货区域查询
        $response = $this->adminSignIn()->get(
            route('admin.bulk-warehouse-commodities', [
                'storageArea' => Warehouse::AREA_RACK,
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
     * @group ExcelExport
     */
    public function testGetBulkWarehouseCommoditiesExportSuccess()
    {
        $params = [
            'warehouseId' => 1,
            'userId' => $this->user->id,
            'exportExcel' => true,
        ];

        $response = $this->adminSignIn()->get(
            route('admin.bulk-warehouse-commodities', $params)
        );
        $response->assertStatus(200);
        $responseContent = $response->getContent();
        $responseArray = json_decode($responseContent, true);
        $res = BackendTask::query()->where(['id' => $responseArray['data']['id']])->exists();
        $this->assertTrue($res);
    }

    /**
     * 测试大宗头程首次上架失败，没有填写尺寸重量信息
     * @deprecated 将会在 tests/Unit/Controllers/Http/Controllers/Admin/BulkWarehouseEntriesControllerTests/NonTransportEntryStockTakeAndPuaAwayTest.php 中测试
     */
//    public function testBulkWarehouseFirstEntryFail()
//    {
//        $bulkCommodity = factory(BulkCommodity::class)->create([
//            'user_id' => $this->user->id,
//            'barCode' => date('ymdH') . rand(1000, 9999),
//        ]);
//        $this->assertTrue($bulkCommodity->isFirstEntry(1));
//        $warehouseEntry = factory(BulkWarehouseEntry::class)->create([
//            'user_id' => $bulkCommodity->user_id,
//            'warehouse_id' => 1,
//            'entryId' => $this->faker->word(),
//        ]);
//        $warehouseEntryBox = factory(BulkWarehouseEntryBox::class)->create([
//            'entry_id' => $warehouseEntry->id,
//        ]);
//        $warehouseEntryBoxItem = factory(BulkWarehouseEntryBoxItem::class)->create([
//            'commodity_id' => $bulkCommodity->id,
//            'box_id' => $warehouseEntryBox->id,
//            'mounted_count' => 1,
//            'real_count' => 1,
//            'count' => 2,
//        ]);
//        $this->adminSignIn()->post(
//            route('admin.bulk-warehouse-entries.do-put-away', [
//                'id' => $warehouseEntry->id,
//                'boxItems' => [[
//                    'id' => $warehouseEntryBoxItem->id,
//                    'count' => 1,
//                    'commodity_id' => $bulkCommodity->id,
//                    'box_id' => $warehouseEntryBox->id,
//                ]],
//                'isTruck' => false,
//                'isTransport' => false,
//                'hasLiveUnloadingCharge' => false,
//                'containerStandard' => null,
//            ])
//        )->assertStatus(400)
//            ->assertSee('产品首次上架需要输入尺寸重量');
//    }

    /**
     * 测试大宗头程上架查询头程信息
     */
    public function testSearchBulkWarehouseFirstEntrySuccess()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
            'barCode' => date('ymdH') . rand(1000, 9999),
        ]);
        $warehouseEntry = factory(BulkWarehouseEntry::class)->create([
            'user_id' => $bulkCommodity->user_id,
            'warehouse_id' => 1,
            'entryId' => $this->faker->word(),
            'entry_type' => BulkWarehouseEntry::TYPE_EXPRESS
        ]);
        $warehouseEntryBox = factory(BulkWarehouseEntryBox::class)->create([
            'entry_id' => $warehouseEntry->id,
        ]);
        $warehouseEntryBox2 = factory(BulkWarehouseEntryBox::class)->create([
            'entry_id' => $warehouseEntry->id,
        ]);
        factory(BulkWarehouseEntryBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $warehouseEntryBox->id,
            'mounted_count' => 1,
            'real_count' => 1,
            'count' => 2,
        ]);
        factory(BulkWarehouseEntryBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $warehouseEntryBox2->id,
            'mounted_count' => 1,
            'real_count' => 1,
            'count' => 2,
        ]);
        $warehouseEntry->changeState(BulkWarehouseEntry::STATE_SHIPPING);
        $this->adminSignIn()->get(
            route('admin.bulk-warehouse-entries.search', [
                'id' => $warehouseEntry->entryId,
            ])
        )->assertStatus(200)
            ->assertJsonFragment(['isFirstEntry' => true]);
    }

    /**
     * 测试大宗头程上架查询头程信息(boxId)
     */
    public function testSearchBulkWarehouseFirstEntryBoxSuccess()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
            'barCode' => date('ymdH') . rand(1000, 9999),
        ]);
        $warehouseEntry = factory(BulkWarehouseEntry::class)->create([
            'user_id' => $bulkCommodity->user_id,
            'warehouse_id' => 1,
            'entryId' => $this->faker->word(),
            'entry_type' => BulkWarehouseEntry::TYPE_EXPRESS
        ]);
        $warehouseEntryBox = factory(BulkWarehouseEntryBox::class)->create([
            'entry_id' => $warehouseEntry->id,
        ]);
        factory(BulkWarehouseEntryBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $warehouseEntryBox->id,
            'mounted_count' => 1,
            'real_count' => 1,
            'count' => 2,
        ]);
        $warehouseEntry->changeState(BulkWarehouseEntry::STATE_SHIPPING);
        $this->adminSignIn()->get(
            route('admin.bulk-warehouse-entries.search', [
                'id' => $warehouseEntry->entryId . '.' . $warehouseEntryBox->boxId,
            ])
        )->assertStatus(200)
            ->assertJsonFragment(['isFirstEntry' => true]);
    }

    /**
     * 测试大宗头程首次上架失败，尺寸重量超过30%且未确认
     * @deprecated 将会在 tests/Unit/Controllers/Http/Controllers/Admin/BulkWarehouseEntriesControllerTests/NonTransportEntryStockTakeAndPuaAwayTest.php 中测试
     */
//    public function testBulkWarehouseFirstEntryCompareSizeFail()
//    {
//        $bulkCommodity = factory(BulkCommodity::class)->create([
//            'user_id' => $this->user->id,
//            'barCode' => date('ymdH') . rand(1000, 9999),
//            'weight' => 22,
//            'length' => 22,
//            'width' => 22,
//            'height' => 22,
//        ]);
//        $warehouseEntry = factory(BulkWarehouseEntry::class)->create([
//            'user_id' => $bulkCommodity->user_id,
//            'warehouse_id' => 1,
//            'entryId' => $this->faker->word(),
//        ]);
//        $warehouseEntryBox = factory(BulkWarehouseEntryBox::class)->create([
//            'entry_id' => $warehouseEntry->id,
//        ]);
//        $warehouseEntryBoxItem = factory(BulkWarehouseEntryBoxItem::class)->create([
//            'commodity_id' => $bulkCommodity->id,
//            'box_id' => $warehouseEntryBox->id,
//            'mounted_count' => 1,
//            'real_count' => 1,
//            'count' => 2,
//        ]);
//        $box = BulkWarehouseBox::putAwayBuild(
//            [
//                [
//                    'barcode' => $bulkCommodity->barCode,
//                    'count' => $warehouseEntryBoxItem->count
//                ],
//            ],
//            $warehouseEntry->warehouse_id,
//            BulkWarehouseStorage::SOURCE_WAREHOUSE_ENTRY,
//            null,
//            false,
//            false,
//        );
//        $box->setMeta('entryId', $warehouseEntry->entryId);
//        $bulkWarehouseStorage = factory(BulkWarehouseStorage::class)->create([
//            'warehouse_id' => 1,
//            'type' => BulkWarehouseStorage::TYPE_BOX,
//            'source' => $box->sourceFrom(),
//            'user_id' => null
//        ]);
//
//        factory(BulkStorageBox::class)->create([
//            'container_id' => $bulkWarehouseStorage->id,
//            'tracking_no' => $box->trackingNumber(),
//        ]);
//        $this->adminSignIn()->post(
//            route('admin.bulk-warehouse-entries.do-put-away', [
//                'id' => $warehouseEntry->id,
//                'boxItems' => [[
//                    'id' => $warehouseEntryBoxItem->id,
//                    'count' => 1,
//                    'commodity_id' => $bulkCommodity->id,
//                    'box_id' => $warehouseEntryBox->id,
//                    'weight' => 29,
//                    'length' => 29,
//                    'width' => 29,
//                    'height' => 29,
//                ]],
//                'isTruck' => false,
//                'isTransport' => false,
//                'hasLiveUnloadingCharge' => false,
//                'containerStandard' => null,
//            ])
//        )->assertStatus(400)
//            ->assertSeeText('产品尺寸重量变化大于30%');
//    }

    /**
     * 测试大宗头程首次上架成功，更新商品尺寸重量信息，变化超过30%
     * @deprecated 将会在 tests/Unit/Controllers/Http/Controllers/Admin/BulkWarehouseEntriesControllerTests/NonTransportEntryStockTakeAndPuaAwayTest.php 中测试
     */
//    public function testBulkWarehouseFirstEntrySuccess()
//    {
//        $bulkCommodity = factory(BulkCommodity::class)->create([
//            'user_id' => $this->user->id,
//            'barCode' => date('ymdH') . rand(1000, 9999),
//            'weight' => 1,
//            'length' => 1,
//            'width' => 1,
//            'height' => 1,
//        ]);
//        $warehouseEntry = factory(BulkWarehouseEntry::class)->create([
//            'user_id' => $bulkCommodity->user_id,
//            'warehouse_id' => 1,
//            'entryId' => $this->faker->word(),
//        ]);
//        $warehouseEntryBox = factory(BulkWarehouseEntryBox::class)->create([
//            'entry_id' => $warehouseEntry->id,
//        ]);
//        $warehouseEntryBoxItem = factory(BulkWarehouseEntryBoxItem::class)->create([
//            'commodity_id' => $bulkCommodity->id,
//            'box_id' => $warehouseEntryBox->id,
//            'mounted_count' => 1,
//            'real_count' => 1,
//            'count' => 2,
//        ]);
//        $box = BulkWarehouseBox::putAwayBuild(
//            [
//                [
//                    'barcode' => $bulkCommodity->barCode,
//                    'count' => $warehouseEntryBoxItem->count
//                ],
//            ],
//            $warehouseEntry->warehouse_id,
//            BulkWarehouseStorage::SOURCE_WAREHOUSE_ENTRY,
//            null,
//            false,
//            false,
//        );
//        $box->setMeta('entryId', $warehouseEntry->entryId);
//        $bulkWarehouseStorage = factory(BulkWarehouseStorage::class)->create([
//            'warehouse_id' => 1,
//            'type' => BulkWarehouseStorage::TYPE_BOX,
//            'source' => $box->sourceFrom(),
//            'user_id' => null
//        ]);
//
//        factory(BulkStorageBox::class)->create([
//            'container_id' => $bulkWarehouseStorage->id,
//            'tracking_no' => $box->trackingNumber(),
//        ]);
//        $this->assertEquals(1, $bulkCommodity->weight);
//        $this->assertEquals(1, $bulkCommodity->length);
//        $this->assertEquals(1, $bulkCommodity->width);
//        $this->assertEquals(1, $bulkCommodity->height);
//
//        $this->adminSignIn()->post(
//            route('admin.bulk-warehouse-entries.do-put-away', [
//                'id' => $warehouseEntry->id,
//                'boxItems' => [[
//                    'id' => $warehouseEntryBoxItem->id,
//                    'count' => 1,
//                    'commodity_id' => $bulkCommodity->id,
//                    'box_id' => $warehouseEntryBox->id,
//                    'weight' => 10,
//                    'length' => 10,
//                    'width' => 10,
//                    'height' => 10,
//                    'confirmed_change' => true
//                ]],
//                'isTruck' => false,
//                'isTransport' => false,
//                'hasLiveUnloadingCharge' => false,
//                'containerStandard' => null,
//            ])
//        )->assertStatus(200);
//        $bulkCommodity->refresh();
//        $this->assertEquals(10, $bulkCommodity->weight);
//        $this->assertEquals(10, $bulkCommodity->length);
//        $this->assertEquals(10, $bulkCommodity->width);
//        $this->assertEquals(10, $bulkCommodity->height);
//    }

    /**
     * 测试大宗转运头程首次上架成功，不检查商品尺寸重量
     * @deprecated 将会在 tests/Unit/Controllers/Http/Controllers/Admin/BulkWarehouseEntriesControllerTests/NonTransportEntryStockTakeAndPuaAwayTest.php 中测试
     */
//    public function testBulkWarehouseTransportFirstEntrySuccess()
//    {
//        $bulkCommodity = factory(BulkCommodity::class)->create([
//            'user_id' => $this->user->id,
//            'barCode' => date('ymdH') . rand(1000, 9999),
//            'weight' => 1,
//            'length' => 1,
//            'width' => 1,
//            'height' => 1,
//        ]);
//        $warehouseEntry = factory(BulkWarehouseEntry::class)->create([
//            'user_id' => $bulkCommodity->user_id,
//            'warehouse_id' => 1,
//            'entryId' => $this->faker->word(),
//        ]);
//        $warehouseEntryBox = factory(BulkWarehouseEntryBox::class)->create([
//            'entry_id' => $warehouseEntry->id,
//        ]);
//        $warehouseEntryBoxItem = factory(BulkWarehouseEntryBoxItem::class)->create([
//            'commodity_id' => $bulkCommodity->id,
//            'box_id' => $warehouseEntryBox->id,
//            'mounted_count' => 1,
//            'real_count' => 1,
//            'count' => 2,
//        ]);
//        $box = BulkWarehouseBox::putAwayBuild(
//            [
//                [
//                    'barcode' => $bulkCommodity->barCode,
//                    'count' => $warehouseEntryBoxItem->count
//                ],
//            ],
//            $warehouseEntry->warehouse_id,
//            BulkWarehouseStorage::SOURCE_WAREHOUSE_ENTRY,
//            null,
//            false,
//            true,
//        );
//        $box->setMeta('entryId', $warehouseEntry->entryId);
//        $bulkWarehouseStorage = factory(BulkWarehouseStorage::class)->create([
//            'warehouse_id' => 1,
//            'type' => BulkWarehouseStorage::TYPE_TRANSPORT_BOX,
//            'source' => $box->sourceFrom(),
//            'user_id' => null
//        ]);
//        factory(BulkStorageBox::class)->create([
//            'container_id' => $bulkWarehouseStorage->id,
//            'tracking_no' => $box->trackingNumber(),
//        ]);
//
//        $this->adminSignIn()->post(
//            route('admin.bulk-warehouse-entries.do-put-away', [
//                'id' => $warehouseEntry->id,
//                'boxItems' => [[
//                    'id' => $warehouseEntryBoxItem->id,
//                    'count' => 1,
//                    'commodity_id' => $bulkCommodity->id,
//                    'box_id' => $warehouseEntryBox->id,
//                ]],
//                'isTruck' => false,
//                'isTransport' => true,
//                'hasLiveUnloadingCharge' => false,
//                'containerStandard' => null,
//            ])
//        )->assertStatus(200);
//    }

    /**
     * 测试大宗头程首次上架成功，保留商品尺寸重量信息
     * @deprecated 将会在 tests/Unit/Controllers/Http/Controllers/Admin/BulkWarehouseEntriesControllerTests/NonTransportEntryStockTakeAndPuaAwayTest.php 中测试
     */
//    public function testBulkWarehouseFirstEntryCompareSizeSuccess()
//    {
//        $bulkCommodity = factory(BulkCommodity::class)->create([
//            'user_id' => $this->user->id,
//            'barCode' => date('ymdH') . rand(1000, 9999),
//            'weight' => 22,
//            'length' => 22,
//            'width' => 22,
//            'height' => 22,
//        ]);
//        $warehouseEntry = factory(BulkWarehouseEntry::class)->create([
//            'user_id' => $bulkCommodity->user_id,
//            'warehouse_id' => 1,
//            'entryId' => $this->faker->word(),
//        ]);
//        $warehouseEntryBox = factory(BulkWarehouseEntryBox::class)->create([
//            'entry_id' => $warehouseEntry->id,
//        ]);
//        $warehouseEntryBoxItem = factory(BulkWarehouseEntryBoxItem::class)->create([
//            'commodity_id' => $bulkCommodity->id,
//            'box_id' => $warehouseEntryBox->id,
//            'mounted_count' => 1,
//            'real_count' => 1,
//            'count' => 2,
//        ]);
//        $box = BulkWarehouseBox::putAwayBuild(
//            [
//                [
//                    'barcode' => $bulkCommodity->barCode,
//                    'count' => $warehouseEntryBoxItem->count
//                ],
//            ],
//            $warehouseEntry->warehouse_id,
//            BulkWarehouseStorage::SOURCE_WAREHOUSE_ENTRY,
//            null,
//            false,
//            false,
//        );
//        $box->setMeta('entryId', $warehouseEntry->entryId);
//        $bulkWarehouseStorage = factory(BulkWarehouseStorage::class)->create([
//            'warehouse_id' => 1,
//            'type' => BulkWarehouseStorage::TYPE_BOX,
//            'source' => $box->sourceFrom(),
//            'user_id' => null
//        ]);
//
//        factory(BulkStorageBox::class)->create([
//            'container_id' => $bulkWarehouseStorage->id,
//            'tracking_no' => $box->trackingNumber(),
//        ]);
//        $this->adminSignIn()->post(
//            route('admin.bulk-warehouse-entries.do-put-away', [
//                'id' => $warehouseEntry->id,
//                'boxItems' => [[
//                    'id' => $warehouseEntryBoxItem->id,
//                    'count' => 1,
//                    'commodity_id' => $bulkCommodity->id,
//                    'box_id' => $warehouseEntryBox->id,
//                    'weight' => 10,
//                    'length' => 10,
//                    'width' => 10,
//                    'height' => 10,
//                ]],
//                'isTruck' => false,
//                'isTransport' => false,
//                'hasLiveUnloadingCharge' => false,
//                'containerStandard' => null,
//            ])
//        )->assertStatus(200);
//        $bulkCommodity->refresh();
//        $this->assertEquals(22, $bulkCommodity->weight);
//        $this->assertEquals(22, $bulkCommodity->length);
//        $this->assertEquals(22, $bulkCommodity->width);
//        $this->assertEquals(22, $bulkCommodity->height);
//
//        // 断言储位是否更新了 take_batch_id 和 take_batch_time
//        $bulkWarehouseStorage->refresh();
//        $this->assertNotNull($bulkWarehouseStorage->take_batch_id);
//        $this->assertNotNull($bulkWarehouseStorage->take_batch_time);
//    }

    /**
     * @return void
     */
    public function testBulkBatch()
    {
        $user = User::query()->where(['id' => 80000])->first();
        $commodity = factory(BulkCommodity::class)->create([
            'user_id' => $user->id,
        ]);
        $container = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'release_at' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'user_id' => $user->id,
        ]);

        $box = factory(BulkStorageBox::class)->create([
            'container_id' => $container->id,
            'storage_area' => Warehouse::AREA_RACK,
        ]);

        factory(BulkStorageBoxItem::class)->create([
            'user_id' => $user->id,
            'warehouse_id' => 1,
            'commodity_id' => $commodity->id,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => $container->container_id,
            'box_id' => $box->id,
        ]);

        $response = $this->adminSignIn()->json('GET', '/admin/bulk-commodities/' . $commodity->id . '/batch', [
            'warehouseId' => 1,
        ]);
        $response->assertStatus(200);
        $response->assertSee($container->join_container_id);
    }

    /**
     * 测试大宗头程上架查询头程信息 - 条码已修改
     */
    public function testSearchBulkWarehouseFirstEntryBarCodeChangedSuccess()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
            'barCode' => date('ymdH') . rand(1000, 9999),
        ]);

        // 创建一个合并计划
        $plan = factory(CommodityPlan::class)->create([
            'plan_type' => 'merge',
            'user_id' => $bulkCommodity->user_id,
            'from_commodity_id' => $bulkCommodity->id,
            'state' => 'processed',
        ]);

        $warehouseEntry = factory(BulkWarehouseEntry::class)->create([
            'user_id' => $bulkCommodity->user_id,
            'warehouse_id' => 1,
            'entryId' => $this->faker->word(),
            'entry_type' => BulkWarehouseEntry::TYPE_EXPRESS
        ]);
        $warehouseEntryBox = factory(BulkWarehouseEntryBox::class)->create([
            'entry_id' => $warehouseEntry->id,
        ]);
        $warehouseEntryBox2 = factory(BulkWarehouseEntryBox::class)->create([
            'entry_id' => $warehouseEntry->id,
        ]);
        factory(BulkWarehouseEntryBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $warehouseEntryBox->id,
            'mounted_count' => 1,
            'real_count' => 1,
            'count' => 2,
        ]);
        factory(BulkWarehouseEntryBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $warehouseEntryBox2->id,
            'mounted_count' => 1,
            'real_count' => 1,
            'count' => 2,
        ]);
        $warehouseEntry->changeState(BulkWarehouseEntry::STATE_SHIPPING);
        $response = $this->adminSignIn()->get(
            route('admin.bulk-warehouse-entries.search', [
                'id' => $warehouseEntry->entryId,
            ])
        );
        $response->assertStatus(200)
            ->assertJsonFragment(['isFirstEntry' => true]);

        $response->assertSee($plan->from_barCode);
        $response->assertSee($plan->from_SKU);
        $response->assertSee('old_barCode');
        $response->assertSee('old_SKU');
    }
}
