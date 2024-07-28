<?php

namespace Http\Controllers\Admin\WarehousesStorageController;

use App\Commodity;
use App\WarehouseEntriesStocktake;
use App\WarehouseEntry;
use App\WarehouseEntryBox;
use App\WarehouseEntryBoxItem;
use Database\Seeders\TestingSeeder;
use Exception;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\TestCase;
use Tests\Traits\SignIn;

class StockTakeTest extends TestCase
{
    // 重置数据
    use DatabaseTransactions;

    // 方便登陆
    use SignIn;
    use WithFaker;

    protected function setUp(): void
    {
        parent::setUp();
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
        $this->artisan('migrate');
    }

    /**
     * 测试下清点的时候传入的各种箱号是否记录正常
     * @test
     * @group test-stock-take-box-id-test
     */
    public function testStockTakeBoxIdTest()
    {
        $url = route('admin.warehouse-storage.stock-take');
        $commodity1 = factory(Commodity::class)->create();
        // 已上架数据
        $onShelfEntry = factory(WarehouseEntry::class)->create([
            'warehouse_id' => 1,
        ]);
        $onShelfEntryBox = factory(WarehouseEntryBox::class)->create([
            'entry_id' => $onShelfEntry->id,
            'boxId' => 1,
        ]);
        factory(WarehouseEntryBoxItem::class)->create([
            'commodity_id' => $commodity1->id,
            'box_id' => $onShelfEntryBox->id,
        ]);
        $onShelfEntry->changeState(WarehouseEntry::STATE_ON_SHELVES);
        // 已上架数据结束
        $entry = factory(WarehouseEntry::class)->create([
            'warehouse_id' => 1,
        ]);
        $entryBox1 = factory(WarehouseEntryBox::class)->create([
            'entry_id' => $entry->id,
            'boxId' => 1,
        ]);
        $entryBoxItem1 = factory(WarehouseEntryBoxItem::class)->create([
            'commodity_id' => $commodity1->id,
            'box_id' => $entryBox1->id,
        ]);
        $entryBox2 = factory(WarehouseEntryBox::class)->create([
            'entry_id' => $entry->id,
            'boxId' => 2,
        ]);
        $entryBoxItem2 = factory(WarehouseEntryBoxItem::class)->create([
            'commodity_id' => $commodity1->id,
            'box_id' => $entryBox2->id,
        ]);
        $count = 10;
        $unqualifiedCount = 2;
        $requestData = [
            'source_id' => $entry->id,
            'source_type' => WarehouseEntriesStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'container_standard' => '规格数据',
            'has_live_unloading_charge' => false,
            'commodities' => [
                [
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
            'source_type' => WarehouseEntriesStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
        ];
        $response = $this->adminSignIn()->get($url . '?' . http_build_query($requestData));
        $content = json_decode($response->content(), true);
        $response->assertOk();

        $data = $content['data'][0];
        $this->assertEquals($entryBox1->boxId . ',' . $entryBox2->boxId, $data['items'][0]['box_id']);

        // 在清点一个数据
        $requestData = [
            'source_id' => $entry->id,
            'source_type' => WarehouseEntriesStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'container_standard' => '规格数据',
            'has_live_unloading_charge' => false,
            'commodities' => [
                [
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
            'source_type' => WarehouseEntriesStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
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
        $commodity1 = factory(Commodity::class)->create();
        $commodity2 = factory(Commodity::class)->create();
        // 已上架数据
        $onShelfEntry = factory(WarehouseEntry::class)->create([
            'warehouse_id' => 1,
        ]);
        $onShelfEntryBox = factory(WarehouseEntryBox::class)->create([
            'entry_id' => $onShelfEntry->id,
            'boxId' => 1,
        ]);
        factory(WarehouseEntryBoxItem::class)->create([
            'commodity_id' => $commodity1->id,
            'box_id' => $onShelfEntryBox->id,
        ]);
        factory(WarehouseEntryBoxItem::class)->create([
            'commodity_id' => $commodity2->id,
            'box_id' => $onShelfEntryBox->id,
        ]);
        $onShelfEntry->changeState(WarehouseEntry::STATE_ON_SHELVES);
        // 已上架数据结束
        $entry = factory(WarehouseEntry::class)->create([
            'warehouse_id' => 1,
        ]);
        $entryBox = factory(WarehouseEntryBox::class)->create([
            'entry_id' => $entry->id,
            'boxId' => 1,
        ]);
        $entryBoxItem1 = factory(WarehouseEntryBoxItem::class)->create([
            'commodity_id' => $commodity1->id,
            'box_id' => $entryBox->id,
        ]);
        $entryBoxItem2 = factory(WarehouseEntryBoxItem::class)->create([
            'commodity_id' => $commodity2->id,
            'box_id' => $entryBox->id,
        ]);
        $count = 10;
        $unqualifiedCount = 2;
        $requestData = [
            'source_id' => $entry->id,
            'source_type' => WarehouseEntriesStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'container_standard' => '规格数据',
            'has_live_unloading_charge' => false,
            'commodities' => [
                [
                    'id' => $commodity1->id,
                    'count' => $count,
                    'unqualified_count' => $unqualifiedCount,
                    'box_id' => $entryBox->boxId,
                ],
                [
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
        $stockTake = WarehouseEntriesStocktake::query()
            ->where('source', WarehouseEntriesStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES)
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
        $this->assertEquals(WarehouseEntriesStocktake::STATUS_WAIT_PUT, $stockTake->status);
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
            'source_type' => WarehouseEntriesStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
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
        $commodity1 = factory(Commodity::class)->create();
        $this->assertTrue($commodity1->isFirstEntry(1));
        $entry = factory(WarehouseEntry::class)->create([
            'warehouse_id' => 1,
        ]);
        $entryBox = factory(WarehouseEntryBox::class)->create([
            'entry_id' => $entry->id,
            'boxId' => 1,
        ]);
        factory(WarehouseEntryBoxItem::class)->create([
            'commodity_id' => $commodity1->id,
            'box_id' => $entryBox->id,
        ]);
        $requestData = [
            'source_id' => $entry->id,
            'source_type' => WarehouseEntriesStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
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
     * 上架清点失败，长宽高、重量的最大值为100,000,000. 请检查是否超出最大值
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
        $entry = factory(WarehouseEntry::class)->create([
            'warehouse_id' => 1,
        ]);
        $entryBox = factory(WarehouseEntryBox::class)->create([
            'entry_id' => $entry->id,
            'boxId' => 1,
        ]);
        factory(WarehouseEntryBoxItem::class)->create([
            'commodity_id' => $commodity1->id,
            'box_id' => $entryBox->id,
        ]);
        $length = $this->faker()->randomElement([22, 100000001]);
        $width = $this->faker()->randomElement([11, 100000001]);
        $height = $this->faker()->randomElement([5, 100000001]);
        $weight = max([$length, $width, $height]) > 100000000 ? 33 : 100000001;
        $requestData = [
            'source_id' => $entry->id,
            'source_type' => WarehouseEntriesStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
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
        $this->adminSignIn()
            ->post(route('admin.warehouse-storage.stock-take'), $requestData)
            ->assertStatus(400)->assertSee('\uff0c\u8bf7\u68c0\u67e5\u662f\u5426\u8d85\u51fa\u6700\u5927\u503c');//请检查是否超出最大值
    }

    /**
     * 首次上架清点成功
     * @group test-stock-take-manager-ok
     */
    public function testFirstEntryStockTakeSuccess()
    {
        // 整理头程数据
        $commodity1 = factory(Commodity::class)->create([
            'length' => 1,
            'width' => 1,
            'height' => 1,
            'weight' => 1,
        ]);
        $entry = factory(WarehouseEntry::class)->create([
            'warehouse_id' => 1,
        ]);
        $entryBox = factory(WarehouseEntryBox::class)->create([
            'entry_id' => $entry->id,
            'boxId' => 1,
        ]);
        factory(WarehouseEntryBoxItem::class)->create([
            'commodity_id' => $commodity1->id,
            'box_id' => $entryBox->id,
        ]);
        $requestData = [
            'source_id' => $entry->id,
            'source_type' => WarehouseEntriesStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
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
        ]);
        $entry = factory(WarehouseEntry::class)->create([
            'warehouse_id' => 1,
        ]);
        $entryBox = factory(WarehouseEntryBox::class)->create([
            'entry_id' => $entry->id,
            'boxId' => 1,
        ]);
        factory(WarehouseEntryBoxItem::class)->create([
            'commodity_id' => $commodity1->id,
            'box_id' => $entryBox->id,
        ]);
        $requestData = [
            'source_id' => $entry->id,
            'source_type' => WarehouseEntriesStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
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
            'need_measure' => true
        ]);
        $entry = factory(WarehouseEntry::class)->create([
            'warehouse_id' => 1,
        ]);
        $entryBox = factory(WarehouseEntryBox::class)->create([
            'entry_id' => $entry->id,
            'boxId' => 1,
        ]);
        factory(WarehouseEntryBoxItem::class)->create([
            'commodity_id' => $commodity1->id,
            'box_id' => $entryBox->id,
        ]);
        $requestData = [
            'source_id' => $entry->id,
            'source_type' => WarehouseEntriesStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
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
        $this->adminSignIn()
            ->post(route('admin.warehouse-storage.stock-take'), $requestData)
            ->assertStatus(200);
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
        $entry = factory(WarehouseEntry::class)->create([
            'warehouse_id' => 1,
        ]);
        $entryBox = factory(WarehouseEntryBox::class)->create([
            'entry_id' => $entry->id,
            'boxId' => 1,
        ]);
        factory(WarehouseEntryBoxItem::class)->create([
            'commodity_id' => $commodity1->id,
            'box_id' => $entryBox->id,
        ]);
        $requestData = [
            'source_id' => $entry->id,
            'source_type' => WarehouseEntriesStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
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
}
