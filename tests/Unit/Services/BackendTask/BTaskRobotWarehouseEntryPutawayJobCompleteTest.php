<?php

namespace Tests\Services\BackendTask;

use App\Warehouse;
use App\Commodity;
use App\AdminUser;
use App\WarehouseEntry;
use App\Models\RobotTote;
use Tests\FeatureTestCase;
use App\WarehousesStorage;
use App\WarehouseEntryBox;
use App\Models\RobotToteBin;
use App\WarehouseEntryBoxItem;
use App\Models\RobotPutawayJob;
use App\WarehouseEntriesStocktake;
use App\Models\RobotPutawayJobTask;
use App\WarehousesStorageCommodity;
use Database\Seeders\TestingSeeder;
use App\WarehouseEntriesStocktakeItem;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use App\Services\BackendTask\BTaskRobotWarehouseEntryPutawayJobComplete;

class BTaskRobotWarehouseEntryPutawayJobCompleteTest extends FeatureTestCase
{
    use DatabaseTransactions;

    public function testvalidTargetsQuery()
    {
        $query = RobotPutawayJob::query();
        $result = BTaskRobotWarehouseEntryPutawayJobComplete::validTargetsQuery($query);
        $this->assertEquals('', $result);
    }

    public function testDoJobFail()
    {
        $targetId = 0;
        $target = null;
        $btask = new FakeRobotWarehouseEntryPutawayJobComplete();
        $this->expectExceptionMessage('未找到任务:' . $targetId);
        $btask->doJobTest($targetId, $target);
    }
    public function testDoJobSuccess()
    {
        $this->mockUserPanel([]);
        $this->seed(TestingSeeder::class);
        $userId = 80000;
        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId
        ]);
        $entry = factory(WarehouseEntry::class)->create([
            'user_id' => $userId,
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
            'user_id' => $userId,
        ]);
        factory(WarehouseEntriesStocktakeItem::class)->create([
            'stocktake_id' => $stocktake->id,
            'commodity_id' => $commodity->id,
            'warehouse_id' => $entry->warehouse_id,
            'count' => $entryBoxItem->count,
            'unqualified_count' => 0,
            'put_item_count' => $entryBoxItem->count,
            'entry_max_count' => $entryBoxItem->count,
        ]);

        // 构建储位信息
        $storage = factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $entry->warehouse_id,
            'storage_area' => Warehouse::AREA_RACK,
            'release_at' => null,
        ]);
        $storageCommodity = factory(WarehousesStorageCommodity::class)->create([
            'count' => 10,
            'mounted_count' => 10,
            'user_id' => $commodity->user_id,
            'commodity_id' => $commodity->id,
            'container_id' => $storage->container_id,
            'warehouse_id' => $storage->warehouse_id,
            'storage_area' => $storage->storage_area,
            'released_at' => null,
        ]);
        // 构建料箱
        $bin = factory(RobotToteBin::class)->create([
            'warehouse_id' => $entry->warehouse_id,
        ]);
        // 构建机器人上架任务
        $job = factory(RobotPutawayJob::class)->create([
            'tote_id' => $bin->tote->id,
            'warehouse_id' => $entry->warehouse_id,
            'stocktake_id' => $stocktake->id,
        ]);
        $task = factory(RobotPutawayJobTask::class)->create([
            'job_id' => $job->id,
            'commodity_id' => $commodity->id,
            'warehouse_id' => $entry->warehouse_id,
            'container_id' => $storage->container_id,
            'storage_area' => $storage->storage_area,
            'user_id' => $userId,
            'orderable_id' => $entry->id,
            'orderable_type' => WarehouseEntry::class,
            'order_sn' => $entry->entryId,
            'exec_qty' => $entryBoxItem->count,
        ]);

        // 可重复上架，但不扣费
        $entry->state = WarehouseEntry::STATE_ON_SHELVES;
        $entry->save();
        // Stocktake 待上架状态
        $stocktake->status = WarehouseEntriesStocktake::STATUS_WAIT_PUT;
        $stocktake->save();
        // Job 和 Task 处理中状态
        $job->state = RobotPutawayJob::STATE_PROCESSING;
        $job->save();
        $task->state = RobotPutawayJobTask::STATE_COMPLETED;
        $task->save();
        // 占用料箱
        RobotTote::occupy($job->tote->id, $entry->warehouse_id);
        // 上架前已有数量
        $this->assertEquals($storageCommodity->count, $commodity->totalCountByWarehouse($entry->warehouse_id));
        $this->assertEquals(true, $job->tote->refresh()->occupied);
        // 上架完成后
        $user = AdminUser::find(1);
        $targetId = $job->id;
        $target = null;
        $btask = BTaskRobotWarehouseEntryPutawayJobComplete::makeNew([$targetId], $user);
        $res = $this->invokePrivateMethod($btask, 'doJob', [$targetId, &$target]);
        $this->assertEquals(1, $res);
        $this->assertEquals(RobotPutawayJob::STATE_COMPLETED, $job->refresh()->currentState());
        $this->assertEquals(RobotPutawayJobTask::STATE_COMPLETED, $task->refresh()->currentState());
        $this->assertEquals(WarehouseEntriesStocktake::STATUS_FINISHED, $stocktake->refresh()->currentState());
        $this->assertEquals(false, $job->tote->refresh()->occupied);
        // 上架后总数量
        $exepctCount = $storageCommodity->count + $entryBoxItem->count;
        $this->assertEquals($exepctCount, $commodity->totalCountByWarehouse($entry->warehouse_id));
    }
}
// @codingStandardsIgnoreStart
class FakeRobotWarehouseEntryPutawayJobComplete extends BTaskRobotWarehouseEntryPutawayJobComplete
{
    public function __construct()
    {
        parent::__construct([]);
    }
    public function doJobTest($targetId, $target)
    {
        return parent::doJob($targetId, $target);
    }
}
// @codingStandardsIgnoreEnd
