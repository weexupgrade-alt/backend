<?php

namespace Http\Controllers\Admin\WarehousesStorageController;

use App\Commodity;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\InboundOrderStocktake;
use App\User;
use App\Warehouse;
use App\WarehouseStorage;
use Database\Seeders\TestingSeeder;
use Exception;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Http;
use Tests\old\FeatureTestCase;
use Tests\old\Traits\SignIn;

// @codingStandardsIgnoreStart
class StockTakeTest extends FeatureTestCase
{
    // 方便登陆
    use SignIn;
    use WithFaker;

    protected $user;

    public function setUp(): void
    {
        parent::setUp();
        Http::fake([
            '*v1/pdf/warehouse-entry-print*' => Http::response(['url' => 'https://test.pdf'], 200)
        ]);
        $this->seed(TestingSeeder::class);
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
        $this->artisan('migrate');
        $user = User::query()->first();
        $user->balance = 100;
        $user->credit = 100;
        $user->confirmed_clause = true;
        $user->save();
        $this->user = $user;
        $this->mockUserPanel($user->getAttributes());
    }

    /**
     * 退仓清点上架验证一下 unExistBarcodes
     */
    public function testStockTakeUnExistBarcodes()
    {
        $url = route('admin.warehouse-storage.stock-take');
        $commodity1 = factory(Commodity::class)->create(['need_measure' => false]);
        $requestData = [
            'source_type' => 'return_plan',
            'tracking' => '9898767',
            'is_truck' => false,
            'is_inbound_first' => false,
            'commodities' => [
                [
                    'id' => $commodity1->id,
                    'count' => 25,
                    'height' => '15.00',
                    'length' => '35.00',
                    'width' => '24.00',
                    'weight' => '810.00'
                ]
            ],
            'unExistBarcodes' => [
                [
                    'barcode' => '',
                    'count' => 2
                ]
            ]
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertStatus(400)
            ->assertJson([
                'message' => 'unExistBarcodes.0.barcode 字段必须填写'
            ]);
        $requestData['unExistBarcodes'][0]['barcode'] = 'zpc';
        $requestData['unExistBarcodes'][0]['count'] = null;
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertStatus(400)
            ->assertJson([
                'message' => 'unExistBarcodes.0.count 字段必须填写'
            ]);

        $requestData['unExistBarcodes'][0]['count'] = 3;
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();
    }

    /**
     * 测试下清点的时候传入的各种箱号是否记录正常
     * @test
     * @group test-stock-take-box-id-test
     */
    public function testStockTakeBoxIdTest()
    {
        $url = route('admin.warehouse-storage.stock-take');
        $commodity1 = factory(Commodity::class)->create(['need_measure' => false]);
        // 已上架数据
        $onShelfEntry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        $onShelfEntryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $onShelfEntry->id,
            'boxId' => 1,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity1->id,
            'box_id' => $onShelfEntryBox->id,
        ]);
        $onShelfEntry->changeState(InboundOrder::STATE_ON_SHELVES);
        // 已上架数据结束
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        $entryBox1 = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
            'boxId' => 1,
        ]);
        $entryBox1->state = InboundOrderBox::STATE_WAIT;
        $entryBox1->save();
        $entryBoxItem1 = factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity1->id,
            'box_id' => $entryBox1->id,
        ]);
        $entryBox2 = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
            'boxId' => 2,
        ]);
        $entryBox2->state = InboundOrderBox::STATE_WAIT;
        $entryBox2->save();
        $entryBoxItem2 = factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity1->id,
            'box_id' => $entryBox2->id,
        ]);
        $count = 10;
        $unqualifiedCount = 2;
        $requestData = [
            'source_id' => $entry->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'container_standard' => '规格数据',
            'has_live_unloading_charge' => false,
            'commodities' => [
                [
                    'length' => $commodity1->length,
                    'width' => $commodity1->width,
                    'height' => $commodity1->height,
                    'weight' => $commodity1->weight,
                    'id' => $commodity1->id,
                    'count' => $count,
                    'unqualified_count' => $unqualifiedCount,
                    'box_id' => $entryBox1->boxId . ',' . $entryBox2->boxId,
                ],
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();

        // 查询下清点单数据
        $url = route('admin.warehouse-storage.get-stock-take');
        $requestData = [
            'source_id' => $entry->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
        ];
        $response = $this->adminSignIn()->get($url . '?' . http_build_query($requestData));
        $content = json_decode($response->content(), true);
        $response->assertOk();

        $data = $content['data'][0];
        $this->assertEquals($entryBox1->boxId . ',' . $entryBox2->boxId, $data['items'][0]['box_id']);

        // 在清点一个数据
        $requestData = [
            'source_id' => $entry->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'container_standard' => '规格数据',
            'has_live_unloading_charge' => false,
            'commodities' => [
                [
                    'length' => $commodity1->length,
                    'width' => $commodity1->width,
                    'height' => $commodity1->height,
                    'weight' => $commodity1->weight,
                    'id' => $commodity1->id,
                    'count' => $count,
                    'unqualified_count' => $unqualifiedCount,
                    'box_id' => $entryBox1->boxId,
                ],
            ],
        ];
        $url = route('admin.warehouse-storage.stock-take');
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertOk();

        // 查询下清点单数据
        $url = route('admin.warehouse-storage.get-stock-take');
        $requestData = [
            'source_id' => $entry->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'order_id' => 'asd.' . $entryBox1->boxId,
        ];
        $response = $this->adminSignIn()->get($url . '?' . http_build_query($requestData));
        $response->assertOk();
    }

    /**
     * @test
     * @group test-stock-take-manager-ok
     */
    public function testStockTakeManager()
    {
        $url = route('admin.warehouse-storage.stock-take');
        // 整理头程数据
        $commodity1 = factory(Commodity::class)->create(['need_measure' => false]);
        $commodity2 = factory(Commodity::class)->create(['need_measure' => false]);
        // 已上架数据
        $onShelfEntry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        $onShelfEntryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $onShelfEntry->id,
            'boxId' => 1,
        ]);
        $onShelfEntryBox->state = InboundOrderBox::STATE_WAIT;
        $onShelfEntryBox->save();

        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity1->id,
            'box_id' => $onShelfEntryBox->id,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity2->id,
            'box_id' => $onShelfEntryBox->id,
        ]);
        $onShelfEntry->changeState(InboundOrder::STATE_ON_SHELVES);
        // 已上架数据结束
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        $entryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
            'boxId' => 1,
        ]);
        $entryBox->state = InboundOrderBox::STATE_WAIT;
        $entryBox->save();

        $entryBoxItem1 = factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity1->id,
            'box_id' => $entryBox->id,
        ]);
        $entryBoxItem2 = factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity2->id,
            'box_id' => $entryBox->id,
        ]);
        $count = 10;
        $unqualifiedCount = 2;
        $requestData = [
            'source_id' => $entry->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'container_standard' => '规格数据',
            'has_live_unloading_charge' => false,
            'commodities' => [
                [
                    'length' => $commodity1->length,
                    'width' => $commodity1->width,
                    'height' => $commodity1->height,
                    'weight' => $commodity1->weight,
                    'id' => $commodity1->id,
                    'count' => $count,
                    'unqualified_count' => $unqualifiedCount,
                    'box_id' => $entryBox->boxId,
                ],
                [
                    'length' => $commodity2->length,
                    'width' => $commodity2->width,
                    'height' => $commodity2->height,
                    'weight' => $commodity2->weight,
                    'id' => $commodity2->id,
                    'count' => $count,
                    'unqualified_count' => $unqualifiedCount,
                    'box_id' => $entryBox->boxId,
                ]
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();

        // 查看数据是否进行了保存
        $stockTake = InboundOrderStocktake::query()
            ->where('source', InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES)
            ->where('source_id', $entry->id)
            ->with([
                'items.commodity'
            ])
            ->first();

        if (empty($stockTake)) {
            throw new Exception('清点单没有进行保存');
        }

        // 验证箱号是否正常保存
        $this->assertEquals($entryBox->boxId, $stockTake->items[0]->box_id);
        // 验证状态是否正常
        $this->assertEquals(InboundOrderStocktake::STATUS_WAIT_PUT, $stockTake->status);
        // 验证清点详情
        if (empty($stockTake->items)) {
            throw new Exception('清点单详情没有进行保存');
        }
        $stockTakeItem = $stockTake->items[0];
        $this->assertEquals($count, $stockTakeItem->count);
        $this->assertEquals($unqualifiedCount, $stockTakeItem->unqualified_count);

        $commodityIds = collect($stockTake->items)->pluck('commodity_id')->toArray();
        $this->assertTrue(in_array($commodity1->id, $commodityIds));
        $this->assertTrue(in_array($commodity2->id, $commodityIds));

        // 查看箱号是否返回，以及是否返回正确
        $boxIds = collect($stockTake->items)->pluck('box_id')->unique()->toArray();
        $this->assertTrue(in_array($entryBox->boxId, $boxIds));

        // 继续测试获取接口
        $url = route('admin.warehouse-storage.get-stock-take');
        $requestData = [
            'source_id' => $entry->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
        ];
        $response = $this->adminSignIn()->get($url . '?' . http_build_query($requestData));
        $response->assertOk();

        // 根据清点单数据去拿取推荐储位
        $url = route('admin.warehouse-entries.recommend');
        $requestData = [
            'stocktake_id' => $stockTake->id,
        ];
        $response = $this->adminSignIn()->get($url . '?' . http_build_query($requestData));
        $response->assertOk();
        $stockTake->refresh();
        $this->assertEquals('wait_print', $stockTake->status);

        // 修改清点单状态
        $url = route('admin.warehouse-storage.stock-take-print');
        $requestData = [
            'stocktake_id' => intval($stockTake->id),
        ];
        $response = $this->adminSignIn()->patch($url, $requestData);
        $response->assertOk();
        $stockTake->refresh();
        $this->assertEquals('printed', $stockTake->status);
    }

    /**
     * 首次上架清点没有填写尺寸信息报错
     * @group test-stock-take-manager-ok
     */
    public function testFirstEntryStockTakeFail()
    {
        // 整理头程数据
        $commodity1 = factory(Commodity::class)->create([
            'need_measure' => false
        ]);
        $this->assertTrue($commodity1->isFirstEntry(1));
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        $entryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
            'boxId' => 1,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity1->id,
            'box_id' => $entryBox->id,
        ]);
        $requestData = [
            'source_id' => $entry->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'container_standard' => '规格数据',
            'has_live_unloading_charge' => false,
            'commodities' => [
                [
                    'id' => $commodity1->id,
                    'count' => 1,
                    'unqualified_count' => 0,
                    'box_id' => $entryBox->boxId,
                ]
            ],
        ];
        $this->adminSignIn()
            ->post(route('admin.warehouse-storage.stock-take'), $requestData)
            ->assertStatus(422)
            ->assertSee('\u4ea7\u54c1\u9996\u6b21\u4e0a\u67b6\u9700\u8981\u8f93\u5165\u5c3a\u5bf8\u91cd\u91cf'); // 产品首次上架需要输入尺寸重量
    }

    /**
     * 上架清点失败，长宽高、重量的最大值为 999,999. 请检查是否超出最大值
     * @group test-stock-take-manager-ok2
     */
    public function testFirstEntryStockTakeMaxFail()
    {
        // 整理头程数据
        $commodity1 = factory(Commodity::class)->create([
            'length' => 1,
            'width' => 1,
            'height' => 1,
            'weight' => 1,
        ]);
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        $entryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
            'boxId' => 1,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity1->id,
            'box_id' => $entryBox->id,
        ]);
        $length = $this->faker()->randomElement([22, 999999]);
        $width = $this->faker()->randomElement([11, 999999]);
        $height = $this->faker()->randomElement([5, 999999]);
        $weight = max([$length, $width, $height]) > 100000000 ? 33 : 100000001;
        $requestData = [
            'source_id' => $entry->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'container_standard' => '规格数据',
            'has_live_unloading_charge' => false,
            'commodities' => [
                [
                    'id' => $commodity1->id,
                    'count' => 1,
                    'unqualified_count' => 0,
                    'box_id' => $entryBox->boxId,
                    'length' => $length,
                    'width' => $width,
                    'height' => $height,
                    'weight' => $weight,
                    'confirmed_change' => true
                ]
            ],
        ];
        $response = $this->adminSignIn()
            ->post(route('admin.warehouse-storage.stock-take'), $requestData);
        $response->assertStatus(400)->assertSee('\uff0c\u8bf7\u68c0\u67e5\u662f\u5426\u8d85\u51fa\u6700\u5927\u503c');//请检查是否超出最大值
    }

    /**
     * 首次上架清点成功
     * @group test-stock-take-manager-ok
     */
    public function testFirstEntryStockTakeSuccess()
    {
        // 整理头程数据
        $commodity1 = factory(Commodity::class)->create([
            'length' => 100,
            'width' => 100,
            'height' => 100,
            'weight' => 100,
            'need_measure' => true  // 全仓库首次上架，以清点数据为准
        ]);
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        $entryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
            'boxId' => 1,
        ]);
        $entryBox->state = InboundOrderBox::STATE_WAIT;
        $entryBox->save();
        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity1->id,
            'box_id' => $entryBox->id,
        ]);
        $requestData = [
            'source_id' => $entry->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'container_standard' => '规格数据',
            'has_live_unloading_charge' => false,
            'commodities' => [
                [
                    'id' => $commodity1->id,
                    'count' => 1,
                    'unqualified_count' => 0,
                    'box_id' => $entryBox->boxId,
                    'length' => 22,
                    'width' => 11,
                    'height' => 5,
                    'weight' => 33,
                    'confirmed_change' => true
                ]
            ],
        ];
        $this->adminSignIn()
            ->post(route('admin.warehouse-storage.stock-take'), $requestData)
            ->assertStatus(200);
        $commodity1->refresh();
        $this->assertEquals(22, $commodity1->length);
        $this->assertEquals(11, $commodity1->width);
        $this->assertEquals(5, $commodity1->height);
        $this->assertEquals(33, $commodity1->weight);
    }

    /**
     * 首次上架清点失败 - 尺寸重量比较后超过30%
     * @group test-stock-take-manager-ok
     */
    public function testFirstEntryStockTakeCompareSizeFail()
    {
        // 整理头程数据
        $commodity1 = factory(Commodity::class)->create([
            'length' => 33,
            'width' => 22,
            'height' => 11,
            'weight' => 100,
            'need_measure' => false
        ]);
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        $entryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
            'boxId' => 1,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity1->id,
            'box_id' => $entryBox->id,
        ]);
        $requestData = [
            'source_id' => $entry->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'container_standard' => '规格数据',
            'has_live_unloading_charge' => false,
            'commodities' => [
                [
                    'id' => $commodity1->id,
                    'count' => 1,
                    'unqualified_count' => 0,
                    'box_id' => $entryBox->boxId,
                    'length' => 22,
                    'width' => 22,
                    'height' => 22,
                    'weight' => 33,
                ]
            ],
        ];
        $this->adminSignIn()
            ->post(route('admin.warehouse-storage.stock-take'), $requestData)
            ->assertStatus(422)
            ->assertSeeText('\u4ea7\u54c1\u5c3a\u5bf8\u91cd\u91cf\u53d8\u5316\u5927\u4e8e30%'); // 产品尺寸重量变化大于30%
    }

    /**
     * 首次上架清点成功 - 尺寸重量比较后超过30%且保存成功
     * @group test-stock-take-manager-ok
     */
    public function testFirstEntryStockTakeCompareSizeSuccess()
    {
        // 整理头程数据
        $commodity1 = factory(Commodity::class)->create([
            'length' => 33,
            'width' => 22,
            'height' => 11,
            'weight' => 100,
            'need_measure' => false // 非全仓库首次上架（只取大的）
        ]);
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        $entryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
            'boxId' => 1,
        ]);
        $entryBox->state = InboundOrderBox::STATE_WAIT;
        $entryBox->save();

        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity1->id,
            'box_id' => $entryBox->id,
        ]);
        $requestData = [
            'source_id' => $entry->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'container_standard' => '规格数据',
            'has_live_unloading_charge' => false,
            'commodities' => [
                [
                    'id' => $commodity1->id,
                    'count' => 1,
                    'unqualified_count' => 0,
                    'box_id' => $entryBox->boxId,
                    'length' => 22,
                    'width' => 22,
                    'height' => 22,
                    'weight' => 33,
                    'confirmed_change' => true
                ]
            ],
        ];
        $response = $this->adminSignIn()
            ->post(route('admin.warehouse-storage.stock-take'), $requestData);
        $response->assertStatus(200);
        $commodity1->refresh();
        $this->assertEquals(33, $commodity1->length);
        $this->assertEquals(22, $commodity1->width);
        $this->assertEquals(22, $commodity1->height);
        $this->assertEquals(100, $commodity1->weight);

        // 断言产品尺寸重量修正以后，need_measure 变为 false
        $this->assertEquals(false, $commodity1->need_measure);
    }

    /**
     * 头程上架需要重新测量尺寸重量
     * @group test-stock-take-manager-ok
     */
    public function testEntryStockTakeNeedMeasureSuccess()
    {
        // 整理头程数据
        $commodity1 = factory(Commodity::class)->create([
            'length' => 33,
            'width' => 22,
            'height' => 11,
            'weight' => 100,
            'need_measure' => true,
        ]);
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        $entryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
            'boxId' => 1,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity1->id,
            'box_id' => $entryBox->id,
        ]);
        $requestData = [
            'source_id' => $entry->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'container_standard' => '规格数据',
            'has_live_unloading_charge' => false,
            'commodities' => [
                [
                    'id' => $commodity1->id,
                    'count' => 1,
                    'unqualified_count' => 0,
                    'box_id' => $entryBox->boxId,
                    'confirmed_change' => true
                ]
            ],
        ];
        $response = $this->adminSignIn()
            ->post(route('admin.warehouse-storage.stock-take'), $requestData);

        $response->assertStatus(422);
        $response->assertExactJson([
            'message' => '产品尺寸重量发生变化，需要重新测量输入尺寸重量',
            'code' => 0,
        ]);
    }

    /**
     * 测试：货柜规格相关验证
     * @group NonTransportEntryStockTakeAndPuaAwayTest
     */
    public function testContainerStandard()
    {
        $warehouseEntry = factory(InboundOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
            'entryId' => $this->faker->word(),
            'is_transport' => false,
            'is_truck' => $this->faker->boolean,
            'entry_type' => InboundOrder::TYPE_FULL,
            'load_type' => InboundOrder::LOAD_TYPE_FLOOR
        ]);
        $bulkCommodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $stockBody = [
            'commodities' => [[
                'id' => $bulkCommodity->id,
                'weight' => $bulkCommodity->weight,
                'length' => $bulkCommodity->length,
                'width' => $bulkCommodity->width,
                'height' => $bulkCommodity->height,
                'count' => 100,
                'unqualified_count' => 0,
            ]],
            'source_id' => $warehouseEntry->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_NON_TRANSPORT,
            'has_live_unloading_charge' => $this->faker->boolean,
            'loadType' => InboundOrder::LOAD_TYPE_FLOOR
        ];

        $response = $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), $stockBody);
        $response->assertStatus(422);
        $this->assertEquals("货柜规格必填", $response->json('message'));

        // 填写了货柜规格
        $stockBody['container_standard'] = "40GP";
        $response = $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), $stockBody);
        $response->assertOk();
        $this->assertEquals($warehouseEntry->refresh()->container_standard, "40GP");
        // 入库单整柜装载类型
        $this->assertEquals(InboundOrder::LOAD_TYPE_FLOOR, $warehouseEntry->refresh()->load_type);

        // 清点单整柜装载类型
        $this->assertEquals(InboundOrder::LOAD_TYPE_FLOOR, $warehouseEntry->stockTake()->first()->load_type);

        unset($stockBody['loadType']);
        $response = $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), $stockBody);
        $response->assertStatus(422);
        $this->assertEquals("装载类型必填", $response->json('message'));

        $stockBody['loadType'] = InboundOrder::LOAD_TYPE_PALLET;
        $warehouseEntry->state = InboundOrder::STATE_ON_SHELVES;
        $warehouseEntry->load_type = InboundOrder::LOAD_TYPE_FLOOR;
        $warehouseEntry->save();
        $response = $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), $stockBody);
        $response->assertStatus(422);
        $this->assertEquals("该入库单已上架且设置装载类型为floor，不可修改为pallet", $response->json('message'));

        $stockBody['loadType'] = 'haha';
        $response = $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), $stockBody);
        $response->assertStatus(400);
        $this->assertEquals("选定的装载类型是无效的", $response->json('message'));

        // 假设头程已有上架，但清点时修改货柜规格，应当报错
        $stockBody['loadType'] = InboundOrder::LOAD_TYPE_FLOOR;
        $warehouseEntry->state = InboundOrder::STATE_ON_SHELVES;
        $warehouseEntry->save();
        $stockBody['container_standard'] = "20GP";
        $response = $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), $stockBody);
        $response->assertStatus(422);
        $this->assertEquals("该入库单已上架且设置货柜规格为40GP，不可修改为20GP", $response->json('message'));
    }

    /**
     * 一个头程可以多次清点
     * @group NonTransportEntryStockTakeAndPuaAwayTest
     */
    public function testCouldStockTakeMultiTimes()
    {
        $bulkCommodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $warehouseEntry = factory(InboundOrder::class)->create([
            'user_id' => $bulkCommodity->user_id,
            'warehouse_id' => 1,
            'entryId' => $this->faker->word(),
            'is_transport' => false,
            'is_truck' => false,
        ]);
        factory(InboundOrderBox::class)->create([
            'entry_id' => $warehouseEntry->id,
            'state' => InboundOrderBox::STATE_WAIT,
        ]);
        $stockBody = [
            'commodities' => [[
                'id' => $bulkCommodity->id,
                'weight' => $bulkCommodity->weight,
                'length' => $bulkCommodity->length,
                'width' => $bulkCommodity->width,
                'height' => $bulkCommodity->height,
                'count' => 100,
                'unqualified_count' => 0,
            ]],
            'source_id' => $warehouseEntry->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_NON_TRANSPORT,
            'container_standard' => "40GP",
            'has_live_unloading_charge' => false,
        ];
        // 第一次清点
        $this->adminSignIn()
            ->post(route('admin.warehouse-storage.stock-take'), $stockBody)
            ->assertOk();
        // 第二次清点
        $this->adminSignIn()
            ->post(route('admin.warehouse-storage.stock-take'), $stockBody)
            ->assertOk();
    }

    /**
     * 首次上架的清点
     * @group NonTransportEntryStockTakeAndPuaAwayTest
     */
    public function testStockTakeAndFirstEntry()
    {
        $bulkCommodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
            'need_measure' => false,
            'weight' => 20,
            'length' => 100,
            'width' => 50,
            'height' => 30,
        ]);
        $warehouseEntry = factory(InboundOrder::class)->create([
            'user_id' => $bulkCommodity->user_id,
            'warehouse_id' => 1,
            'entryId' => $this->faker->word(),
            'is_transport' => false,
            'is_truck' => false,
        ]);
        factory(InboundOrderBox::class)->create([
            'entry_id' => $warehouseEntry->id,
            'state' => InboundOrderBox::STATE_WAIT,
        ]);
        $oldWeight = $bulkCommodity->weight;
        $oldLength = $bulkCommodity->length;
        $oldWidth = $bulkCommodity->width;
        $oldHeight = $bulkCommodity->height;
        $stockBody = [
            'commodities' => [[
                'id' => $bulkCommodity->id,
                'weight' => ceil($oldWeight * 1.4),
                'length' => ceil($oldLength * 1.5),
                'width' => ceil($oldWidth * 1.6),
                'height' => ceil($oldHeight * 1.7),
                'count' => 100,
                'unqualified_count' => 0,
            ]],
            'source_id' => $warehouseEntry->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_NON_TRANSPORT,
            'container_standard' => "40GP",
            'has_live_unloading_charge' => false,
        ];
        // 此时产品 当前仓库首次上架 尺寸重量超过30%且未确认，应当无法清点
        $this->adminSignIn()
            ->post(route('admin.warehouse-storage.stock-take'), $stockBody)
            ->assertStatus(422);

        // 尺寸重量超过30% 但是确认过，应当可以清点，并修正了产品尺寸重量
        $stockBody['commodities'][0]['confirmed_change'] = true;
        $this->adminSignIn()
            ->post(route('admin.warehouse-storage.stock-take'), $stockBody)
            ->assertOk();

        $bulkCommodity->refresh();
        $this->assertEquals(ceil($bulkCommodity->weight), ceil($oldWeight * 1.4));
        $this->assertEquals(ceil($bulkCommodity->length), ceil($oldLength * 1.5));
        $this->assertEquals(ceil($bulkCommodity->width), ceil($oldWidth * 1.6));
        $this->assertEquals(ceil($bulkCommodity->height), ceil($oldHeight * 1.7));
    }

    /**
     * 只有第一次清点，才能修改是否卡车属性
     * @group NonTransportEntryStockTakeAndPuaAwayTest
     */
    public function testCanOnlyEditIsTruckWhenFirstStockTake()
    {
        $bulkCommodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $warehouseEntry = factory(InboundOrder::class)->create([
            'user_id' => $bulkCommodity->user_id,
            'warehouse_id' => 1,
            'entryId' => $this->faker->word(),
            'is_transport' => false,
            'is_truck' => false,
        ]);
        $warehouseEntryBox = factory(InboundOrderBox::class, 2)->create([
            'entry_id' => $warehouseEntry->id,
            'state' => InboundOrderBox::STATE_WAIT,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $warehouseEntryBox->first()->id,
            'mounted_count' => 0,
            'real_count' => 0,
            'count' => 2,
        ]);

        // 清点第一次，把卡车属性设置为 true
        $stockBody = [
            'commodities' => [[
                'id' => $bulkCommodity->id,
                'weight' => $bulkCommodity->weight,
                'length' => $bulkCommodity->length,
                'width' => $bulkCommodity->width,
                'height' => $bulkCommodity->height,
                'count' => 100,
                'unqualified_count' => 0,
            ]],
            'source_id' => $warehouseEntry->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_NON_TRANSPORT,
            'container_standard' => "40GP",
            'has_live_unloading_charge' => false,
            "is_truck" => true,
            "arrivedTruckCount" => 1,
        ];
        $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), $stockBody)->assertOk();

        // 此时头程的卡车属性应该被修改了, 以及记录了实到卡板数
        $this->assertEquals($warehouseEntry->refresh()->is_truck, true);
        $this->assertEquals($warehouseEntry->arrived_truck_count, 1);

        // 清点第二个，再次修改卡车属性，应该报错
        $stockBody["is_truck"] = false;
        $response = $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), $stockBody);
        $response->assertStatus(422);
        $this->assertStringContainsString("只有第一次清点，才能修改卡车属性", $response->json('message'));
    }

    /**
     * 非转运头程： 一次完整的 清点 和 上架 流程
     * @group NonTransportEntryStockTakeAndPuaAwayTest3
     */
    public function testStockTakeAndPutaway()
    {
        $bulkCommodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $warehouseEntry = factory(InboundOrder::class)->create([
            'user_id' => $bulkCommodity->user_id,
            'warehouse_id' => 1,
            'entryId' => $this->faker->word(),
            'is_transport' => false,
            'is_truck' => false,
            'is_official_shipper' => false,
            'entry_type' => InboundOrder::TYPE_PARTLY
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
            'commodities' => [[
                'id' => $bulkCommodity->id,
                'weight' => $bulkCommodity->weight,
                'length' => $bulkCommodity->length,
                'width' => $bulkCommodity->width,
                'height' => $bulkCommodity->height,
                'count' => '100.',
                'unqualified_count' => 0,
                'box_id' => $warehouseEntryBox->boxId,
            ]],
            'source_id' => $warehouseEntry->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_NON_TRANSPORT,
            'container_standard' => "40GP",
            'has_live_unloading_charge' => false,
        ];
        $response = $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), $stockBody);
        $response->assertStatus(400)
            ->assertJson([
                'message' => '商品数量格式错误，请填写数字',
            ]);

        $stockBody = [
            'commodities' => [[
                'id' => $bulkCommodity->id,
                'weight' => $bulkCommodity->weight,
                'length' => $bulkCommodity->length,
                'width' => $bulkCommodity->width,
                'height' => $bulkCommodity->height,
                'count' => '100',
                'unqualified_count' => '2.',
            ]],
            'source_id' => $warehouseEntry->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_NON_TRANSPORT,
            'container_standard' => "40GP",
            'has_live_unloading_charge' => false,
        ];
        $response = $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), $stockBody);
        $response->assertStatus(400)
            ->assertJson([
                'message' => '废弃数量格式错误，请填写数字',
            ]);

        $stockBody = [
            'commodities' => [[
                'id' => $bulkCommodity->id,
                'weight' => $bulkCommodity->weight,
                'length' => $bulkCommodity->length,
                'width' => $bulkCommodity->width,
                'height' => $bulkCommodity->height,
                'count' => '100',
                'unqualified_count' => '2',
            ]],
            'source_id' => $warehouseEntry->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_NON_TRANSPORT,
            'container_standard' => "40GP",
            'has_live_unloading_charge' => false,
        ];
        $response = $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), $stockBody);
        $response->assertOk();

        $warehouseEntryBox->refresh();

        // 同时有创建了清点记录
        $stock = InboundOrderStocktake::query()->where('source_id', $warehouseEntry->id)
            ->where('source', InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_NON_TRANSPORT)
            ->where('is_transport', false)
            ->first();
        $this->assertNotNull($stock);

        // 有记录了清点的明细
        $stockItems = $stock->items;
        $this->assertNotNull($stockItems);

        //推荐储位
        $requestData = [
            'stocktake_id' => $stock->id,
        ];
        $httpBuildQuery = http_build_query($requestData);
        $response = $this->adminSignIn()->get(route('admin.warehouse-entries.recommend') . '?' . $httpBuildQuery);
        $response->assertOk();
        $containers = $response->json('data.data');
        $this->assertCount(2, $containers);
        //$this->assertEquals($containers[0]['storage_area'], Warehouse::AREA_STACK);

        // 对清点进行上架
        $bulkWarehouseStorage = WarehouseStorage::query()
            ->whereNull('commodity_id')
            ->where('storage_area', Warehouse::AREA_STACK)
            ->first();

        $this->adminSignIn()->post(route('admin.warehouse-entries.do-put-away'), [
            //'isTransport' => false,
            'id' => $warehouseEntry->id,
            'stocktake_id' => $stock->id,
            'shelves_data' => [
                [
                    'commodity_id' => $bulkCommodity->id,
                    'SKU' => $bulkCommodity->SKU,
                    'storage_area' => Warehouse::AREA_STACK,
                    'container_id' => $bulkWarehouseStorage->container_id,
                    'container_type' => $bulkWarehouseStorage->container_type,
                    'count' => 100,
                    'maxcount' => '100',
                    'stocktake_item_id' => $stockItems[0]->id,
                ]
            ],
        ])->assertOk();

        // 看各种数量是否正确：
        $this->assertEquals($item->refresh()->real_count, 100);
        $this->assertEquals($warehouseEntry->refresh()->item_real_count, 100);
        $this->assertEquals($warehouseEntry->state, InboundOrder::STATE_ON_SHELVES);
        $this->assertEquals($bulkWarehouseStorage->refresh()->commodity_id, $bulkCommodity->id);
        $this->assertEquals($stock->refresh()->status, InboundOrderStocktake::STATUS_FINISHED);
    }

    /**
     * 测试 getStockTake 接口的参数验证
     * @test
     * @group get-stock-take-validation
     */
    public function testGetStockTakeValidation()
    {
        $url = route('admin.warehouse-storage.get-stock-take');

        // 1. source_type 必填验证
        $response = $this->adminSignIn()->get($url . '?tracking=123');
        $response->assertStatus(400);
        $this->assertStringContainsString('source type', $response->json('message'));

        // 2. source_type 枚举验证
        $response = $this->adminSignIn()->get($url . '?source_type=invalid_type&source_id=1');
        $response->assertStatus(400);

        // 3. tracking 方式下查询不存在的数据，返回空数组
        $response = $this->adminSignIn()->get($url . '?source_type=return_plan&tracking=unexist_tracking');
        $response->assertOk();
        $response->assertJson(['data' => []]);

        // 4. source_id 方式下查询不存在的数据，返回空数组
        $response = $this->adminSignIn()->get($url . '?source_type=entries&source_id=999999');
        $response->assertOk();
        $response->assertJson(['data' => []]);

        // 5. source_id 必须是数字
        $response = $this->adminSignIn()->get($url . '?source_type=entries&source_id=abc');
        $response->assertStatus(400);

        // 6. order_id 必须是字符串
        $response = $this->adminSignIn()->get($url . '?source_type=entries&source_id=1&order_id[]=1');
        $response->assertStatus(400);
    }
}
// @codingStandardsIgnoreEnd
