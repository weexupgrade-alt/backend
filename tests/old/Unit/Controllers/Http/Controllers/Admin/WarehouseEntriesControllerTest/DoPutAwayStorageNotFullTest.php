<?php

namespace Tests\old\Unit\Controllers\Http\Controllers\Admin\WarehouseEntriesControllerTests;

use App\Commodity;
use App\InboundOrder;
use App\InboundOrderStocktake;
use App\InboundOrderStocktakeItem;
use App\Warehouse;
use App\WarehouseStorage;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\old\TestCase;
use Tests\old\Traits\SignIn;

// @codingStandardsIgnoreStart
class DoPutAwayStorageNotFullTest extends TestCase
{
    use DatabaseTransactions;
    use SignIn;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');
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
     * 测试一下，一个商品先上架一次，然后第二次上架两个储位，查看第二个储位的上架数量是否会收到第一个储位的牵连
     * @test
     * @group test-put-away-one-commodity-two-put
     */
    public function testPutAwayOneComodityTwoPut()
    {
        $url = route('admin.warehouse-entries.do-put-away');
        $commodity1 = factory(Commodity::class)->create();
        // 整理第一次上架数据
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();
        $item1 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity1->id,
            'count' => 20,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
        ]);
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        // 查找一个流通区储位
        $storageRack = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_RACK)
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
                    'storage_area' => $storageRack->storage_area,
                    'container_id' => $storageRack->container_id,
                    'count' => 20,
                    'maxcount' => '100',
                    'stocktake_item_id' => $item1->id
                ],
            ]
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();

        // 查看储位情况
        $storageRack->fresh();
        $this->assertEquals(20, $storageRack->total_mounted_count);

        // --------------------- 开始第二次上架
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();
        $item1 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity1->id,
            'count' => 100,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
        ]);
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        // 查找一个 密集区储位
        $storageStack = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->first();

        $requestData = [
            'id' => $entry->id,
            'stocktake_id' => $stockTake->id,
            'shelves_data' => [
                // 上架一个流通区，在上架一个密集区
                [
                    'commodity_id' => $commodity1->id,
                    'SKU' => $commodity1->SKU,
                    'storage_area' => $storageRack->storage_area,
                    'container_id' => $storageRack->container_id,
                    'count' => 80,
                    'maxcount' => '100',
                    'stocktake_item_id' => $item1->id
                ],
                [
                    'commodity_id' => $commodity1->id,
                    'SKU' => $commodity1->SKU,
                    'storage_area' => $storageStack->storage_area,
                    'container_id' => $storageStack->container_id,
                    'count' => 20,
                    'maxcount' => '20',
                    'stocktake_item_id' => $item1->id
                ],
            ]
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        $response->assertOk();

        $storageStack->refresh();
        $storageRack->fresh();
        $this->assertEquals(20, $storageStack->total_mounted_count);
        $this->assertEquals(100, $storageRack->total_mounted_count);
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
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();

        $item1 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity1->id,
            'count' => 5,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
        ]);
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        // 查找一个流通区储位
        $storageRack = WarehouseStorage::query()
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
        $storageStack = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->first();
        $item3 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity1->id,
            'count' => 5,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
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
                    'stocktake_item_id' => $item3->id,
                ],
            ]
        ];
        $response = $this->adminSignIn()->post($url, $requestData);
        // ok 正常报错，捕获一下错误
        $response->assertStatus(422);
        $content = json_decode($response->content(), true);
        $this->assertEquals('商品：' . $commodity1->SKU . ' 发货区域为流通区首次上架流通区储位时必须放满', $content['message']);
        // 再试一下， 极端情况，上架的有流通和密集，加起来流通区方面，看下这种情况能否上架
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();

        $item2 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity1->id,
            'count' => 10,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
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
        $stockTake = factory(InboundOrderStocktake::class)->create([
            'status' => InboundOrderStocktake::STATUS_PRINTED,
        ]);
        $stockTake->status = InboundOrderStocktake::STATUS_PRINTED;
        $stockTake->save();

        $item1 = factory(InboundOrderStocktakeItem::class)->create([
            'commodity_id' => $commodity1->id,
            'count' => 10,
            'stocktake_id' => $stockTake->id,
            'put_item_count' => 0,
        ]);
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        // 清点10个, 上 5个流通，5个密集，流通区设置最大数量10
        // 查找一个流通区储位
        $storageRack = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_RACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->first();
        // 查找一个密集区储位
        $storageStack = WarehouseStorage::query()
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
// @codingStandardsIgnoreEnd
