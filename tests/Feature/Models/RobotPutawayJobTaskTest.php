<?php

namespace Tests\Feature\Models;

use App\Commodity;
use App\WarehouseEntry;
use App\WarehouseEntryBox;
use Tests\FeatureTestCase;
use App\WarehouseEntryBoxItem;
use App\Models\RobotPutawayJob;
use App\WarehouseEntriesStocktake;
use Database\Seeders\TestingSeeder;
use App\Models\RobotPutawayJobTask;
use Illuminate\Support\Facades\Queue;
use App\WarehouseEntriesStocktakeItem;
use Illuminate\Queue\CallQueuedClosure;

class RobotPutawayJobTaskTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }
    /**
     * 测试更新上架任务成功
     * @group Robots
     */
    public function testUpdatePutawayJobTaskSuccess()
    {
        $task = factory(RobotPutawayJobTask::class)->create();
        $task->updateTask();
        $this->expectNotToPerformAssertions();
    }
    /**
     * 测试更新清点上架商品数量成功
     * @group Robots
     */
    public function testSetStockTakePutItemCountSuccess()
    {
        $commodity = factory(Commodity::class)->create([
            'user_id' => 80000
        ]);
        $entry = factory(WarehouseEntry::class)->create([
            'user_id' => $commodity->user_id,
            'warehouse_id' => 1,
            'container_standard' => '20GP',
        ]);
        $entryBox = factory(WarehouseEntryBox::class)->create([
            'entry_id' => $entry->id,
        ]);
        $entryBoxItem = factory(WarehouseEntryBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $entryBox->id,
            'count' => 10,
        ]);
        $stocktake = factory(WarehouseEntriesStocktake::class)->create([
            'is_robot_job' => true,
            'source_id' => $entry->id,
            'user_id' => $commodity->user_id,
        ]);
        $stocktakeItem = factory(WarehouseEntriesStocktakeItem::class)->create([
            'stocktake_id' => $stocktake->id,
            'commodity_id' => $commodity->id,
            'warehouse_id' => $entry->warehouse_id,
            'count' => $entryBoxItem->count,
            'unqualified_count' => 0,
            'put_item_count' => 1,
            'entry_max_count' => $entryBoxItem->count,
        ]);
        $job = factory(RobotPutawayJob::class)->create([
            'warehouse_id' => $entry->warehouse_id,
            'stocktake_id' => $stocktake->id,
        ]);
        $task = factory(RobotPutawayJobTask::class)->create([
            'job_id' => $job->id,
            'commodity_id' => $commodity->id,
            'warehouse_id' => $entry->warehouse_id,
            'user_id' => $commodity->user_id,
            'orderable_id' => $entry->id,
            'orderable_type' => WarehouseEntry::class,
            'order_sn' => $entry->entryId,
            'exec_qty' => 1,
        ]);
        $task->setStockTakePutItemCount(1);
        $this->assertEquals(1, $stocktakeItem->refresh()->put_item_count);
    }
    /**
     * 测试更新清点上架商品数量失败
     * @group Robots
     */
    public function testSetStockTakePutItemCountFail()
    {
        Queue::fake();
        $task = factory(RobotPutawayJobTask::class)->create();
        $task->setStockTakePutItemCount(1);
        // 未找到清点商品发送飞书
        Queue::assertPushed(CallQueuedClosure::class);
    }
}
