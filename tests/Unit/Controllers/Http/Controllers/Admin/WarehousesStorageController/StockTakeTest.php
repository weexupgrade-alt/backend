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
use Tests\TestCase;
use Tests\Traits\SignIn;

class StockTakeTest extends TestCase
{
    // 重置数据
    use DatabaseTransactions;
    // 方便登陆
    use SignIn;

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
}
