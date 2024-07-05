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
            'state' => ReturnPlanEntry::STATE_CONFIRMED,
        ]);
        $returnPlan->state = ReturnPlanEntry::STATE_CONFIRMED;
        $returnPlan->save();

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
}
