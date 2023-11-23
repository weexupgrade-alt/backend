<?php

namespace Tests\Feature\Models;

use App\Commodity;
use App\Warehouse;
use Carbon\Carbon;
use App\WarehouseEntry;
use App\WarehousesStorage;
use App\WarehouseEntryBox;
use Mockery\MockInterface;
use Tests\FeatureTestCase;
use GuzzleHttp\Psr7\Request;
use App\WarehouseEntryBoxItem;
use App\Models\RobotPutawayJob;
use App\Exceptions\LogicException;
use App\Models\RobotPutawayJobTask;
use App\WarehouseEntriesStocktake;
use App\WarehousesStorageCommodity;
use Database\Seeders\TestingSeeder;
use Illuminate\Support\Facades\Cache;
use App\WarehouseEntriesStocktakeItem;
use GuzzleHttp\Exception\ConnectException;
use App\Services\Inventory\StorageManager\StorageManager;

class RobotPutawayJobTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }
    /**
     * 测试创建时获取料箱编码
     * @group Robots
     */
    public function testCreatingWithNullTote()
    {
        $this->expectExceptionMessage('没有找到料箱');
        RobotPutawayJob::create([
            'warehouse_id' => 1,
            'admin_id' => 1,
            'tote_id' => 1,
            'job_data' => Carbon::now()
        ]);
    }
    /**
     * 测试使用非法Event
     * @group Robots
     */
    public function testTriggerNonExistEvent()
    {
        $job = factory(RobotPutawayJob::class)->create();
        $this->expectExceptionMessage('事件不存在');
        $job->jobUpdated('NonExist');
    }
    /**
     * 测试提交上架任务成功
     * @group Robots
     */
    public function testConfirmPutawayJobSuccess()
    {
        $this->mock('robotService', function (MockInterface $mock) {
            $mock->shouldReceive('putawayJob')->withAnyArgs()->andReturn([]);
        });
        $task = factory(RobotPutawayJobTask::class)->create();
        $job = $task->job;
        $job->confirmJob();
        $this->expectNotToPerformAssertions();
    }
    /**
     * 测试提交上架任务失败 - 连接超时
     * @group Robots
     */
    public function testConfirmPutawayJobFail()
    {
        $this->mock('robotService', function (MockInterface $mock) {
            $mock->shouldReceive('putawayJob')->withAnyArgs()->andThrowExceptions(
                [
                    new ConnectException('连接超时', new Request('GET', 'http://uri.to.locus'))
                ]
            );
        });
        $task = factory(RobotPutawayJobTask::class)->create();
        $job = $task->job;
        $this->expectException(ConnectException::class);
        $job->confirmJob();
    }
    /**
     * 测试提交上架任务失败 - 没有子任务
     * @group Robots
     */
    public function testConfirmPutawayJobWithNullTaskFail()
    {
        $this->mock('robotService', function (MockInterface $mock) {
            $mock->shouldReceive('putawayJob')->withAnyArgs();
        });
        $job = factory(RobotPutawayJob::class)->create();
        $this->expectException(LogicException::class);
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
        $this->expectExceptionMessage('当前任务状态不能取消');
        $job->tryCancelJob();
    }
    /**
     * 测试取消上架任务成功
     * @group Robots
     */
    public function testCancelPutawayJobSuccess()
    {
        $this->mock('robotService', function (MockInterface $mock) {
            $mock->shouldReceive('putawayJob')->withAnyArgs()->andReturn([]);
        });
        $task = factory(RobotPutawayJobTask::class)->create();
        $job = $task->job;
        $job->cancelJob();
        $this->expectNotToPerformAssertions();
    }
    /**
     * 测试拒绝上架任务成功
     * @group Robots
     */
    public function testRejectPutawayJobSuccess()
    {
        $this->mock('robotService', function (MockInterface $mock) {
            $mock->shouldReceive('putawayJob')->withAnyArgs()->andReturn([]);
        });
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
        $task = factory(RobotPutawayJobTask::class)->create();
        $job = $task->job;
        $task->orderable_id = 0;
        $task->save();
        $this->expectExceptionMessage('订单不存在');
        $job->warehouseEntryDoPutaway();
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
        factory(WarehousesStorage::class)->create([
            'warehouse_id' => $job->warehouse_id,
            'container_id' => $task->container_id,
            'storage_area' => $task->storage_area,
        ]);
        $this->expectExceptionMessage('清点数据不存在');
        $job->warehouseEntryDoPutaway();
    }
    /**
     * 测试完成上架任务失败 - 清点数量与上架数量不一致
     * @group Robots
     */
    public function testPutawayJobDoPutAwayWithWrongCountFail()
    {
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
        factory(WarehousesStorageCommodity::class)->create([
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
            'orderable_type' => WarehouseEntry::class,
            'order_sn' => $entry->entryId,
            'exec_qty' => 0,
        ]);
        $task->state = RobotPutawayJobTask::STATE_COMPLETED;
        $task->save();
        $this->expectExceptionMessageMatches('/不一致/');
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
            'orderable_type' => WarehouseEntry::class,
            'order_sn' => $entry->entryId,
            'exec_qty' => $entryBoxItem->count,
        ]);
        // Job 和 Task 处理中状态
        $job->state = RobotPutawayJob::STATE_PROCESSING;
        $job->save();
        $task->state = RobotPutawayJobTask::STATE_COMPLETED;
        $task->save();
        $this->expectExceptionMessage('储位编号：' . $storage->container_id . '，其他管理员正在执行上架操作，请稍后重试');
        $lockStr = sprintf(StorageManager::PUT_AWAY_LOCK, $entry->warehouse_id, $storage->container_id);
        Cache::put($lockStr, 1, 10);
        $job->warehouseEntryDoPutaway();
    }
    /**
     * 测试完成上架任务失败 - 没有找到补货任务
     * @group Robots
     */
    public function testPutawayTransferDoPutawayWithNullEntryFail()
    {
        $job = factory(RobotPutawayJob::class)->create([
            'source_type' => RobotPutawayJob::SOURCE_TYPE_TRANSFER
        ]);
        $task = factory(RobotPutawayJobTask::class)->create([
            'job_id' => $job->id
        ]);
        $task->orderable_id = 0;
        $task->save();
        $this->expectExceptionMessage('补货任务不存在');
        $job->transferDoPutaway();
    }
}
