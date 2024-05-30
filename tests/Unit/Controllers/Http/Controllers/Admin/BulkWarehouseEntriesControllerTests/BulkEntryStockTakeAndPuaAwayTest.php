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
 * 大宗头程 清点和上架 通用测试
 * 也就是：不区分 转运 和 非转运的 测试用例，在这里来测试
 */
class BulkEntryStockTakeAndPuaAwayTest extends FeatureTestCase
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
     * 只有清点之前，才能修改转运属性
     */
    public function testCanChangeTransportBeforeStockTake()
    {
        $warehouseEntry = factory(BulkWarehouseEntry::class)->create([
            'user_id' => $this->user->id,
            'warehouse_id' => 1,
            'entryId' => $this->faker->word(),
            'is_transport' => false,
            'is_truck' => false,
        ]);

        // 未清点时，可以修改转运属性
        $this->adminSignIn()->patch(route('admin.bulk-warehouse-entries.update', [
            'bulk_warehouse_entry' => $warehouseEntry->id,
        ]), [
            'data' => [
                'is_transport' => true,
            ]
        ])->assertStatus(200);
        $this->assertEquals($warehouseEntry->refresh()->is_transport, true);

        // 如果已有清点，则不能修改
        $stockTake = factory(WarehouseEntriesStocktake::class)->create([
           'source' => WarehouseEntriesStocktake::SOURCE_TYPE_BULK_ENTRIES_NON_TRANSPORT,
           'source_id' => $warehouseEntry->id,
           'status' => WarehouseEntriesStocktake::STATUS_PRINTED,
        ]);
        $response = $this->adminSignIn()->patch(route('admin.bulk-warehouse-entries.update', [
            'bulk_warehouse_entry' => $warehouseEntry->id,
        ]), [
            'data' => [
                'is_transport' => false,
            ]
        ]);
        $response->assertStatus(422);
        $this->assertStringContainsString("当前头程已经开始清点，不可修改转运属性", $response->json('message'));
    }
}
