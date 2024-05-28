<?php

namespace Tests\Feature\Admin;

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
use App\Warehouse;
use App\WarehouseEntriesStocktake;
use App\WarehouseEntry;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\DB;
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
        factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => factory(BulkStorageBox::class)->create([
                'container_id' => factory(BulkWarehouseStorage::class)->create([
                    'warehouse_id' => 1,
                    'type' => BulkWarehouseStorage::TYPE_BOX,
                    'user_id' => $this->user->id,
                    'source' => BulkWarehouseStorage::SOURCE_WAREHOUSE_ENTRY,
                ]),
            ]),
            'mounted_count' => 88,
        ]);

        // 初始化转运库存 200
        factory(BulkStorageBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => factory(BulkStorageBox::class)->create([
                'container_id' => factory(BulkWarehouseStorage::class)->create([
                    'warehouse_id' => 1,
                    'type' => BulkWarehouseStorage::TYPE_TRANSPORT_BOX,
                    'user_id' => $this->user->id,
                    'source' => BulkWarehouseStorage::SOURCE_RETURN_PLAN_ENTRY,
                ]),
            ]),
            'mounted_count' => 99,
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
    }

    /**
     * 大宗库存 - 导出 - 成功
     * @test
     * @group feature/admin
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
        $response->assertDownload();
        $expectedFileName = Warehouse::query()->find(1)->code . '-' . $this->user->id . '-大宗库存列表.csv';
        $response->assertHeader('Content-Disposition', 'attachment; filename="' . $expectedFileName . '"');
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
     * 大宗转运头程清点 和 上架
     * note: 因为整个大宗清点，仍然还有很多不确定的地方，所以这里先整体测试 大宗清点和上架的流程
     * 待理清更多信息后，再适时拆分测试用例, 以及更多情况下的校验
     */
    public function testBulkTransportEntryStockTakeAndPutaway()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $warehouseEntry = factory(BulkWarehouseEntry::class)->create([
            'user_id' => $bulkCommodity->user_id,
            'warehouse_id' => 1,
            'entryId' => $this->faker->word(),
            'is_transport' => true,
        ]);
        $warehouseEntryBox = factory(BulkWarehouseEntryBox::class)->create([
            'entry_id' => $warehouseEntry->id,
            'state' => BulkWarehouseEntryBox::STATE_WAIT,
        ]);
        $item = factory(BulkWarehouseEntryBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $warehouseEntryBox->id,
            'mounted_count' => 0,
            'real_count' => 0,
            'count' => 2,
        ]);
        $stockBody = [
            'boxes' => [[
                    'id' => $warehouseEntryBox->id,
                    'weight' => 10,
                    'length' => 10,
                    'width' => 10,
                    'height' => 10,
            ]],
            'source_id' => $warehouseEntry->id,
            'source_type' => WarehouseEntriesStocktake::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT,
            'is_transport' => true,
            'container_standard' => "40GP",
            'has_live_unloading_charge' => false,
        ];
        $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), $stockBody)->assertOk();

        $warehouseEntryBox->refresh();

        // 断言标记箱子被标记为了清点, 并且记录了长宽高重量
        $this->assertEquals(BulkWarehouseEntryBox::STATE_STOCKTAKE, $warehouseEntryBox->state);
        $this->assertEquals(10, $warehouseEntryBox->length);
        $this->assertEquals(10, $warehouseEntryBox->width);
        $this->assertEquals(10, $warehouseEntryBox->height);
        $this->assertEquals(10, $warehouseEntryBox->weight);

        // 同时有创建了清点记录
        $stock = WarehouseEntriesStocktake::query()->where('source_id', $warehouseEntry->id)
            ->where('source', WarehouseEntriesStocktake::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT)
            ->where('is_transport', true)
            ->first();
        $this->assertNotNull($stock);

        // 有记录了清点的箱子明细
        $stockBox = $stock->boxes()->where('box_id', $warehouseEntryBox->id)->first();
        $this->assertNotNull($stockBox);

        // 再次清点，应该会报错，已经被清点过了
        $this->adminSignIn()
            ->post(route('admin.warehouse-storage.stock-take'), $stockBody)
            ->assertJsonFragment(["message" => "箱子{$warehouseEntryBox->boxId} 已经被清点过了，不能重复清点"]);

        // 对清点进行上架
        $bulkWarehouseStorage = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => $warehouseEntry->warehouse_id,
            'type' => BulkWarehouseStorage::TYPE_TRANSPORT_BOX,
            'user_id' => null,
            'source' => null,
        ]);
        $response = $this->adminSignIn()->post(route('admin.bulk-warehouse-entries.do-put-away'), [
            'id' => $stock->id,
            'isTransport' => true,
        ])->assertOk();
        // 看各种数量是否正确：
        $this->assertEquals($item->refresh()->mounted_count, 2);
        $this->assertEquals($warehouseEntry->refresh()->item_mounted_count, 2);
        $this->assertEquals($bulkWarehouseStorage->refresh()->user_id, $warehouseEntry->user_id);
    }
}
