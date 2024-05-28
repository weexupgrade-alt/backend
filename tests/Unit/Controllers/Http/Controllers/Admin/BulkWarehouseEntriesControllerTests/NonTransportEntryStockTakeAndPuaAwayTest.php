<?php

namespace Tests\Unit\Controllers\Http\Controllers\Admin\BulkWarehouseEntriesControllerTests;

use App\BulkCommodity;
use App\BulkWarehouseEntry;
use App\BulkWarehouseEntryBox;
use App\BulkWarehouseEntryBoxItem;
use App\BulkWarehouseStorage;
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
 * 大宗非转运头程：清点 和 上架 测试
 * todo: 需要实现 tests/Unit/Controllers/Http/Controllers/Admin/BulkWarehouseEntriesControllerTests/PutAwayTest.php 的测试用例
 * todo: 需要实现： tests/Feature/Http/Controllers/Admin/BulkWarehouseEntriesControllerTest.php doPutAway 的测试用例
 * todo: 需要实现： tests/Feature/Admin/BulkWarehouseEntriesControllerTest.php 的测试用例
 */
class NonTransportEntryStockTakeAndPuaAwayTest extends FeatureTestCase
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
    }


    /**
     * 非转运头程： 清点 和 上架
     */
    public function testStockTakeAndPutaway()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $warehouseEntry = factory(BulkWarehouseEntry::class)->create([
            'user_id' => $bulkCommodity->user_id,
            'warehouse_id' => 1,
            'entryId' => $this->faker->word(),
            'is_transport' => false,
            'is_truck' => false,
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
            'source_type' => WarehouseEntriesStocktake::SOURCE_TYPE_BULK_ENTRIES_NON_TRANSPORT,
            'is_transport' => false,
            'container_standard' => "40GP",
            'has_live_unloading_charge' => false,
        ];
        $response = $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), $stockBody);
        if (!$response->isOk()){
            $response->dd();
        }

        $warehouseEntryBox->refresh();

        // 同时有创建了清点记录
        $stock = WarehouseEntriesStocktake::query()->where('source_id', $warehouseEntry->id)
            ->where('source', WarehouseEntriesStocktake::SOURCE_TYPE_BULK_ENTRIES_NON_TRANSPORT)
            ->where('is_transport', false)
            ->first();
        $this->assertNotNull($stock);

        // 有记录了轻点的明细
        $stockItems = $stock->items;
        $this->assertNotNull($stockItems);

        // 对清点进行上架
        $bulkWarehouseStorage = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => $warehouseEntry->warehouse_id,
            'type' => BulkWarehouseStorage::TYPE_BOX,
            'user_id' => null,
            'source' => null,
        ]);

        $this->adminSignIn()->post(route('admin.bulk-warehouse-entries.do-put-away'), [
            'id' => $stock->id,
            'isTransport' => false,
        ])->assertOk();

        // 看各种数量是否正确：
        $this->assertEquals($item->refresh()->mounted_count, 100);
        $this->assertEquals($warehouseEntry->refresh()->item_mounted_count, 100);
        $this->assertEquals($bulkWarehouseStorage->refresh()->user_id, $warehouseEntry->user_id);
    }
}
