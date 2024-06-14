<?php

namespace Tests\Unit\Controllers\Http\Controllers\Admin\ReturnPlanEntriesControllerTest;

use App\BulkCommodity;
use App\BulkWarehouseInventoryLog;
use App\BulkWarehouseStorage;
use App\InventoryLog;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryBox;
use App\ReturnPlanEntryError;
use App\User;
use App\WarehouseEntriesStocktake;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\FeatureTestCase;
use Tests\Traits\SignIn;

/**
 * 大宗退仓：清点 和 上架 测试
 */
class ReturnPlanStockTakeAndPutAwayTest extends FeatureTestCase
{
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
     * 箱子不能重复清点
     */
    public function testCouldNotReStockTack()
    {
        $bulk = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $returnPlan = factory(ReturnPlanEntry::class)->create([
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
        ]);
        $tracking = (string)time();
        $box = factory(ReturnPlanEntryBox::class)->create([
            'entry_id' => $returnPlan->id,
            'trackingNumber' => $tracking,
        ]);
        $box->state = ReturnPlanEntryBox::STATE_STOCKTAKE;
        $box->save();
        $box->items()->create([
            'commodity_id' => $bulk->id,
            'count' => 10,
        ]);
        $response = $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), [
            'source_type' => WarehouseEntriesStocktake::SOURCE_TYPE_RETURN_PLAN,
            'tracking' => $box->trackingNumber,
            'commodities' => [
                [
                    'id' => $bulk->id,
                    'count' => 10,
                    'unqualified_count' => 2,
                    'length' => 1,
                    'width' => 2,
                    'height' => 3,
                    'weight' => 4,
                ],
            ],
            "unExistBarcodes" => [
                [
                    "barcode" => "unExistBarcode",
                    "count" => 1,
                ]
            ],
        ]);
        $response->assertStatus(422);
        $this->assertEquals($response->json('message'), '该tracking对应的箱子已经被清点过了，不能重复清点');
    }


    /**
     * 不能重复上架
     */
    public function testCouldNotRePutAway()
    {
        $stockTake = factory(WarehouseEntriesStocktake::class)->create([
            'source' => WarehouseEntriesStocktake::SOURCE_TYPE_RETURN_PLAN,
            'source_id' => 1,
        ]);
        $stockTake->runEvent('finished');
        $response = $this->adminSignIn()->patchJson(route('admin.return-plan-entries.warehouse'), [
            'id' => $stockTake->id,
        ]);
        $response->assertStatus(422);
        $this->assertEquals('该清点记录不是等待上架状态', $response->json('message'));
    }

    /**
     * 测试清点- 用户未自建计划
     */
    /*public function testStockTakeWithoutCreateAndPutAway()
    {
        $bulk = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $tracking = (string)time();
        $response = $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), [
            'source_type' => WarehouseEntriesStocktake::SOURCE_TYPE_RETURN_PLAN,
            'tracking' => $tracking,
            'commodities' => [
                [
                    'id' => $bulk->id,
                    'count' => 10,
                    'unqualified_count' => 2,
                    'length' => 1,
                    'width' => 2,
                    'height' => 3,
                    'weight' => 4,
                ],
            ],
            "unExistBarcodes" => [
                [
                    "barcode" => "unExistBarcode",
                    "count" => 1,
                ]
            ],
        ]);
        $response->assertOk();
        $stockId = $response->json('data.id');
        $stocktake = WarehouseEntriesStocktake::where([
            'id' => $stockId,
            'source' => WarehouseEntriesStocktake::SOURCE_TYPE_RETURN_PLAN,
        ])->first();
        $this->assertTrue($stocktake->exists());

        // 应当创建了 退仓计划 箱子 以及 box_item
        $returnPlan = ReturnPlanEntry::where('id', $stocktake->source_id)->first();
        $this->assertTrue($returnPlan->exists());
        $this->assertEquals($returnPlan->boxes->count(), 1);
        $this->assertEquals($returnPlan->boxes->first()->items->count(), 1);
        $item = $returnPlan->boxes->first()->items->first();
        $this->assertEquals($item->commodity_id, $bulk->id);
        $this->assertEquals($item->count, 10);

        // 断言记录了 异常货物
        $this->assertTrue(ReturnPlanEntryError::where([
            'tracking' => $tracking,
            'barcode' => 'unExistBarcode',
            'count' => 1,
        ])->exists());

        $this->getStockList($tracking, $stockId);
        $this->putAway($stockId, $returnPlan, $returnPlan->boxes->first(), $bulk);
    }*/


    /**
     * 测试清点- 用户已自建计划
     */
    /*public function testStockTakeWithUserCreatedAndPutAway()
    {
        $bulk = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $returnPlan = factory(ReturnPlanEntry::class)->create([
            'warehouse_id' => 1,
            'user_id' => $this->user->id,
        ]);
        $tracking = (string)time();
        $box = factory(ReturnPlanEntryBox::class)->create([
            'entry_id' => $returnPlan->id,
            'trackingNumber' => $tracking,
        ]);
        $box->items()->create([
            'commodity_id' => $bulk->id,
            'count' => 10,
        ]);
        $data = [
            'source_type' => WarehouseEntriesStocktake::SOURCE_TYPE_RETURN_PLAN,
            'tracking' => $box->trackingNumber,
            'commodities' => [
                [
                    'id' => $bulk->id,
                    'count' => 10,
                    'unqualified_count' => 2,
                    'length' => 1,
                    'width' => 2,
                    'height' => 3,
                    'weight' => 4,
                ],
            ],
            "unExistBarcodes" => [
                [
                    "barcode" => "unExistBarcode",
                    "count" => 1,
                ]
            ],
        ];

        // 先测试，如果清点一个不存在该箱子的商品，会抛出异常
        $data['commodities'][0]['id'] = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ])->id;
        $response = $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), $data);
        $response->assertStatus(422);
        $this->assertStringContainsString('该商品不在用户创建的退仓计划中', $response->json('message'));

        // 正常清点
        $data['commodities'][0]['id'] = $bulk->id;
        $response = $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), $data);
        $response->assertOk();
        $stockId = $response->json('data.id');
        $stocktake = WarehouseEntriesStocktake::where([
            'id' => $stockId,
            'source' => WarehouseEntriesStocktake::SOURCE_TYPE_RETURN_PLAN,
        ])->first();
        $this->assertTrue($stocktake->exists());
        $this->assertEquals($box->refresh()->state, ReturnPlanEntryBox::STATE_STOCKTAKE);

        // 断言记录了 异常货物
        $this->assertTrue(ReturnPlanEntryError::where([
            'tracking' => $box->trackingNumber,
            'barcode' => 'unExistBarcode',
            'count' => 1,
        ])->exists());

        $this->getStockList($tracking, $stockId);
        $this->putAway($stockId, $returnPlan, $box, $bulk);
    }*/


    public function getStockList($tracking, $stockId)
    {
        // 查询下清点单数据
        $url = route('admin.warehouse-storage.get-stock-take');
        $requestData = [
            'tracking' => $tracking,
            'source_type' => WarehouseEntriesStocktake::SOURCE_TYPE_RETURN_PLAN,
        ];
        $response = $this->adminSignIn()->get($url . '?' . http_build_query($requestData));
        $response->assertOk();
        $response->assertSee($stockId);

        // 传一个不存在的 tracking， 应当查不到
        $requestData = [
            'tracking' => 'unexist_tracking',
            'source_type' => WarehouseEntriesStocktake::SOURCE_TYPE_RETURN_PLAN,
        ];
        $this->adminSignIn()->get($url . '?' . http_build_query($requestData))->assertStatus(422);
    }

    /**
     * 测试：清点后上架
     */
    /*public function putAway($stockId, $returnPlan, $box, $bulk)
    {
        $isTruck = $this->faker->boolean;
        // 先初始化储位
        $storage = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => $isTruck ? BulkWarehouseStorage::TYPE_TRUCK : BulkWarehouseStorage::TYPE_BOX,
            'user_id' => null,
            'source' => null,
        ]);

        $response = $this->adminSignIn()->patchJson(route('admin.return-plan-entries.warehouse'), [
            'id' => $stockId,
            'isTruck' => $isTruck,
            'isInboundFirst' => true,
        ]);
        $response->assertOk();

        // 退仓计划 和 box 状态应该都是已上架 checked
        $this->assertEquals($returnPlan->refresh()->state, ReturnPlanEntry::STATE_CHECKED);
        $this->assertEquals($box->refresh()->state, ReturnPlanEntryBox::STATE_CHECKED);
        $this->assertEquals($storage->refresh()->source, BulkWarehouseStorage::SOURCE_RETURN_PLAN_ENTRY);

        // 库存增加了
        $this->assertEquals(10, $bulk->totalCountByWarehouse(1));

        // 储位.箱子 的 tracking_no 应该是清点的 tracking_no，这样异常货物认领，才能找到对应的箱子
        $this->assertEquals($storage->storageBoxes->first()->tracking_no, $box->trackingNumber);
        $stock = WarehouseEntriesStocktake::find($stockId);
        $this->assertEquals($stock->status, WarehouseEntriesStocktake::STATUS_FINISHED);

        // 断言有出入库日志
        $log = BulkWarehouseInventoryLog::query()
            ->where('commodity_id', $bulk->id)
            ->latest()
            ->first();
        $this->assertEquals(InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY, $log->change_method);
        $this->assertEquals(InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE, $log->event);
        $this->assertEquals(10, $log->add_quantity);
        $this->assertEquals(0, $log->before_quantity);
        $this->assertEquals(10, $log->after_quantity);

        // 断言有记录到费用
        $priceTable = $box->refresh()->price_table;
        $this->assertEquals($priceTable['sum'], 5); //上架1个产品，数量10个，清点费为 3.0 ; 优先入库费为：2
    }*/

    /**
     * 测试异常货物认领
     */
    /*public function testReturnPlanErrorChangeBarcode()
    {
        $error = factory(ReturnPlanEntryError::class)->create([
            'tracking' => 'testTracking',
            'barcode' => 'testBarcode',
            'count' => 1,
            'user_id' => $this->user->id,
        ]);

        $storage = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'type' => BulkWarehouseStorage::TYPE_BOX,
            'user_id' => null,
            'source' => null,
        ]);
        $storage->storageBoxes()->create([
            'tracking_no' => 'testTracking',
        ]);

        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);

        $this->signIn($this->user)->patch(route('return-plan.errors.update', [
            'error' => $error->id,
        ]), [
            'action' => 'change-barcode',
            'new_barcode' => $bulkCommodity->barCode
        ])->assertOk();

        // 认领成功，库存增加
        $this->assertEquals($bulkCommodity->totalCountByWarehouse(1), 1);
    }*/
}
