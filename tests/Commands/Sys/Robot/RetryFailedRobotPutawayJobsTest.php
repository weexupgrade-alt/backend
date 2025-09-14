<?php

namespace Tests\Commands\Sys\Robot;

use App\Commodity;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\InboundOrderStocktake;
use App\InboundOrderStocktakeItem;
use App\InventoryLog;
use App\Models\RobotEventLog;
use App\Models\RobotPutawayJob;
use App\Models\RobotPutawayJobTask;
use App\Models\RobotTote;
use App\Models\RobotToteBin;
use App\Models\WarehouseStorageRobotTask;
use App\OrderItem;
use App\OutboundOrder;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use App\WarehouseStorageHistory;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Queue\CallQueuedClosure;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

// @codingStandardsIgnoreStart
class RetryFailedRobotPutawayJobsTest extends TestCase
{
    use DatabaseTransactions;
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
        });
        $this->seed(TestingSeeder::class);
    }

    /**
     * 测试机器人重试完成头程上架作业成功
     * @group Robots/Commands
     */
    public function testRobotPutawayJobRetrySkipSuccess()
    {
        $job = factory(RobotPutawayJob::class)->create();
        $job->state = RobotPutawayJob::STATE_FAILED;
        $job->error_message = $this->faker->word();
        $job->save();
        // 执行, 跳过不是扣费锁定的错误
        $this->artisan('robot:retry-failed-robot-putawayjobs')
            ->assertSuccessful();
    }

    /**
     * 测试机器人重试完成头程上架作业成功
     * @group Robots/Commands
     */
    public function testRobotPutawayJobRetrySkipNoEventSuccess()
    {
        $job = factory(RobotPutawayJob::class)->create();
        $job->state = RobotPutawayJob::STATE_SYSTEM_PUTAWAY_FAILED;
        $job->error_message = '系统正在对该功能进行锁定中，请稍后再试。';
        $job->save();
        // 执行, 跳过没有LOCUS事件的错误作业
        $this->artisan('robot:retry-failed-robot-putawayjobs')
            ->assertSuccessful();
    }

    /**
     * 测试机器人重试完成头程上架作业成功
     * @group Robots/Commands
     */
    public function testRobotPutawayJobRetryFail()
    {
        Queue::fake();
        $job = factory(RobotPutawayJob::class)->create();

        $job->state = RobotPutawayJob::STATE_SYSTEM_PUTAWAY_FAILED;
        $job->error_message = '系统正在对该功能进行锁定中，请稍后再试。';
        $job->save();
        // 创建LOCUS回传完成事件
        factory(RobotEventLog::class)->create([
            'jobable_id' => $job->id,
            'event_name' => 'PUTINDUCT'
        ]);
        // 执行
        $this->artisan('robot:retry-failed-robot-putawayjobs')->assertSuccessful();
        // 报错发送飞书
        Queue::assertPushed(CallQueuedClosure::class);
    }

    /**
     * 测试机器人重试完成头程上架作业成功
     * @group Robots/Commands
     */
    public function testRobotWarehouseEntryPutawayJobRetrySuccess()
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
        $stocktakeItem = factory(InboundOrderStocktakeItem::class)->create([
            'stocktake_id' => $stocktake->id,
            'commodity_id' => $commodity->id,
            'warehouse_id' => $entry->warehouse_id,
            'count' => 8,
            'unqualified_count' => 0,
            'put_item_count' => $entryBoxItem->count,
            'entry_max_count' => $entryBoxItem->count,
        ]);
        $stocktakeItem2 = factory(InboundOrderStocktakeItem::class)->create([
            'stocktake_id' => $stocktake->id,
            'commodity_id' => $commodity->id,
            'warehouse_id' => $entry->warehouse_id,
            'count' => 2,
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
            'container_id' => mt_rand(75000, 85000),
        ]);
        $box = factory(WarehouseStorageBox::class)->create([
            'container_id' => $storage->id,
        ]);
        factory(WarehouseStorageHistory::class)->create([
            'user_id' => $commodity->user_id,
            'type' => WarehouseStorage::TYPE_BOX,
            'source' => InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
            'container_id' => $storage->id,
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
            'box_id' => $box->id,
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
        // 相同商品，通过两个子任务上架
        $task = factory(RobotPutawayJobTask::class)->create([
            'job_id' => $job->id,
            'commodity_id' => $commodity->id,
            'stocktake_item_id' => $stocktakeItem->id,
            'warehouse_id' => $entry->warehouse_id,
            'container_id' => $storage->container_id,
            'storage_area' => $storage->storage_area,
            'user_id' => $userId,
            'orderable_id' => $entry->id,
            'orderable_type' => InboundOrder::class,
            'order_sn' => $entry->entryId,
            'exec_qty' => $stocktakeItem->count,
        ]);
        $task2 = factory(RobotPutawayJobTask::class)->create([
            'job_id' => $job->id,
            'commodity_id' => $commodity->id,
            'stocktake_item_id' => $stocktakeItem2->id,
            'warehouse_id' => $entry->warehouse_id,
            'container_id' => $storage->container_id,
            'storage_area' => $storage->storage_area,
            'user_id' => $userId,
            'orderable_id' => $entry->id,
            'orderable_type' => InboundOrder::class,
            'order_sn' => $entry->entryId,
            'exec_qty' => $stocktakeItem2->count,
        ]);
        // 创建LOCUS回传完成事件
        factory(RobotEventLog::class)->create([
            'jobable_id' => $job->id,
            'event_name' => 'PUTINDUCT'
        ]);

        // 可重复上架，但不扣费
        $entry->state = InboundOrder::STATE_ON_SHELVES;
        $entry->save();
        // Stocktake 待上架状态
        $stocktake->status = InboundOrderStocktake::STATUS_WAIT_PUT;
        $stocktake->save();
        // Job 和 Task 处理中状态
        $job->state = RobotPutawayJob::STATE_SYSTEM_PUTAWAY_FAILED;
        $job->error_message = '系统正在对该功能进行锁定中，请稍后再试。';
        $job->save();
        $task->state = RobotPutawayJobTask::STATE_COMPLETED;
        $task->save();
        $task2->state = RobotPutawayJobTask::STATE_COMPLETED;
        $task2->save();
        // 占用料箱
        RobotTote::occupy($job->tote->id, $entry->warehouse_id);
        // 上架前已有数量
        $this->assertEquals($storageCommodity->count, $commodity->totalCountByWarehouse($entry->warehouse_id));
        $this->assertEquals(true, $job->tote->refresh()->occupied);

        // 执行
        $this->artisan('robot:retry-failed-robot-putawayjobs')->assertSuccessful();
        // 上架完成后
        $this->assertEquals(RobotPutawayJob::STATE_COMPLETED, $job->refresh()->currentState());
        $this->assertEquals(RobotPutawayJobTask::STATE_COMPLETED, $task->refresh()->currentState());
        $this->assertEquals(InboundOrderStocktake::STATUS_FINISHED, $stocktake->refresh()->currentState());
        $this->assertEquals(false, $job->tote->refresh()->occupied);
        // 上架后总数量
        $exepctCount = $storageCommodity->count + $entryBoxItem->count;
        $this->assertEquals($exepctCount, $commodity->totalCountByWarehouse($entry->warehouse_id));
    }

    /**
     * 测试机器人重试完成补货上架作业成功
     * @group Robots/Commands
     * @deprecated 补货功能废弃
     */
//    public function testRobotTransferPutawayJobRetrySuccess()
//    {
//        $userId = 80000;
//        $commodity = factory(Commodity::class)->create([
//            'user_id' => $userId
//        ]);
//        $order = factory(OutboundOrder::class)->create([
//            'user_id' => $commodity->user_id,
//            'warehouse_id' => 1
//        ]);
//        $orderItem = factory(OrderItem::class)->create([
//            'orderable_id' => $order->id,
//            'commodity_id' => $commodity->id,
//            'count' => 10
//        ]);
//        // 构建储位信息
//        // 流通区储位 只剩 1 个
//        $storage = factory(WarehouseStorage::class)->create([
//            'commodity_id' => $commodity->id,
//            'warehouse_id' => 1,
//            'storage_area' => Warehouse::AREA_RACK,
//            'release_at' => null,
//        ]);
//        $box = factory(WarehouseStorageBox::class)->create([
//            'container_id' => $storage->id,
//        ]);
//        factory(WarehouseStorageHistory::class)->create([
//            'user_id' => 80000,
//            'type' => WarehouseStorage::TYPE_BOX,
//            'source' => InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
//            'container_id' => $storage->id,
//        ]);
//        $storageBatch = factory(WarehouseStorageBoxCommodity::class)->create([
//            'count' => 1,
//            'mounted_count' => 1,
//            'user_id' => $commodity->user_id,
//            'commodity_id' => $commodity->id,
//            'container_id' => $storage->container_id,
//            'warehouse_id' => $storage->warehouse_id,
//            'storage_area' => $storage->storage_area,
//            'released_at' => null,
//            'box_id' => $box->id,
//        ]);
//        $storage->take_batch_id = $storageBatch->id;
//        $storage->take_batch_time = $storageBatch->put_on_at;
//        $storage->save();
//        // 密集区储位
//        $stack = factory(WarehouseStorage::class)->create([
//            'commodity_id' => $commodity->id,
//            'warehouse_id' => 1,
//            'storage_area' => Warehouse::AREA_STACK,
//            'release_at' => null,
//        ]);
//        $box = factory(WarehouseStorageBox::class)->create([
//            'container_id' => $stack->id,
//        ]);
//        $stackBatch = factory(WarehouseStorageBoxCommodity::class)->create([
//            'count' => 100,
//            'mounted_count' => 100,
//            'user_id' => $commodity->user_id,
//            'commodity_id' => $commodity->id,
//            'container_id' => $stack->container_id,
//            'warehouse_id' => $stack->warehouse_id,
//            'storage_area' => $stack->storage_area,
//            'put_on_at' => Carbon::now(),
//            'released_at' => null,
//            'box_id' => $box->id,
//        ]);
//        $stack->take_batch_id = $stackBatch->id;
//        $stack->take_batch_time = $stackBatch->put_on_at;
//        $stack->save();
//        // 补货任务，需要补 9 个
//        $robotTask = factory(WarehouseStorageRobotTask::class)->create([
//            'source_type' => WarehouseStorageRobotTask::SOURCE_ROBOT_OUTBOUND_RACK_COMMODITIES_TRANSFER,
//            'source_id' => $order->id,
//            'commodity_id' => $commodity->id,
//            'count' => 9,
//            'user_id' => $commodity->user_id
//        ]);
//        $stocktake = factory(InboundOrderStocktake::class)->create([
//            'is_robot_job' => true,
//            'source_id' => $robotTask->id,
//            'user_id' => $userId,
//            'source' => InboundOrderStocktake::SOURCE_TYPE_ROBOTTRANSFER
//        ]);
//        factory(InboundOrderStocktakeItem::class)->create([
//            'stocktake_id' => $stocktake->id,
//            'commodity_id' => $commodity->id,
//            'warehouse_id' => $order->warehouse_id,
//            'count' => $robotTask->count,
//            'unqualified_count' => 0,
//            'put_item_count' => $robotTask->count,
//            'entry_max_count' => $robotTask->count,
//        ]);
//        // 构建机器人上架任务
//        $bin = factory(RobotToteBin::class)->create([
//            'warehouse_id' => $order->warehouse_id,
//        ]);
//        $job = factory(RobotPutawayJob::class)->create([
//            'tote_id' => $bin->tote->id,
//            'warehouse_id' => $order->warehouse_id,
//            'stocktake_id' => $stocktake->id,
//            'source_type' => RobotPutawayJob::SOURCE_TYPE_TRANSFER
//        ]);
//        $task = factory(RobotPutawayJobTask::class)->create([
//            'job_id' => $job->id,
//            'commodity_id' => $commodity->id,
//            'warehouse_id' => $order->warehouse_id,
//            'container_id' => $storage->container_id,
//            'storage_area' => $storage->storage_area,
//            'user_id' => $userId,
//            'orderable_id' => $robotTask->id,
//            'orderable_type' => WarehouseStorageRobotTask::class,
//            'order_sn' => $order->orderId,
//            'exec_qty' => $robotTask->count,
//        ]);
//        // 创建LOCUS回传完成事件
//        factory(RobotEventLog::class)->create([
//            'jobable_id' => $job->id,
//            'event_name' => 'PUTINDUCT'
//        ]);
//
//        // Stocktake 待上架状态
//        $stocktake->status = InboundOrderStocktake::STATUS_WAIT_PUT;
//        $stocktake->save();
//        // 生成下架方案(backlogs)
//        $robotTask->startGenerateBackLog();
//        // robotTask 上架状态
//        $robotTask->status = WarehouseStorageRobotTask::STATUS_ON_SHELF;
//        $robotTask->save();
//        // Job 失败状态 和 Task 处理中状态
//        $job->state = RobotPutawayJob::STATE_SYSTEM_PUTAWAY_FAILED;
//        $job->error_message = '系统正在对该功能进行锁定中，请稍后再试。';
//        $job->save();
//        $task->state = RobotPutawayJobTask::STATE_COMPLETED;
//        $task->save();
//        // 占用料箱
//        RobotTote::occupy($job->tote->id, $order->warehouse_id);
//        $this->assertEquals(true, $job->tote->refresh()->occupied);
//
//        // 执行
//        $this->artisan('robot:retry-failed-robot-putawayjobs')->assertSuccessful();
//
//        // 上架后数量会推送库存修改的后台任务,此处无法校验上架后数量
//        $this->assertEquals(RobotPutawayJob::STATE_COMPLETED, $job->refresh()->currentState());
//        $this->assertEquals(RobotPutawayJobTask::STATE_COMPLETED, $task->refresh()->currentState());
//        $this->assertEquals(InboundOrderStocktake::STATUS_FINISHED, $stocktake->refresh()->currentState());
//        $this->assertEquals(WarehouseStorageRobotTask::STATUS_FINISHED, $robotTask->refresh()->currentState());
//        $this->assertEquals(false, $job->tote->refresh()->occupied);
//    }
}

// @codingStandardsIgnoreEnd