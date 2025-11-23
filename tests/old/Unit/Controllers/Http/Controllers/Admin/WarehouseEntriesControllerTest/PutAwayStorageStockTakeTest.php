<?php

namespace Tests\old\Unit\Controllers\Http\Controllers\Admin\WarehouseEntriesControllerTests;

use App\Commodity;
use App\InboundOrder;
use App\InboundOrderStocktake;
use App\InboundOrderStocktakeItem;
use App\Warehouse;
use App\WarehouseInventoryLog;
use App\WarehouseStorage;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\TestCase;
use Tests\old\Traits\SignIn;

// @codingStandardsIgnoreStart
class PutAwayStorageStockTakeTest extends TestCase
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
        $this->commodity1 = factory(Commodity::class)->create();
        $this->artisan('migrate');
    }

    /**
     * 测试一下头程上架清点相关的数据准确性
     * @test
     * @group test-warehouse-entries-stock-take
     * @return void
     */
    public function testWarehouseEntriesStockTake()
    {
        // 整理一个头程单
        $commodity1 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $commodity2 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        $commodity3 = factory(Commodity::class)->create([
            'user_id' => 80000,
        ]);
        // 整理测试数据
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'user_id' => 80000,
        ]);
        // 查找一个流通区储位
        $containerRack1 = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => 1000,
        ]);
        $containerRack2 = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => 1001,
        ]);
        $containerRack3 = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'commodity_id' => null,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => 1002,
        ]);
        // 整理一下清点数据
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
            'source_id' => $entry->id,
            'source' => InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();

        // 三个商品，这里清理出来三个清点子类
        $item1 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity3,
            'count' => 3,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
        ]);
        $item2 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity2,
            'count' => 2,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
        ]);
        $item3 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity1,
            'count' => 1,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
        ]);

        // 清点数据有了， 执行一次上架操作，上架数量和清点数量不一致，查看是否可以上架成功
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    'commodity_id' => $commodity2->id,
                    'SKU' => $commodity2->SKU,
                    'storage_area' => $containerRack1->storage_area,
                    'container_id' => $containerRack1->container_id,
                    'count' => 10,
                    'maxcount' => '20',
                    'stocktake_item_id' => $item2->id,
                ]
            ],
        ];

        // 上架的商品种类， 和清单的商品种类不一致，查看是否会报错
        $url = route('admin.warehouse-entries.do-put-away');
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $response->assertStatus(422);
        $this->assertEquals('发现清点中的商品没有进行上架', $content['message']);

        // 这次商品类别够了， 但是上架数量和清点不一致查看是否报错
        $requestData['shelves_data'] = [
            [
                'commodity_id' => $commodity1->id,
                'SKU' => $commodity1->SKU,
                'storage_area' => $containerRack1->storage_area,
                'container_id' => $containerRack1->container_id,
                'count' => 3,
                'maxcount' => '20',
                'stocktake_item_id' => $item3->id,
            ],
            [
                'commodity_id' => $commodity2->id,
                'SKU' => $commodity2->SKU,
                'storage_area' => $containerRack2->storage_area,
                'container_id' => $containerRack2->container_id,
                'count' => 2,
                'maxcount' => '20',
                'stocktake_item_id' => $item2->id,
            ],
            [
                'commodity_id' => $commodity3->id,
                'SKU' => $commodity3->SKU,
                'storage_area' => $containerRack3->storage_area,
                'container_id' => $containerRack3->container_id,
                'count' => 1,
                'maxcount' => '20',
                'stocktake_item_id' => $item1->id,
            ],
        ];
        // 这次商品类别够了， 但是上架数量和清点不一致查看是否报错
        $url = route('admin.warehouse-entries.do-put-away');
        $response = $this->adminSignIn()->post($url, $requestData);
        $content = json_decode($response->content(), true);
        $this->assertStringNotContainsString($content['message'], '清点剩余数量和预计上架数量不一致');
        //$this->assertEquals($content['message'], '商品：' . $commodity1->barCode . ' 清点和上架数量不一致');
        // 进行一次成功的上架，查看上架后的清点单数据是否正常
        $requestData['shelves_data'] = [
            [
                'commodity_id' => $commodity1->id,
                'SKU' => $commodity1->SKU,
                'storage_area' => $containerRack1->storage_area,
                'container_id' => $containerRack1->container_id,
                'count' => 1,
                'maxcount' => '20',
                'stocktake_item_id' => $item3->id,
            ],
            [
                'commodity_id' => $commodity2->id,
                'SKU' => $commodity2->SKU,
                'storage_area' => $containerRack2->storage_area,
                'container_id' => $containerRack2->container_id,
                'count' => 2,
                'maxcount' => '20',
                'stocktake_item_id' => $item2->id,
            ],
            [
                'commodity_id' => $commodity3->id,
                'SKU' => $commodity3->SKU,
                'storage_area' => $containerRack3->storage_area,
                'container_id' => $containerRack3->container_id,
                'count' => 3,
                'maxcount' => '20',
                'stocktake_item_id' => $item1->id,
            ],
        ];
        // 进行一次成功的上架，查看上架后的清点单数据是否正常
        $url = route('admin.warehouse-entries.do-put-away');
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();

        // 查看清点单的各项数据， 是否准确
        $item1->refresh();
        $item2->refresh();
        $item3->refresh();

        $this->assertEquals(3, $item1->count);
        $this->assertEquals(3, $item1->put_item_count);
        $this->assertEquals(2, $item2->count);
        $this->assertEquals(2, $item2->put_item_count);
        $this->assertEquals(1, $item3->count);
        $this->assertEquals(1, $item3->put_item_count);

        // 在这里查下 这三个商品上架之后的出入库日志 request_id 是否一致
        $log1 = WarehouseInventoryLog::query()->where('commodity_id', $commodity1->id)->latest()->first();
        $log2 = WarehouseInventoryLog::query()->where('commodity_id', $commodity2->id)->latest()->first();
        $log3 = WarehouseInventoryLog::query()->where('commodity_id', $commodity3->id)->latest()->first();
        $this->assertEquals($log1->request_id, $log2->request_id, $log3->request_id);
    }
}
// @codingStandardsIgnoreEnd
