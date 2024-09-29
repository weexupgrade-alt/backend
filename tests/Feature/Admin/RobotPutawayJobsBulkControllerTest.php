<?php

namespace Tests\Feature\Admin;

use App\BulkCommodity;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkWarehouseEntry;
use App\BulkWarehouseEntryBox;
use App\BulkWarehouseEntryBoxItem;
use App\BulkWarehouseStorage;
use App\Models\RobotPutawayJob;
use App\Models\RobotPutawayJobTask;
use App\Models\RobotTote;
use App\Models\RobotToteBin;
use App\Warehouse;
use App\WarehouseEntriesStocktake;
use App\WarehouseEntriesStocktakeItem;
use App\WarehousesStorageCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

class RobotPutawayJobsBulkControllerTest extends FeatureTestCase
{
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }
    /**
     * 废弃
     * 搜索机器人头程单时获取是否可以使用机器人
     * @group Robots
     */
    // public function testRobotWarehouseEntrySearchSuccess()
    // {
    //     $userId = 80000;
    //     $bulkCommodity = factory(BulkCommodity::class)->create([
    //         'user_id' => $userId
    //     ]);
    //     $bulkCommodity2 = factory(BulkCommodity::class)->create([
    //         'user_id' => $userId
    //     ]);
    //     $entry = factory(BulkWarehouseEntry::class)->create();
    //     $entry->state = BulkWarehouseEntry::STATE_ON_SHELVES;
    //     $entry->save();
    //     $box = factory(BulkWarehouseEntryBox::class)->create([
    //         'entry_id' => $entry->id,
    //     ]);
    //     factory(BulkWarehouseEntryBoxItem::class)->create([
    //         'box_id' => $box->id,
    //         'count' => 40,
    //         'commodity_id' => $bulkCommodity->id
    //     ]);
    //     $box2 = factory(BulkWarehouseEntryBox::class)->create([
    //         'entry_id' => $entry->id,
    //     ]);
    //     factory(BulkWarehouseEntryBoxItem::class)->create([
    //         'box_id' => $box2->id,
    //         'count' => 40,
    //         'commodity_id' => $bulkCommodity2->id
    //     ]);
    //     // 构建储位信息, box 有上架信息， box2 没有
    //     $storage = factory(BulkWarehouseStorage::class)->create([
    //         'commodity_id' => $bulkCommodity->id,
    //         'warehouse_id' => $entry->warehouse_id,
    //         'storage_area' => Warehouse::AREA_RACK,
    //         'maxcount' => 100,
    //         'release_at' => null,
    //     ]);
    //     $bulkBox = factory(BulkStorageBox::class)->create([
    //         'container_id' => $storage->id,
    //     ]);
    //     factory(BulkStorageBoxItem::class)->create([
    //         'commodity_id' => $bulkCommodity->id,
    //         'box_id' => $bulkBox->id,
    //         'warehouse_id' => $storage->warehouse_id,
    //         'storage_area' => $storage->storage_area,
    //         'container_id' => $storage->container_id,
    //         'mounted_count' => 10,
    //     ]);

    //     $this->adminSignIn()->getJson(
    //         route(
    //             "admin.robot.robot-bulk-warehouse-entry-search",
    //             ['id' => $entry->entryId]
    //         )
    //     )->assertStatus(200)
    //     ->assertSee('warehouseStorage')
    //     ->assertJsonFragment(['canUseRobot' => true])
    //     ->assertJsonMissing(['canUseRobot' => false]);
    // }
    /**
     * 废弃
     * 创建机器人上架清点任务 - 成功
     * @group Robots
     */
    // public function testMakeRobotPutawayJobSuccess()
    // {
    //     $userId = 80000;
    //     $bulkCommodity = factory(BulkCommodity::class)->create([
    //         'user_id' => $userId
    //     ]);
    //     // 已上架数据
    //     $onShelfEntry = factory(BulkWarehouseEntry::class)->create([
    //         'warehouse_id' => 1,
    //         'is_transport' => false
    //     ]);
    //     $onShelfEntryBox = factory(BulkWarehouseEntryBox::class)->create([
    //         'entry_id' => $onShelfEntry->id,
    //     ]);
    //     factory(BulkWarehouseEntryBoxItem::class)->create([
    //         'box_id' => $onShelfEntryBox->id,
    //         'count' => 40,
    //         'commodity_id' => $bulkCommodity->id
    //     ]);
    //     $onShelfEntry->changeState(BulkWarehouseEntry::STATE_ON_SHELVES);
    //     // 已上架数据结束
    //     $entry = factory(BulkWarehouseEntry::class)->create([
    //         'user_id' => $userId,
    //         'warehouse_id' => 1,
    //         'container_standard' => '20GP'
    //     ]);
    //     $entryBox = factory(BulkWarehouseEntryBox::class)->create([
    //         'entry_id' => $entry->id,
    //     ]);
    //     $entryBoxItem = factory(BulkWarehouseEntryBoxItem::class)->create([
    //         'commodity_id' => $bulkCommodity->id,
    //         'box_id' => $entryBox->id,
    //         'count' => 80,
    //         'unqualified_count' => 0
    //     ]);
    //     $bin = factory(RobotToteBin::class)->create();
    //     $bin2 = factory(RobotToteBin::class)->create();
    //     $tote = factory(RobotTote::class)->create();

    //     // 构建储位信息(非转运)
    //     $storage = factory(BulkWarehouseStorage::class)->create([
    //         'is_transport' => false,
    //         'commodity_id' => $bulkCommodity->id,
    //         'warehouse_id' => $entry->warehouse_id,
    //         'storage_area' => Warehouse::AREA_RACK,
    //         'maxcount' => 100,
    //         'release_at' => null,
    //     ]);
    //     $bulkBox = factory(BulkStorageBox::class)->create([
    //         'container_id' => $storage->id,
    //     ]);
    //     factory(BulkStorageBoxItem::class)->create([
    //         'commodity_id' => $bulkCommodity->id,
    //         'box_id' => $bulkBox->id,
    //         'warehouse_id' => $storage->warehouse_id,
    //         'storage_area' => $storage->storage_area,
    //         'container_id' => $storage->container_id,
    //         'mounted_count' => 10,
    //     ]);
    //     $unQualifiedCount = $this->faker->numberBetween(1, $entryBoxItem->count);

    //     $this->adminSignIn()->postJson(
    //         route("admin.robot.robot-warehouse-entry-stocktake"),
    //         [
    //             'source_id' => $entry->id,
    //             'source_type' => WarehouseEntriesStocktake::SOURCE_TYPE_BULK_ENTRIES_NON_TRANSPORT,
    //             'container_standard' => $entry->container_standard,
    //             'has_live_unloading_charge' => $entry->has_live_unloading_charge,
    //             'commodities' => [
    //                 // 分两次清点同一商品，放在不同料箱
    //                 [
    //                     'id' => $bulkCommodity->id,
    //                     'bin_id' => $bin->id,
    //                     'count' => $entryBoxItem->count / 2,
    //                     'unqualified_count' => 0,
    //                 ],
    //                 // 分两次清点同一商品，清点数量为头程总数量的一半
    //                 [
    //                     'id' => $bulkCommodity->id,
    //                     'bin_id' => $bin2->id,
    //                     'count' => $entryBoxItem->count / 2,
    //                     'unqualified_count' => $unQualifiedCount,
    //                 ],
    //             ],
    //             'tote_id' => $tote->id,
    //         ]
    //     )->assertStatus(200);

    //     // 相同产品放在不同料箱，创建两个机器人 task
    //     $this->assertEquals(1, RobotPutawayJob::count());
    //     $this->assertEquals(2, RobotPutawayJobTask::count());
    //     // 相同产品放在不同料箱
    //     $this->assertEquals(1, WarehouseEntriesStocktake::count());
    //     $this->assertEquals(2, WarehouseEntriesStocktakeItem::count());
    //     // 不合格数量
    //     $this->assertEquals($unQualifiedCount, $entryBoxItem->refresh()->unqualified_count);
    // }
}
