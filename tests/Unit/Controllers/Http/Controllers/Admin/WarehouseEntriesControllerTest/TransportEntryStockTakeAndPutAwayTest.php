<?php

namespace Tests\Unit\Controllers\Http\Controllers\Admin\WarehouseEntriesControllerTests;

use App\Commodity;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\InboundOrderStocktake;
use App\Services\Charge\Manager\WarehouseEntry\ThirdParty\UnloadingFullManager;
use App\Services\Charge\Manager\WarehouseEntry\ThirdParty\UnloadingPartlyManager;
use App\Services\UserPanel\UserPanelService;
use App\User;
use App\Warehouse;
use App\WarehouseStorage;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;

/**
 * 大宗转运：清点 和 上架 测试
 */
class TransportEntryStockTakeAndPutAwayTest extends FeatureTestCase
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
     */
    public function testContainerStandard()
    {
        $entry = factory(InboundOrder::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
            'entryId' => $this->faker->word(),
            'is_transport' => true,
            'is_truck' => $this->faker->boolean,
            'entry_type' => InboundOrder::TYPE_FULL
        ]);
        $box = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
            'state' => InboundOrderBox::STATE_WAIT,
        ]);
        $box->state = InboundOrderBox::STATE_WAIT;
        $box->save();

        $stockBody = [
            'boxes' => [[
                'id' => $box->id,
                'weight' => 10,
                'length' => 10,
                'width' => 10,
                'height' => 10,
            ]],
            'source_id' => $entry->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT,
            'has_live_unloading_charge' => false,
        ];
        $response = $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), $stockBody);
        $response->assertStatus(422);
        $this->assertEquals("货柜规格必填", $response->json('message'));

        // 填写了货柜规格
        $stockBody['container_standard'] = "40GP";
        $response = $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), $stockBody);
        $response->assertOk();
        $this->assertEquals($entry->refresh()->container_standard, "40GP");

        // 假设头程已有上架，但清点时修改货柜规格，应当报错
        $entry->state = InboundOrder::STATE_ON_SHELVES;
        $entry->save();
        $stockBody['container_standard'] = "20GP";
        $response = $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), $stockBody);
        $response->assertStatus(422);
        $this->assertEquals("该入库单已上架且设置货柜规格为40GP，不可修改为20GP", $response->json('message'));
    }

    /**
     * 清点时：需要录入箱子的尺寸和重量
     */
    public function testNeedBoxWightAndLengthWhileStockTake()
    {
        $bulkCommodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $warehouseEntry = factory(InboundOrder::class)->create([
            'user_id' => $bulkCommodity->user_id,
            'warehouse_id' => 1,
            'entryId' => $this->faker->word(),
            'is_transport' => true,
        ]);
        $warehouseEntryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $warehouseEntry->id,
            'state' => InboundOrderBox::STATE_WAIT,
        ]);
        $stockBody = [
            'boxes' => [[
                'id' => $warehouseEntryBox->id,
            ]],
            'source_id' => $warehouseEntry->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT,
            'container_standard' => "40GP",
            'has_live_unloading_charge' => false,
        ];
        $response = $this->adminSignIn()
            ->post(route('admin.warehouse-storage.stock-take'), $stockBody);
        $response->assertStatus(400);
        $message = $response->json('message');
        $this->assertStringContainsString("weight 字段必须填写", $message);
    }

    /**
     * 箱子不能重复清点
     */
    public function testBoxCouldNotReStockTake()
    {
        $bulkCommodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $warehouseEntry = factory(InboundOrder::class)->create([
            'user_id' => $bulkCommodity->user_id,
            'warehouse_id' => 1,
            'entryId' => $this->faker->word(),
            'is_transport' => true,
        ]);
        $warehouseEntryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $warehouseEntry->id,
            'state' => InboundOrderBox::STATE_WAIT,
        ]);
        $warehouseEntryBox->state = InboundOrderBox::STATE_WAIT;
        $warehouseEntryBox->save();

        factory(InboundOrderBoxItem::class)->create([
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
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT,
            'container_standard' => "40GP",
            'has_live_unloading_charge' => false,
        ];
        $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), $stockBody)->assertOk();

        // 再次清点，应该会报错，已经被清点过了
        $this->adminSignIn()
            ->post(route('admin.warehouse-storage.stock-take'), $stockBody)
            ->assertJsonFragment(["message" => "箱子{$warehouseEntryBox->boxId} 已经被清点过了，不能重复清点"]);
    }

    /**
     * 可以清点多次，只要不是重复的箱子
     */
    public function testEntryCouldStockMultiTimes()
    {
        $bulkCommodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $warehouseEntry = factory(InboundOrder::class)->create([
            'user_id' => $bulkCommodity->user_id,
            'warehouse_id' => 1,
            'entryId' => $this->faker->word(),
            'is_transport' => true,
            'is_truck' => $this->faker->boolean()
        ]);
        $warehouseEntryBox = factory(InboundOrderBox::class, 2)->create([
            'entry_id' => $warehouseEntry->id,
            'state' => InboundOrderBox::STATE_WAIT,
        ]);
        $warehouseEntryBox->each(function (InboundOrderBox $box) use ($bulkCommodity) {
            $box->state = InboundOrderBox::STATE_WAIT;
            $box->save();
        });

        $warehouseEntryBox->each(function (InboundOrderBox $warehouseEntryBox) use ($bulkCommodity) {
            return $warehouseEntryBox->items()->save(factory(InboundOrderBoxItem::class)->make([
                'commodity_id' => $bulkCommodity->id,
                'box_id' => $warehouseEntryBox->id,
                'mounted_count' => 0,
                'real_count' => 0,
                'count' => 2,
            ]));
        });
        $stockBody = [
            'boxes' => [[
                'id' => $warehouseEntryBox->first()->id,
                'weight' => 10,
                'length' => 10,
                'width' => 10,
                'height' => 10,
            ]],
            'source_id' => $warehouseEntry->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT,
            'container_standard' => "40GP",
            'has_live_unloading_charge' => false,
        ];
        $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), $stockBody)->assertOk();

        // 再清点第二个箱子，应当能正常清点
        $stockBody["boxes"][0]['id'] = $warehouseEntryBox->last()->id;
        $this->adminSignIn()
            ->post(route('admin.warehouse-storage.stock-take'), $stockBody)
            ->assertOk();
    }

    /**
     * 只有第一次清点，才能修改是否卡车属性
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
            'is_transport' => true,
            'is_truck' => false,
        ]);
        $warehouseEntryBox = factory(InboundOrderBox::class, 2)->create([
            'entry_id' => $warehouseEntry->id,
            'state' => InboundOrderBox::STATE_WAIT,
        ]);
        $warehouseEntryBox->each(function (InboundOrderBox $box) use ($bulkCommodity) {
            $box->state = InboundOrderBox::STATE_WAIT;
            $box->save();
        });

        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $warehouseEntryBox->first()->id,
            'mounted_count' => 0,
            'real_count' => 0,
            'count' => 2,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $warehouseEntryBox->last()->id,
            'mounted_count' => 0,
            'real_count' => 0,
            'count' => 2,
        ]);

        // 清点第一个箱子，把卡车属性设置为true
        $stockBody = [
            'boxes' => [[
                'id' => $warehouseEntryBox->first()->id,
                'weight' => 10,
                'length' => 10,
                'width' => 10,
                'height' => 10,
            ]],
            'source_id' => $warehouseEntry->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT,
            'container_standard' => "40GP",
            'has_live_unloading_charge' => false,
            "is_truck" => true,
            "arrivedTruckCount" => 1
        ];
        $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), $stockBody)->assertOk();

        // 此时头程的卡车属性应该被修改了, 以及记录了实到卡板数
        $this->assertEquals($warehouseEntry->refresh()->is_truck, true);
        $this->assertEquals($warehouseEntry->arrived_truck_count, 1);

        // 清点第二个，再次修改卡车属性，应该报错
        $stockBody["is_truck"] = false;
        $stockBody["boxes"][0]['id'] = $warehouseEntryBox->last()->id;
        $response = $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), $stockBody);
        $response->assertStatus(422);
        $this->assertStringContainsString("只有第一次清点，才能修改卡车属性", $response->json('message'));
    }


    /**
     * 只有第一次上架时，才根据实到卡板数收卸柜费
     * 只有： 第三方、加币、卡车、散卡，这几个条件满足才会收这个费用
     * @group testUnloadingChargeWhenFirstPutAway
     */
    public function testUnloadingChargeWhenFirstPutAway()
    {
        $bulkCommodity = factory(Commodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $CADWarehouse = factory(Warehouse::class)->create([
            'currency' => "CAD"
        ]);
        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => $CADWarehouse->id,
        ]);
        $warehouseEntry = factory(InboundOrder::class)->create([
            'user_id' => $bulkCommodity->user_id,
            'warehouse_id' => $CADWarehouse->id,
            'entryId' => $this->faker->word(),
            'is_transport' => true,
            'is_truck' => true,
            'entry_type' => InboundOrder::TYPE_PARTLY,
            'is_official_shipper' => false,
        ]);
        $warehouseEntryBox = factory(InboundOrderBox::class, 2)->create([
            'entry_id' => $warehouseEntry->id,
            'state' => InboundOrderBox::STATE_WAIT,
        ]);
        $warehouseEntryBox->each(function (InboundOrderBox $box) use ($bulkCommodity) {
            $box->state = InboundOrderBox::STATE_WAIT;
            $box->save();
        });

        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $warehouseEntryBox->first()->id,
            'mounted_count' => 0,
            'real_count' => 0,
            'count' => 2,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $warehouseEntryBox->last()->id,
            'mounted_count' => 0,
            'real_count' => 0,
            'count' => 2,
        ]);
        $warehouseEntry->runEvent('confirm_shipping');
        $stockBody = [
            'boxes' => [[
                'id' => $warehouseEntryBox->first()->id,
                'weight' => 10,
                'length' => 10,
                'width' => 10,
                'height' => 10,
            ]],
            'source_id' => $warehouseEntry->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT,
            'container_standard' => "40GP",
            'has_live_unloading_charge' => false,
            "is_truck" => true,
            "arrivedTruckCount" => 1
        ];
        $response = $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), $stockBody);
        $response->assertOk();
        $stockId = $response->json('data.id');

        // 对第一次清点进行上架
        $bulkWarehouseStorage = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->where('is_full', false)
            ->orderBy('id')->first();
        $bulkWarehouseStorage->warehouse_id = $CADWarehouse->id;
        $bulkWarehouseStorage->save();

        $warehouseEntry->refresh();
        // 即将调用的获取价格表的函数
        $call_arg = [
            UnloadingFullManager::PACKAGE_NAME_THIRDPARTY_PARTLY,
            UserPanelService::PACKAGE_TYPE_INBOUND_ORDER,
            UserPanelService::CHARGE_TYPE_AT_ONCE,
            $warehouseEntry->currency,
            $warehouseEntry->user_id,
            $warehouseEntry->warehouse_id,
            [
                "container_standard" => $warehouseEntry->container_standard,
                'arrived_truck_count' => $warehouseEntry->arrived_truck_count,
                "is_live_unloading" => $warehouseEntry->has_live_unloading_charge,
                "boxes_count" => $warehouseEntry->boxes()->count(),
                "skus_count" => 1,
            ]
        ];
        $this->mockUserPanel([], ['getChargePackages' => ['args' => $call_arg]]);
        $this->adminSignIn()->post(route('admin.warehouse-entries.do-put-away'), [
            'id' => $warehouseEntry->id,
            'stocktake_id' => $stockId,
            'shelves_data' => [
                [
                    "box_id" => $warehouseEntryBox->first()->id,
                    "storage_area" => $bulkWarehouseStorage->storage_area,
                    "container_id" => $bulkWarehouseStorage->container_id,
                    "is_full" => false,
                ],
            ]
        ])->assertOk();

        // 清点第二个箱子
        $stockBody = [
            'boxes' => [[
                'id' => $warehouseEntryBox->last()->id,
                'weight' => 10,
                'length' => 10,
                'width' => 10,
                'height' => 10,
            ]],
            'source_id' => $warehouseEntry->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT,
            'container_standard' => "40GP",
            'has_live_unloading_charge' => false,
            "is_truck" => true,
            "arrivedTruckCount" => 1
        ];
        $response = $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), $stockBody);
        $response->assertOk();
        $stockId = $response->json('data.id');
        // 即将调用的获取价格表的函数
        $call_arg = [
            UnloadingFullManager::PACKAGE_NAME_THIRDPARTY_PARTLY,
            UserPanelService::PACKAGE_TYPE_INBOUND_ORDER,
            UserPanelService::CHARGE_TYPE_AT_ONCE,
            $warehouseEntry->currency,
            $warehouseEntry->user_id,
            $warehouseEntry->warehouse_id,
            [
                "container_standard" => $warehouseEntry->container_standard,
                'arrived_truck_count' => 0,// 后续再次调用到 UnloadingPartlyManager 的 getUnloadingCharge 方法时，不再收取，应该返回 0
                "is_live_unloading" => $warehouseEntry->has_live_unloading_charge,
                "boxes_count" => $warehouseEntry->boxes()->count(),
                "skus_count" => 1,
            ]
        ];
        $this->mockUserPanel([], ['getChargePackages' => ['args' => $call_arg]]);
        $this->adminSignIn()->post(route('admin.warehouse-entries.do-put-away'), [
            'id' => $warehouseEntry->id,
            'stocktake_id' => $stockId,
            'shelves_data' => [
                [
                    "box_id" => $warehouseEntryBox->last()->id,
                    "storage_area" => $bulkWarehouseStorage->storage_area,
                    "container_id" => $bulkWarehouseStorage->container_id,
                    "is_full" => false,
                ],
            ]
        ])->assertOk();
    }

    /**
     * 测试：一个完整的 清点 和 上架流程
     * @group TransportEntryStockTakeAndPutAwayTest-testStockTakeAndPutaway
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
            'is_transport' => true,
            'is_truck' => false,
            'is_official_shipper' => false,
            'entry_type' => InboundOrder::TYPE_EXPRESS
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
            'boxes' => [[
                'id' => $warehouseEntryBox->id,
                'weight' => 10,
                'length' => 10,
                'width' => 10,
                'height' => 10,
            ]],
            'source_id' => $warehouseEntry->id,
            'source_type' => InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT,
            'container_standard' => "40GP",
            'has_live_unloading_charge' => false,
        ];
        $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), $stockBody)->assertOk();

        $warehouseEntryBox->refresh();

        // 断言标记箱子被标记为了清点, 并且记录了长宽高重量
        $this->assertEquals(InboundOrderBox::STATE_STOCKTAKE, $warehouseEntryBox->state);
        $this->assertEquals(10, $warehouseEntryBox->length);
        $this->assertEquals(10, $warehouseEntryBox->width);
        $this->assertEquals(10, $warehouseEntryBox->height);
        $this->assertEquals(10, $warehouseEntryBox->weight);

        // 同时有创建了清点记录
        $stock = InboundOrderStocktake::query()->where('source_id', $warehouseEntry->id)
            ->where('source', InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT)
            ->where('is_transport', true)
            ->first();
        $this->assertNotNull($stock);

        // 有记录了清点的箱子明细
        $stockBox = $stock->boxes()->where('box_id', $warehouseEntryBox->id)->first();
        $this->assertNotNull($stockBox);

        //推荐储位
        $requestData = [
            'stocktake_id' => $stock->id,
        ];
        $httpBuildQuery = http_build_query($requestData);
        $response = $this->adminSignIn()->get(route('admin.warehouse-entries.recommend') . '?' . $httpBuildQuery);
        $response->assertOk();
        $containers = $response->json('data.data');
        $this->assertCount(1, $containers);
        //$this->assertEquals($containers[0]['storage_area'], Warehouse::AREA_STACK);

        // 对清点进行上架
        $bulkWarehouseStorage = WarehouseStorage::query()
            ->where('storage_area', Warehouse::AREA_STACK)
            ->whereNull('commodity_id')
            ->where('warehouse_id', 1)
            ->where('is_full', false)
            ->orderBy('id')->first();
        $response = $this->adminSignIn()->post(route('admin.warehouse-entries.do-put-away'), [
            'id' => $warehouseEntry->id,
            'stocktake_id' => $stock->id,
            'shelves_data' => [
                [
                    "box_id" => $stockBox->box_id,
                    "storage_area" => $bulkWarehouseStorage->storage_area,
                    "container_id" => $bulkWarehouseStorage->container_id,
                    "is_full" => false,
                ],
            ]
        ]);
        $response->assertOk();
        // 看各种数量是否正确：
        $this->assertEquals($item->refresh()->mounted_count, 2);
        $this->assertEquals($warehouseEntry->refresh()->item_real_count, 2);
        $this->assertEquals($warehouseEntry->state, InboundOrder::STATE_ON_SHELVES);
        $this->assertEquals($stock->refresh()->status, InboundOrderStocktake::STATUS_FINISHED);
        $this->assertEquals($warehouseEntryBox->refresh()->state, InboundOrderBox::STATE_CHECKED);
    }
}
