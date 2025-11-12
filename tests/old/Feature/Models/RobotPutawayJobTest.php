<?php

namespace Tests\Feature\Models;

use App\Commodity;
use App\Exceptions\LogicException;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\InboundOrderStocktake;
use App\InboundOrderStocktakeItem;
use App\Models\RobotPutawayJob;
use App\Models\RobotPutawayJobTask;
use App\Services\Business\Inventory\StorageManager\StorageManager;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Support\Facades\Cache;
use Tests\old\FeatureTestCase;

// @codingStandardsIgnoreStart
class RobotPutawayJobTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    /**
     * 测试创建时仓库不支持机器人
     * @group Robots
     */
    public function testCreatingWithNotSupportWarehouse()
    {
        $warehouse = factory(Warehouse::class)->create();
        // @codingStandardsIgnoreLine
        $this->expectExceptionMessage('该仓库不支持机器人服务');
        RobotPutawayJob::create([
            'warehouse_id' => $warehouse->id,
            'admin_id' => 1,
            'tote_id' => 1,
            'job_data' => Carbon::now()
        ]);
    }

    /**
     * 测试创建时获取料箱编码
     * @group Robots
     */
    public function testCreatingWithNullTote()
    {
        // @codingStandardsIgnoreLine
        $this->expectExceptionMessage('没有找到料箱');
        RobotPutawayJob::create([
            'warehouse_id' => 1,
            'admin_id' => 1,
            'tote_id' => 1,
            'job_data' => Carbon::now()
        ]);
    }

    /**
     * 测试提交上架任务成功
     * @group Robots
     */
    public function testConfirmPutawayJobSuccess()
    {
        $task = factory(RobotPutawayJobTask::class)->create();
        $job = $task->job;
        $job->confirmJob();
        $this->expectNotToPerformAssertions();
    }

    /**
     * 测试提交上架任务失败 - 任务状态错误
     * @group Robots
     */
    public function testConfirmPutawayJobWithWrongStateFail()
    {
        $job = factory(RobotPutawayJob::class)->create();
        $job->state = RobotPutawayJob::STATE_ACCEPT;
        $job->save();
        $this->expectException(LogicException::class);
        // @codingStandardsIgnoreLine
        $this->expectExceptionMessage('当前任务状态不允许确认');
        $job->confirmJob();
    }

    /**
     * 测试提交上架任务失败 - 没有子任务
     * @group Robots
     */
    public function testConfirmPutawayJobWithNullTaskFail()
    {
        $job = factory(RobotPutawayJob::class)->create();
        $this->expectException(LogicException::class);
        // @codingStandardsIgnoreLine
        $this->expectExceptionMessage('没有找到关联的子任务');
        $job->confirmJob();
    }

    /**
     * 测试取消上架任务成功
     * @group Robots
     */
    public function testCancelFromAcceptPutawayJobSuccess()
    {
        $task = factory(RobotPutawayJobTask::class)->create();
        $job = $task->job;
        $job->state = RobotPutawayJob::STATE_ACCEPT;
        $job->save();
        $job->tryCancelJob();
        $this->assertEquals(RobotPutawayJob::STATE_CANCELING_FROM_ACCEPT, $job->refresh()->currentState());
    }

    /**
     * 测试取消上架任务成功
     * @group Robots
     */
    public function testCancelFromProcessinsgPutawayJobSuccess()
    {
        $task = factory(RobotPutawayJobTask::class)->create();
        $job = $task->job;
        $job->state = RobotPutawayJob::STATE_PROCESSING;
        $job->save();
        $job->tryCancelJob();
        $this->assertEquals(RobotPutawayJob::STATE_CANCELING_FROM_PROCESSING, $job->refresh()->currentState());
    }

    /**
     * 测试取消上架任务失败
     * @group Robots
     */
    public function testCancelFromAcceptPutawayJobFail()
    {
        $task = factory(RobotPutawayJobTask::class)->create();
        $job = $task->job;
        // @codingStandardsIgnoreLine
        $this->expectExceptionMessage('当前任务状态不能取消');
        $job->tryCancelJob();
    }

    /**
     * 测试拒绝上架任务成功
     * @group Robots
     */
    public function testRejectPutawayJobSuccess()
    {
        $task = factory(RobotPutawayJobTask::class)->create();
        $job = $task->job;
        $job->rejectJob('TESTREASON');
        $this->expectNotToPerformAssertions();
    }

    /**
     * 测试完成上架任务失败 - 没有找到头程
     * @group Robots
     */
    public function testPutawayJobDoPutAwayWithNullEntryFail()
    {
        $stocktake = factory(InboundOrderStocktake::class)->create([
            'is_robot_job' => true,
        ]);
        factory(InboundOrderStocktakeItem::class)->create([
            'stocktake_id' => $stocktake->id,
            'put_item_count' => 0,
        ]);
        $job = factory(RobotPutawayJob::class)->create([
            'source_type' => RobotPutawayJob::SOURCE_TYPE_WAREHOUSE_ENTRY,
            'stocktake_id' => $stocktake->id
        ]);
        $task = factory(RobotPutawayJobTask::class)->create([
            'job_id' => $job->id
        ]);
        $task->orderable_id = 0;
        $task->save();
        // @codingStandardsIgnoreLine
        $this->expectExceptionMessage('订单不存在');
        $job->completeJob();
    }

    /**
     * 测试完成上架任务失败 - 上架商品为空
     * @group Robots
     */
    public function testPutawayJobDoPutAwayWithNullShelvesDataFail()
    {
        $task = factory(RobotPutawayJobTask::class)->create();
        $task->runEvent('fail');
        $this->assertEquals(RobotPutawayJobTask::STATE_FAILED, $task->refresh()->currentState());
        // @codingStandardsIgnoreLine
        $this->expectExceptionMessage('没有需要上架的数据');
        $task->job->warehouseEntryDoPutaway();
    }

    /**
     * 测试完成上架任务失败 - 清点数据为空
     * @group Robots
     */
    public function testPutawayJobDoPutAwayWithNullStocktakeFail()
    {
        $task = factory(RobotPutawayJobTask::class)->create();
        $task->state = RobotPutawayJobTask::STATE_COMPLETED;
        $task->save();
        $job = $task->job;
        $job->stocktake_id = 0;
        $job->save();
        factory(WarehouseStorage::class)->create([
            'warehouse_id' => $job->warehouse_id,
            'container_id' => $task->container_id,
            'storage_area' => $task->storage_area,
        ]);
        // @codingStandardsIgnoreLine
        $this->expectExceptionMessage('清点数据不存在');
        $job->completeJob();
    }

    /**
     * 测试完成上架任务失败 - 上架数量为0
     * @group Robots
     */
    public function testPutawayJobDoPutAwayWithWrongCountFail()
    {
        $userId = 80000;
        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId
        ]);
        $entry = factory(InboundOrder::class)->create([
            'user_id' => $userId,
            'warehouse_id' => 1,
            'container_standard' => '20GP',
        ]);
        $entryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
        ]);
        $entryBoxItem = factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $entryBox->id,
            'count' => 10,
        ]);
        $stocktake = factory(InboundOrderStocktake::class)->create([
            'is_robot_job' => true,
            'source_id' => $entry->id,
            'user_id' => $userId,
        ]);
        factory(InboundOrderStocktakeItem::class)->create([
            'stocktake_id' => $stocktake->id,
            'commodity_id' => $commodity->id,
            'warehouse_id' => $entry->warehouse_id,
            'count' => $entryBoxItem->count,
            'unqualified_count' => 0,
            'put_item_count' => $entryBoxItem->count,
            'entry_max_count' => $entryBoxItem->count,
        ]);

        // 构建储位信息
        $storage = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $entry->warehouse_id,
            'storage_area' => Warehouse::AREA_RACK,
            'release_at' => null,
            'container_id' => mt_rand(81000, 91000),
        ]);
        factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 10,
            'mounted_count' => 10,
            'user_id' => $commodity->user_id,
            'commodity_id' => $commodity->id,
            'container_id' => $storage->container_id,
            'warehouse_id' => $storage->warehouse_id,
            'storage_area' => $storage->storage_area,
            'released_at' => null,
        ]);
        // 构建机器人上架任务
        $job = factory(RobotPutawayJob::class)->create([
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
            'orderable_type' => InboundOrder::class,
            'order_sn' => $entry->entryId,
            'exec_qty' => 0,
        ]);
        $task->state = RobotPutawayJobTask::STATE_COMPLETED;
        $task->save();
        // @codingStandardsIgnoreLine
        $this->expectExceptionMessage('订单没有实际上架的商品');
        $job->warehouseEntryDoPutaway();
    }

    /**
     * 测试完成上架任务失败 - 储位被其他管理员锁定
     * @group Robots
     */
    public function testPutawayJobDoPutAwayWithOtherLockFail()
    {
        $userId = 80000;
        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId
        ]);
        $entry = factory(InboundOrder::class)->create([
            'user_id' => $userId,
            'warehouse_id' => 1,
            'container_standard' => '20GP',
        ]);
        $entryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
        ]);
        $entryBoxItem = factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $entryBox->id,
            'count' => 10,
        ]);
        $stocktake = factory(InboundOrderStocktake::class)->create([
            'is_robot_job' => true,
            'source_id' => $entry->id,
            'user_id' => $userId,
        ]);
        factory(InboundOrderStocktakeItem::class)->create([
            'stocktake_id' => $stocktake->id,
            'commodity_id' => $commodity->id,
            'warehouse_id' => $entry->warehouse_id,
            'count' => $entryBoxItem->count,
            'unqualified_count' => 0,
            'put_item_count' => $entryBoxItem->count,
            'entry_max_count' => $entryBoxItem->count,
        ]);

        // 构建储位信息
        $storage = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $entry->warehouse_id,
            'storage_area' => Warehouse::AREA_RACK,
            'release_at' => null,
            'container_id' => mt_rand(81000, 91000),
        ]);
        $storageCommodity = factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 10,
            'mounted_count' => 10,
            'user_id' => $commodity->user_id,
            'commodity_id' => $commodity->id,
            'container_id' => $storage->container_id,
            'warehouse_id' => $storage->warehouse_id,
            'storage_area' => $storage->storage_area,
            'released_at' => null,
        ]);
        // 构建机器人上架任务
        $job = factory(RobotPutawayJob::class)->create([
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
            'orderable_type' => InboundOrder::class,
            'order_sn' => $entry->entryId,
            'exec_qty' => $entryBoxItem->count,
        ]);
        // Job 和 Task 处理中状态
        $job->state = RobotPutawayJob::STATE_PROCESSING;
        $job->save();
        $task->state = RobotPutawayJobTask::STATE_COMPLETED;
        $task->save();
        // @codingStandardsIgnoreLine
        $this->expectExceptionMessage('储位：' . $storage->container_id . ' 正在执行上架操作，请稍后重试');
        $lockStr = sprintf(StorageManager::PUT_AWAY_LOCK, $entry->warehouse_id, $storage->container_id, $storage->storage_area);
        Cache::put($lockStr, 1, 300);
        $job->warehouseEntryDoPutaway();
        Cache::forget($lockStr);
    }

    /**
     * 测试完成上架任务失败 - 没有找到补货任务
     * @group Robots
     */
    public function testPutawayTransferDoPutawayWithNullEntryFail()
    {
        $stocktake = factory(InboundOrderStocktake::class)->create([
            'is_robot_job' => true,
        ]);
        factory(InboundOrderStocktakeItem::class)->create([
            'stocktake_id' => $stocktake->id,
            'put_item_count' => 0,
        ]);
        $job = factory(RobotPutawayJob::class)->create([
            'source_type' => RobotPutawayJob::SOURCE_TYPE_TRANSFER,
            'stocktake_id' => $stocktake->id
        ]);
        $task = factory(RobotPutawayJobTask::class)->create([
            'job_id' => $job->id
        ]);
        $task->orderable_id = 0;
        $task->save();
        // @codingStandardsIgnoreLine
        $this->expectExceptionMessage('补货任务不存在');
        $job->completeJob();
    }

    public function testGetActions()
    {
        $defaultActions = ['view-tasks','view-logs'];
        $job = factory(RobotPutawayJob::class)->create([
            'state' => RobotPutawayJob::STATE_CREATED,
        ]);
        $this->assertEquals($defaultActions, $job->actions);
        $job->state = RobotPutawayJob::STATE_SYSTEM_PUTAWAY_FAILED;
        $this->assertContains('resend', $job->actions);
        $job->state = RobotPutawayJob::STATE_ACCEPT;
        $this->assertContains('cancel', $job->actions);
    }
}
// @codingStandardsIgnoreEnd
