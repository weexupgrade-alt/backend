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
 * 大宗转运：清点 和 上架 测试
 * todo: 需要实现 tests/Unit/Controllers/Http/Controllers/Admin/BulkWarehouseEntriesControllerTests/PutAwayTest.php 的测试用例
 * todo: 需要实现： tests/Feature/Http/Controllers/Admin/BulkWarehouseEntriesControllerTest.php doPutAway 的测试用例
 */
class TransportEntryStockTakeAndPuaAwayTest extends FeatureTestCase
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
     * 清点时：需要录入箱子的尺寸和重量
     */
    public function testNeedBoxWightAndLengthWhileStockTake()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $warehouseEntry = factory(BulkWarehouseEntry::class)->create([
            'user_id' => $bulkCommodity->user_id,
            'warehouse_id' => 1,
            'entryId' => $this->faker->word(),
            'is_transport' => true,
        ]);
        $warehouseEntryBox = factory(BulkWarehouseEntryBox::class)->create([
            'entry_id' => $warehouseEntry->id,
            'state' => BulkWarehouseEntryBox::STATE_WAIT,
        ]);
        $stockBody = [
            'boxes' => [[
                'id' => $warehouseEntryBox->id,
            ]],
            'source_id' => $warehouseEntry->id,
            'source_type' => WarehouseEntriesStocktake::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT,
            'is_transport' => true,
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
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $warehouseEntry = factory(BulkWarehouseEntry::class)->create([
            'user_id' => $bulkCommodity->user_id,
            'warehouse_id' => 1,
            'entryId' => $this->faker->word(),
            'is_transport' => true,
        ]);
        $warehouseEntryBox = factory(BulkWarehouseEntryBox::class)->create([
            'entry_id' => $warehouseEntry->id,
            'state' => BulkWarehouseEntryBox::STATE_WAIT,
        ]);
        factory(BulkWarehouseEntryBoxItem::class)->create([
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
            'source_type' => WarehouseEntriesStocktake::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT,
            'is_transport' => true,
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
     * 只有第一次清点，才能修改是否卡车属性
     */
    public function testCanOnlyEditIsTruckWhenFirstStockTake()
    {
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'user_id' => $this->user->id,
        ]);
        $warehouseEntry = factory(BulkWarehouseEntry::class)->create([
            'user_id' => $bulkCommodity->user_id,
            'warehouse_id' => 1,
            'entryId' => $this->faker->word(),
            'is_transport' => true,
            'is_truck' => false,
        ]);
        $warehouseEntryBox = factory(BulkWarehouseEntryBox::class,2)->create([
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
        factory(BulkWarehouseEntryBoxItem::class)->create([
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
            'source_type' => WarehouseEntriesStocktake::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT,
            'is_transport' => true,
            'container_standard' => "40GP",
            'has_live_unloading_charge' => false,
            "is_truck" => true
        ];
        $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), $stockBody)->assertOk();

        // 此时头程的卡车属性应该被修改了
        $this->assertEquals($warehouseEntry->refresh()->is_truck, true);

        // 清点第二个，再次修改卡车属性，应该报错
        $stockBody["is_truck"] = false;
        $stockBody["boxes"][0]['id'] = $warehouseEntryBox->last()->id;
        $response = $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), $stockBody);
        $response->assertStatus(422);
        $this->assertStringContainsString("只有第一次清点，才能修改卡车属性", $response->json('message'));

    }

    /**
     * 测试：一个完整的 清点 和 上架流程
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
            'is_transport' => true,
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
            'boxes' => [[
                'id' => $warehouseEntryBox->id,
                'weight' => 10,
                'length' => 10,
                'width' => 10,
                'height' => 10,
            ]],
            'source_id' => $warehouseEntry->id,
            'source_type' => WarehouseEntriesStocktake::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT,
            'is_transport' => true,
            'container_standard' => "40GP",
            'has_live_unloading_charge' => false,
        ];
        $this->adminSignIn()->post(route('admin.warehouse-storage.stock-take'), $stockBody)->assertOk();

        $warehouseEntryBox->refresh();

        // 断言标记箱子被标记为了清点, 并且记录了长宽高重量
        $this->assertEquals(BulkWarehouseEntryBox::STATE_STOCKTAKE, $warehouseEntryBox->state);
        $this->assertEquals(10, $warehouseEntryBox->length);
        $this->assertEquals(10, $warehouseEntryBox->width);
        $this->assertEquals(10, $warehouseEntryBox->height);
        $this->assertEquals(10, $warehouseEntryBox->weight);

        // 同时有创建了清点记录
        $stock = WarehouseEntriesStocktake::query()->where('source_id', $warehouseEntry->id)
            ->where('source', WarehouseEntriesStocktake::SOURCE_TYPE_BULK_ENTRIES_TRANSPORT)
            ->where('is_transport', true)
            ->first();
        $this->assertNotNull($stock);

        // 有记录了清点的箱子明细
        $stockBox = $stock->boxes()->where('box_id', $warehouseEntryBox->id)->first();
        $this->assertNotNull($stockBox);

        // 对清点进行上架
        $bulkWarehouseStorage = factory(BulkWarehouseStorage::class)->create([
            'warehouse_id' => $warehouseEntry->warehouse_id,
            'type' => BulkWarehouseStorage::TYPE_TRANSPORT_BOX,
            'user_id' => null,
            'source' => null,
        ]);
        $response = $this->adminSignIn()->post(route('admin.bulk-warehouse-entries.do-put-away'), [
            'id' => $stock->id,
            'isTransport' => true,
        ]);
        $response->assertOk();
        // 看各种数量是否正确：
        $this->assertEquals($item->refresh()->mounted_count, 2);
        $this->assertEquals($warehouseEntry->refresh()->item_mounted_count, 2);
        $this->assertEquals($bulkWarehouseStorage->refresh()->user_id, $warehouseEntry->user_id);

    }
}
