<?php

namespace Http\Controllers\Admin\WarehouseEntriesControllerTest;

use App\Commodity;
use App\Warehouse;
use App\WarehouseEntriesStocktake;
use App\WarehouseEntriesStocktakeItem;
use App\WarehousesStorage;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;
use Tests\Traits\SignIn;
use App\WarehouseEntry;

class DoPutAwayStorageNotFullTest extends TestCase
{
    use DatabaseTransactions;
    use SignIn;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
        });
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
        $this->artisan('migrate');
    }

    /**
     * 1. 后续上架，流通区没放满就去放了密集区，查看是否会报错
     * @test
     * @group test-not-full-do-put-away-two
     * @return void
     */
    public function testNotFullDoPutAwayTwo()
    {
        $url = route('admin.warehouse-entries.do-put-away');
        // 先测试第一种情况
        $commodity1 = factory(Commodity::class)->create();
        $stockTake = factory(WarehouseEntriesStocktake::class)->create([
            'status' => WarehouseEntriesStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = WarehouseEntriesStocktake::STATUS_PRINTED;
        $stockTake->save();

        $item1 = factory(WarehouseEntriesStocktakeItem::class)->create([
            'commodity_id' => $commodity1->id,
            'count' => 5,
            'stocktake_id' => $stockTake->id,
        ]);
        $entry = factory(WarehouseEntry::class)->create([
            'warehouse_id' => 1,
        ]);
        // 查找一个流通区储位
        $storageRack = WarehousesStorage::query()
            ->where('storage_area', Warehouse::AREA_RACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->first();
        // 先给流通区上架5个, 最大数量填 10
        // 整理需要上架的商品数据
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    'commodity_id' => $commodity1->id,
                    'SKU' => $commodity1->SKU,
                    'storage_area' => $storageRack->storage_area,
                    'container_id' => $storageRack->container_id,
                    'count' => 5,
                    'maxcount' => '10',
                    'stocktake_item_id' => $item1->id,
                ],
            ]
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();

        // ok 上架成功，现在流通区不满，同一个商品直接上架密集区，查看是否会报错
        // 查找一个密集区储位
        $storageStack = WarehousesStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->first();
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    'commodity_id' => $commodity1->id,
                    'SKU' => $commodity1->SKU,
                    'storage_area' => $storageStack->storage_area,
                    'container_id' => $storageStack->container_id,
                    'count' => 5,
                    'maxcount' => '10',
                    'stocktake_item_id' => $item1->id,
                ],
            ]
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        // ok 正常报错，捕获一下错误
        $response->assertStatus(422);
        $content = json_decode($response->content(), true);
        $this->assertEquals('商品：' . $commodity1->SKU . ' 发货区域为流通区首次上架流通区储位时必须放满', $content['message']);
        // 再试一下， 极端情况，上架的有流通和密集，加起来流通区方面，看下这种情况能否上架
        $stockTake = factory(WarehouseEntriesStocktake::class)->create([
            'status' => WarehouseEntriesStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = WarehouseEntriesStocktake::STATUS_PRINTED;
        $stockTake->save();

        $item2 = factory(WarehouseEntriesStocktakeItem::class)->create([
            'commodity_id' => $commodity1->id,
            'count' => 10,
            'stocktake_id' => $stockTake->id,
        ]);
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                [
                    'commodity_id' => $commodity1->id,
                    'SKU' => $commodity1->SKU,
                    'storage_area' => $storageStack->storage_area,
                    'container_id' => $storageStack->container_id,
                    'count' => 5,
                    'maxcount' => '10',
                    'stocktake_item_id' => $item2->id,
                ],
                [
                    'commodity_id' => $commodity1->id,
                    'SKU' => $commodity1->SKU,
                    'storage_area' => $storageRack->storage_area,
                    'container_id' => $storageRack->container_id,
                    'count' => 5,
                    'maxcount' => '10',
                    'stocktake_item_id' => $item2->id,
                ],
            ]
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        // ok 成功上架
        $response->assertOk();
    }

    /**
     * 2. 首次上架， 同时上架了流通区和密集区，流通区没放满是否会报错
     * @test
     * @group test-not-full-do-put-away
     * @return void
     */
    public function testNotFullDoPutAway()
    {
        $url = route('admin.warehouse-entries.do-put-away');
        // 先测试第一种情况
        $commodity1 = factory(Commodity::class)->create();
        $stockTake = factory(WarehouseEntriesStocktake::class)->create([
            'status' => WarehouseEntriesStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = WarehouseEntriesStocktake::STATUS_PRINTED;
        $stockTake->save();

        $item1 = factory(WarehouseEntriesStocktakeItem::class)->create([
            'commodity_id' => $commodity1->id,
            'count' => 10,
            'stocktake_id' => $stockTake->id,
        ]);
        $entry = factory(WarehouseEntry::class)->create([
            'warehouse_id' => 1,
        ]);
        // 清点10个, 上 5个流通，5个密集，流通区设置最大数量10
        // 查找一个流通区储位
        $storageRack = WarehousesStorage::query()
            ->where('storage_area', Warehouse::AREA_RACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->first();
        // 查找一个密集区储位
        $storageStack = WarehousesStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->first();

        // 进行头程上架操作
        // 整理需要上架的商品数据
        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
        ];
        $shelvesData = [
            [
                'commodity_id' => $commodity1->id,
                'SKU' => $commodity1->SKU,
                'storage_area' => $storageRack->storage_area,
                'container_id' => $storageRack->container_id,
                'count' => 5,
                'maxcount' => '10',
                'stocktake_item_id' => $item1->id,
            ],
            [
                'commodity_id' => $commodity1->id,
                'SKU' => $commodity1->SKU,
                'storage_area' => $storageStack->storage_area,
                'container_id' => $storageStack->container_id,
                'count' => 5,
                'maxcount' => '5',
                'stocktake_item_id' => $item1->id,
            ],
        ];
        $requestData['shelves_data'] = $shelvesData;

        // 开始上架，查看是否报错
        $response = $this->adminSignIn()->post($url, $requestData);
        // ok 正常报出来了错误, 验证下错误
        $response->assertStatus(422);
        $content = json_decode($response->content(), true);
        $this->assertEquals('商品：' . $commodity1->SKU . ' 发货区域为流通区首次上架流通区储位时必须放满', $content['message']);

        // 再试下正确上架情况，看下是否影响到了 正常的上架流程
        $requestData['shelves_data'] = [
            [
                'commodity_id' => $commodity1->id,
                'SKU' => $commodity1->SKU,
                'storage_area' => $storageRack->storage_area,
                'container_id' => $storageRack->container_id,
                'count' => 5,
                'maxcount' => '5',
                'stocktake_item_id' => $item1->id,
            ],
            [
                'commodity_id' => $commodity1->id,
                'SKU' => $commodity1->SKU,
                'storage_area' => $storageStack->storage_area,
                'container_id' => $storageStack->container_id,
                'count' => 5,
                'maxcount' => '5',
                'stocktake_item_id' => $item1->id,
            ],
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();
    }
}
