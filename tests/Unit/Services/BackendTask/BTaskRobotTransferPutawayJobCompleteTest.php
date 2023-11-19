<?php

namespace Tests\Services\BackendTask;

use Carbon\Carbon;
use App\Warehouse;
use App\Commodity;
use App\AdminUser;
use App\OrderItem;
use App\OutboundOrder;
use App\Models\RobotTote;
use Tests\FeatureTestCase;
use App\WarehousesStorage;
use App\Models\RobotToteBin;
use App\Models\RobotPutawayJob;
use App\WarehouseEntriesStocktake;
use App\Models\RobotPutawayJobTask;
use App\WarehousesStorageCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Support\Facades\Queue;
use App\WarehouseEntriesStocktakeItem;
use App\Models\WarehouseStorageRobotTask;
use App\Jobs\Inventory\AvaiInventoryIncreaseJob;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use App\Services\BackendTask\BTaskRobotTransferPutawayJobComplete;

class BTaskRobotTransferPutawayJobCompleteTest extends FeatureTestCase
{
    use DatabaseTransactions;

    public function testvalidTargetsQuery()
    {
        $query = RobotPutawayJob::query();
        $result = BTaskRobotTransferPutawayJobComplete::validTargetsQuery($query);
        $this->assertEquals('', $result);
    }

    public function testDoJobFail()
    {
        $targetId = 0;
        $target = null;
        $btask = new FakeRobotTransferPutawayJobComplete();
        $this->expectExceptionMessage('未找到任务:' . $targetId);
        $btask->doJobTest($targetId, $target);
    }
    public function testDoJobSuccess()
    {
        Queue::fake();
        $this->mockUserPanel([]);
        $this->seed(TestingSeeder::class);
        $userId = 80000;
        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId
        ]);
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $commodity->user_id,
            'warehouse_id' => 1
        ]);
        $orderItem = factory(OrderItem::class)->create([
            'orderable_id' => $order->id,
            'commodity_id' => $commodity->id,
            'count' => 10
        ]);
        // 构建储位信息
        // 流通区储位 只剩 1 个
        $storage = factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'release_at' => null,
        ]);
        $storageBatch = factory(WarehousesStorageCommodity::class)->create([
            'count' => 1,
            'mounted_count' => 1,
            'user_id' => $commodity->user_id,
            'commodity_id' => $commodity->id,
            'container_id' => $storage->container_id,
            'warehouse_id' => $storage->warehouse_id,
            'storage_area' => $storage->storage_area,
            'released_at' => null,
        ]);
        // 密集区储位
        $stack = factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK,
            'release_at' => null,
        ]);
        $stackBatch = factory(WarehousesStorageCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $commodity->user_id,
            'commodity_id' => $commodity->id,
            'container_id' => $stack->container_id,
            'warehouse_id' => $stack->warehouse_id,
            'storage_area' => $stack->storage_area,
            'put_on_at' => Carbon::now(),
            'released_at' => null,
        ]);
        $stack->take_batch_id = $stackBatch->id;
        $stack->take_batch_time = $stackBatch->put_on_at;
        // 补货任务，需要补 9 个
        $storageTask = factory(WarehouseStorageRobotTask::class)->create([
            'source_type' => WarehouseStorageRobotTask::SOURCE_ROBOT_OUTBOUND_RACK_COMMODITIES_TRANSFER,
            'source_id' => $order->id,
            'commodity_id' => $commodity->id,
            'count' => 9,
            'user_id' => $commodity->user_id
        ]);
        $stocktake = factory(WarehouseEntriesStocktake::class)->create([
            'is_robot_job' => true,
            'source_id' => $order->id,
            'user_id' => $userId,
            'source' => WarehouseEntriesStocktake::SOURCE_TYPE_ROBOTTRANSFER
        ]);
        factory(WarehouseEntriesStocktakeItem::class)->create([
            'stocktake_id' => $stocktake->id,
            'commodity_id' => $commodity->id,
            'warehouse_id' => $order->warehouse_id,
            'count' => $storageTask->count,
            'unqualified_count' => 0,
            'put_item_count' => $storageTask->count,
            'entry_max_count' => $storageTask->count,
        ]);
        // 构建机器人上架任务
        $bin = factory(RobotToteBin::class)->create([
            'warehouse_id' => $order->warehouse_id,
        ]);
        $job = factory(RobotPutawayJob::class)->create([
            'tote_id' => $bin->tote->id,
            'warehouse_id' => $order->warehouse_id,
            'stocktake_id' => $stocktake->id,
            'source_type' => RobotPutawayJob::SOURCE_TYPE_TRANSFER
        ]);
        $task = factory(RobotPutawayJobTask::class)->create([
            'job_id' => $job->id,
            'commodity_id' => $commodity->id,
            'warehouse_id' => $order->warehouse_id,
            'container_id' => $storage->container_id,
            'storage_area' => $storage->storage_area,
            'user_id' => $userId,
            'orderable_id' => $storageTask->id,
            'orderable_type' => WarehouseStorageRobotTask::class,
            'order_sn' => $order->orderId,
            'exec_qty' => $storageTask->count,
        ]);

        // Stocktake 待上架状态
        $stocktake->status = WarehouseEntriesStocktake::STATUS_WAIT_PUT;
        $stocktake->save();
        // Job 和 Task 处理中状态
        $job->state = RobotPutawayJob::STATE_PROCESSING;
        $job->save();
        $task->state = RobotPutawayJobTask::STATE_COMPLETED;
        $task->save();
        // 占用料箱
        RobotTote::occupy($job->tote->id, $order->warehouse_id);
        $this->assertEquals(true, $job->tote->refresh()->occupied);
        // 上架完成后
        $user = AdminUser::find(1);
        $targetId = $job->id;
        $target = null;
        $btask = BTaskRobotTransferPutawayJobComplete::makeNew([$targetId], $user);
        $res = $this->invokePrivateMethod($btask, 'doJob', [$targetId, &$target]);
        $this->assertEquals(1, $res);
        $this->assertEquals(RobotPutawayJob::STATE_COMPLETED, $job->refresh()->currentState());
        $this->assertEquals(RobotPutawayJobTask::STATE_COMPLETED, $task->refresh()->currentState());
        $this->assertEquals(WarehouseEntriesStocktake::STATUS_FINISHED, $stocktake->refresh()->currentState());
        $this->assertEquals(false, $job->tote->refresh()->occupied);
        // 上架后数量会推送库存修改的后台任务,此处无法校验上架后数量
        Queue::assertPushed(AvaiInventoryIncreaseJob::class);
    }
}
// @codingStandardsIgnoreStart
class FakeRobotTransferPutawayJobComplete extends BTaskRobotTransferPutawayJobComplete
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
