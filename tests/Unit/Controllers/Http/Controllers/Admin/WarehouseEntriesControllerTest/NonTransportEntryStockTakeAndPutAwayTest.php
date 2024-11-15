<?php

namespace Tests\Unit\Controllers\Http\Controllers\Admin\WarehouseEntriesControllerTests;

use App\Commodity;
use App\BulkWarehouseEntry;
use App\BulkWarehouseEntryBox;
use App\BulkWarehouseEntryBoxItem;
use App\User;
use App\Warehouse;
use App\InboundOrderStocktake;
use App\WarehousesStorage;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;

/**
 * 大宗非转运头程：清点 和 上架 测试
 */
class NonTransportEntryStockTakeAndPutAwayTest extends FeatureTestCase
{
    use WithFaker;
    // 重置数据
    use DatabaseTransactions;

    // 方便登陆
    use SignIn;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $user = User::query()->first();
        $user->balance = 100;
        $user->credit = 100;
        $user->confirmed_clause = true;
        $user->save();
        $this->user = $user;
        $this->mockUserPanel($user->getAttributes());
        $this->mockMessageServer();
    }

    /**
     * 测试：货柜规格相关验证
     * @group NonTransportEntryStockTakeAndPuaAwayTest
     */
    public function testContainerStandard()
    {
        $warehouseEntry = factory(BulkWarehouseEntry::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
            'entryId' => $this->faker->word(),
            'is_transport' => false,
            'is_truck' => $this->faker->boolean,
            'entry_type' => BulkWarehouseEntry::TYPE_FULL
        ]);
        $bulkCommodity = factory(Commodity::class)->create([
            'weight' => 1,
            'length' => 2,
            'width' => 3,
            'height' => 4,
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
        ];

        $response = $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), $stockBody);
        $response->assertStatus(422);
        $this->assertEquals("货柜规格必填", $response->json('message'));

        // 填写了货柜规格
        $stockBody['container_standard'] = "40GP";
        $response = $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), $stockBody);
        $response->assertOk();
        $this->assertEquals($warehouseEntry->refresh()->container_standard, "40GP");

        // 假设头程已有上架，但清点时修改货柜规格，应当报错
        $warehouseEntry->state = BulkWarehouseEntry::STATE_ON_SHELVES;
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
            'weight' => 1,
            'length' => 2,
            'width' => 3,
            'height' => 4,
            'user_id' => $this->user->id,
        ]);
        $warehouseEntry = factory(BulkWarehouseEntry::class)->create([
            'user_id' => $bulkCommodity->user_id,
            'warehouse_id' => 1,
            'entryId' => $this->faker->word(),
            'is_transport' => false,
            'is_truck' => false,
        ]);
        factory(BulkWarehouseEntryBox::class)->create([
            'entry_id' => $warehouseEntry->id,
            'state' => BulkWarehouseEntryBox::STATE_WAIT,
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
            'weight' => 1,
            'length' => 2,
            'width' => 3,
            'height' => 4,
            'user_id' => $this->user->id,
        ]);
        $warehouseEntry = factory(BulkWarehouseEntry::class)->create([
            'user_id' => $bulkCommodity->user_id,
            'warehouse_id' => 1,
            'entryId' => $this->faker->word(),
            'is_transport' => false,
            'is_truck' => false,
        ]);
        factory(BulkWarehouseEntryBox::class)->create([
            'entry_id' => $warehouseEntry->id,
            'state' => BulkWarehouseEntryBox::STATE_WAIT,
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
        // 此时产品 尺寸重量超过30%且未确认，应当无法清点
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
            'weight' => 1,
            'length' => 2,
            'width' => 3,
            'height' => 4,
            'user_id' => $this->user->id,
        ]);
        $warehouseEntry = factory(BulkWarehouseEntry::class)->create([
            'user_id' => $bulkCommodity->user_id,
            'warehouse_id' => 1,
            'entryId' => $this->faker->word(),
            'is_transport' => false,
            'is_truck' => false,
        ]);
        $warehouseEntryBox = factory(BulkWarehouseEntryBox::class, 2)->create([
            'entry_id' => $warehouseEntry->id,
            'state' => BulkWarehouseEntryBox::STATE_WAIT,
        ]);
        factory(BulkWarehouseEntryBoxItem::class)->create([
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
            'weight' => 1,
            'length' => 2,
            'width' => 3,
            'height' => 4,
            'user_id' => $this->user->id,
        ]);
        $warehouseEntry = factory(BulkWarehouseEntry::class)->create([
            'user_id' => $bulkCommodity->user_id,
            'warehouse_id' => 1,
            'entryId' => $this->faker->word(),
            'is_transport' => false,
            'is_truck' => false,
            'is_official_shipper' => false,
            'entry_type' => BulkWarehouseEntry::TYPE_EXPRESS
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
        $warehouseEntry->runEvent('confirm_shipping');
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
        $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), $stockBody)->assertOk();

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
        $response = $this->adminSignIn()->get(route('admin.bulk-warehouse-entries.recommend') . '?' . $httpBuildQuery);
        $response->assertOk();
        $containers = $response->json('data.data');
        $this->assertCount(2, $containers);
        //$this->assertEquals($containers[0]['storage_area'], Warehouse::AREA_STACK);

        // 对清点进行上架
        $bulkWarehouseStorage = WarehousesStorage::query()
            ->whereNull('commodity_id')
            ->where('storage_area', Warehouse::AREA_STACK)
            ->first();

        $this->adminSignIn()->post(route('admin.bulk-warehouse-entries.do-put-away'), [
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
        $this->assertEquals($warehouseEntry->state, BulkWarehouseEntry::STATE_ON_SHELVES);
        $this->assertEquals($bulkWarehouseStorage->refresh()->commodity_id, $bulkCommodity->id);
        $this->assertEquals($stock->refresh()->status, InboundOrderStocktake::STATUS_FINISHED);
    }
}
