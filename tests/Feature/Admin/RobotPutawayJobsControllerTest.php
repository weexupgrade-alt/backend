<?php

namespace Tests\Feature\Admin;

use Carbon\Carbon;
use App\Commodity;
use App\OrderItem;
use App\Warehouse;
use App\BackendTask;
use App\Models\Robot;
use App\OutboundOrder;
use App\WarehouseEntry;
use App\WarehousesStorage;
use App\Models\RobotTote;
use Tests\FeatureTestCase;
use App\WarehouseEntryBox;
use App\Models\RobotToteBin;
use App\WarehouseEntryBoxItem;
use App\Models\RobotPutawayJob;
use App\WarehouseEntriesStocktake;
use App\WarehousesStorageCommodity;
use Database\Seeders\TestingSeeder;
use App\Models\RobotPutawayJobTask;
use App\Jobs\BackendTaskProcessJob;
use Illuminate\Support\Facades\Queue;
use App\Models\WarehouseStorageRobotTask;
use Illuminate\Foundation\Testing\WithFaker;
use App\Services\BackendTask\BTaskRobotTransferPutawayJobCancel;
use App\Services\BackendTask\BTaskRobotTransferPutawayJobConfirm;
use App\Services\BackendTask\BTaskRobotWarehouseEntryPutawayJobCancel;
use App\Services\BackendTask\BTaskRobotWarehouseEntryPutawayJobConfirm;

class RobotPutawayJobsControllerTest extends FeatureTestCase
{
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    /**
     * 获取机器人上架任务列表 - 成功
     * @group Robots
     */
    public function testRobotPutawayJobListSuccess()
    {
        $job = factory(RobotPutawayJob::class)->create();
        $task = factory(RobotPutawayJobTask::class)->create([
            'job_id' => $job->id,
        ]);
        $query_list = ['source_type','warehouse_id','admin_id','robot_id','tote_id','stocktake_id'];
        foreach ($query_list as $key) {
            $this->adminSignIn()->get(
                route("admin.robot.robot-putaway-jobs.index", [$key => (string)$job->{$key}]),
            )->assertStatus(200)
            ->assertSee($job->id)
            ->assertSee($task->id);
        }
        // 测试时间查询
        $dateStart = Carbon::now()->subDays(1)->format('Y-m-d');
        $dateEnd = Carbon::now()->addDays(1)->format('Y-m-d');
        $this->adminSignIn()->get(
            route("admin.robot.robot-putaway-jobs.index", ['job_date' => $dateStart . ' - ' . $dateEnd]),
        )->assertStatus(200)
        ->assertSee($job->id)
        ->assertSee($task->id);
        // 测试查询robot_sn
        $this->adminSignIn()->get(
            route("admin.robot.robot-putaway-jobs.index", ['robot_sn' => $job->robot->robot_sn]),
        )->assertStatus(200)
        ->assertSee($job->id)
        ->assertSee($task->id);
        // 测试查询tote_sn
        $this->adminSignIn()->get(
            route("admin.robot.robot-putaway-jobs.index", ['tote_sn' => $job->tote->tote_sn]),
        )->assertStatus(200)
        ->assertSee($job->id)
        ->assertSee($task->id);
    }
    /**
     * 获取单个机器人上架任务详情 - 成功
     * @group Robots
     */
    public function testRobotPutawayJobDetailSuccess()
    {
        $job = factory(RobotPutawayJob::class)->create();
        $task = factory(RobotPutawayJobTask::class)->create([
            'job_id' => $job->id,
        ]);
        $query_list = ['id','stocktake_id'];
        foreach ($query_list as $key) {
            $this->adminSignIn()->get(
                route("admin.robot.robot-putaway-job.detail", [$key => (string)$job->{$key}]),
            )->assertStatus(200)
            ->assertSee($job->id)
            ->assertSee($task->id);
        }
    }
    /**
     * 获取机器人上架子任务列表 - 成功
     * @group Robots
     */
    public function testRobotPutawayJobTaskListSuccess()
    {
        $task = factory(RobotPutawayJobTask::class)->create();
        $query_list = ['event_action','task_type','job_id','container_id','storage_area','item_no','item_upc'];
        foreach ($query_list as $key) {
            $this->adminSignIn()->get(
                route("admin.robot.robot-putaway-job.task", [$key => (string)$task->{$key}]),
            )->assertStatus(200)
            ->assertSee($task->id);
        }
        // 测试时间查询
        $dateStart = Carbon::now()->subDays(1)->format('Y-m-d');
        $dateEnd = Carbon::now()->addDays(1)->format('Y-m-d');
        $this->adminSignIn()->get(
            route("admin.robot.robot-putaway-job.task", ['created_at' => $dateStart . ' - ' . $dateEnd]),
        )->assertStatus(200)
        ->assertSee($task->id);
    }
    /**
     * 搜索机器人头程单时获取是否可以使用机器人
     * @group Robots
     */
    public function testRobotWarehouseEntrySearchSuccess()
    {
        $userId = 80000;
        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId
        ]);
        $commodity2 = factory(Commodity::class)->create([
            'user_id' => $userId
        ]);
        $entry = factory(WarehouseEntry::class)->create();
        $entry->state = WarehouseEntry::STATE_ON_SHELVES;
        $entry->save();
        $entryBox = factory(WarehouseEntryBox::class)->create([
            'entry_id' => $entry->id,
        ]);
        factory(WarehouseEntryBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $entryBox->id,
        ]);
        $entryBox2 = factory(WarehouseEntryBox::class)->create([
            'entry_id' => $entry->id,
        ]);
        factory(WarehouseEntryBoxItem::class)->create([
            'commodity_id' => $commodity2->id,
            'box_id' => $entryBox2->id,
        ]);
        // 构建储位信息, entryBox 有上架信息， entryBox2 没有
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
        $this->adminSignIn()->getJson(
            route(
                "admin.robot.robot-warehouse-entry-search",
                ['id' => $entry->entryId]
            )
        )->assertStatus(200)
        ->assertSee('warehouseStorage')
        ->assertJsonFragment(['canUseRobot' => true])
        ->assertJsonMissing(['canUseRobot' => false]);
    }
    /**
     * 搜索机器人头程单时不可使用机器人
     * @group Robots
     */
    public function testRobotWarehouseEntrySearchNotAvailableFail()
    {
        $userId = 80000;
        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId
        ]);
        $entry = factory(WarehouseEntry::class)->create();
        $entry->state = WarehouseEntry::STATE_ON_SHELVES;
        $entry->save();
        $entryBox = factory(WarehouseEntryBox::class)->create([
            'entry_id' => $entry->id,
        ]);
        factory(WarehouseEntryBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $entryBox->id,
        ]);
        $this->adminSignIn()->getJson(
            route(
                "admin.robot.robot-warehouse-entry-search",
                ['id' => $entry->entryId]
            )
        )->assertStatus(422)
        // 该头程的所有商品无可用储位，请使用人工上架
        ->assertSee('\u8be5\u5934\u7a0b\u7684\u6240\u6709\u5546\u54c1\u65e0\u53ef\u7528\u50a8\u4f4d\uff0c\u8bf7\u4f7f\u7528\u4eba\u5de5\u4e0a\u67b6');
    }
    /**
     * 搜索机器人头程单失败
     * @group Robots
     */
    public function testRobotWarehouseEntrySearchNullEntryFail()
    {
        $this->adminSignIn()->getJson(
            route(
                "admin.robot.robot-warehouse-entry-search",
                ['id' => $this->faker->word()]
            )
        )->assertStatus(422)
        ->assertSee('\u6ca1\u6709\u67e5\u627e\u5230\u5bf9\u5e94\u8bb0\u5f55'); //没有查找到对应记录
    }
    /**
     * 搜索机器人头程单时头程单不可上架
     * @group Robots
     */
    public function testRobotWarehouseEntrySearchCantPutAwayFail()
    {
        $warehouseEntry = factory(WarehouseEntry::class)->create();
        $this->adminSignIn()->getJson(
            route(
                "admin.robot.robot-warehouse-entry-search",
                ['id' => $warehouseEntry->entryId]
            )
        )->assertStatus(422)
        ->assertSee('\u65e0\u6cd5\u4e0a\u67b6'); //无法上架
    }
    /**
     * 创建机器人上架清点任务 - 成功
     * @group Robots
     */
    public function testMakeRobotPutawayJobSuccess()
    {
        $userId = 80000;
        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId
        ]);
        $entry = factory(WarehouseEntry::class)->create([
            'user_id' => $userId,
            'warehouse_id' => 1,
            'container_standard' => '20GP'
        ]);
        $entryBox = factory(WarehouseEntryBox::class)->create([
            'entry_id' => $entry->id,
        ]);
        $entryBoxItem = factory(WarehouseEntryBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $entryBox->id,
            'count' => 100,
        ]);
        $bin = factory(RobotToteBin::class)->create();
        $tote = factory(RobotTote::class)->create();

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

        $this->adminSignIn()->postJson(
            route("admin.robot.robot-warehouse-entry-stocktake"),
            [
                'source_id' => $entry->id,
                'source_type' => WarehouseEntriesStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
                'container_standard' => $entry->container_standard,
                'has_live_unloading_charge' => $entry->has_live_unloading_charge,
                'commodities' => [
                    [
                        'id' => $commodity->id,
                        'bin_id' => $bin->id,
                        'count' => $entryBoxItem->count,
                        'unqualified_count' => 0,
                    ]
                ],
                'tote_id' => $tote->id,
            ]
        )->assertStatus(200);
        $this->assertEquals(1, RobotPutawayJob::count());
        $this->assertEquals(1, RobotPutawayJobTask::count());
        $this->assertEquals(1, WarehouseEntriesStocktake::count());
    }
    /**
     * 创建机器人上架清点任务失败 - 没有可用储位
     * @group Robots
     */
    public function testMakeRobotPutawayJobWithEmptyWarehouseStorageFail()
    {
        $userId = 80000;
        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId
        ]);
        $entry = factory(WarehouseEntry::class)->create([
            'user_id' => $userId,
            'warehouse_id' => 1,
            'container_standard' => '20GP'
        ]);
        $entryBox = factory(WarehouseEntryBox::class)->create([
            'entry_id' => $entry->id,
        ]);
        $entryBoxItem = factory(WarehouseEntryBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $entryBox->id,
            'count' => 100,
        ]);
        $bin = factory(RobotToteBin::class)->create();
        $robot = factory(Robot::class)->create();
        $tote = factory(RobotTote::class)->create();
        $this->adminSignIn()->postJson(
            route("admin.robot.robot-warehouse-entry-stocktake"),
            [
                'source_id' => $entry->id,
                'source_type' => WarehouseEntriesStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
                'container_standard' => $entry->container_standard,
                'has_live_unloading_charge' => $entry->has_live_unloading_charge,
                'commodities' => [
                    [
                        'id' => $commodity->id,
                        'bin_id' => $bin->id,
                        'count' => $entryBoxItem->count,
                        'unqualified_count' => 0,
                    ]
                ],
                'tote_id' => $tote->id,
                'robot_id' => $robot->id,
            ]
        )->assertStatus(422)
        ->assertSee('\u9009\u4e2d\u7684\u5546\u54c1\u6ca1\u6709\u53ef\u7528\u50a8\u4f4d'); // 选中的商品没有可用储位
        // 没有创建对应数据
        $this->assertEquals(0, RobotPutawayJob::count());
        $this->assertEquals(0, RobotPutawayJobTask::count());
        $this->assertEquals(0, WarehouseEntriesStocktake::count());
    }
    /**
     * 创建机器人上架清点任务失败 - 没有找到料箱格
     * @group Robots
     */
    public function testMakeRobotPutawayJobWithWrongToteBinFail()
    {
        $userId = 80000;
        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId
        ]);
        $entry = factory(WarehouseEntry::class)->create([
            'user_id' => $userId,
            'warehouse_id' => 1,
            'container_standard' => '20GP'
        ]);
        $entryBox = factory(WarehouseEntryBox::class)->create([
            'entry_id' => $entry->id,
        ]);
        $entryBoxItem = factory(WarehouseEntryBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $entryBox->id,
            'count' => 100,
        ]);
        $robot = factory(Robot::class)->create();
        $tote = factory(RobotTote::class)->create();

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
        $this->adminSignIn()->postJson(
            route("admin.robot.robot-warehouse-entry-stocktake"),
            [
                'source_id' => $entry->id,
                'source_type' => WarehouseEntriesStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
                'container_standard' => $entry->container_standard,
                'has_live_unloading_charge' => $entry->has_live_unloading_charge,
                'commodities' => [
                    [
                        'id' => $commodity->id,
                        'bin_id' => $this->faker->randomNumber(),
                        'count' => $entryBoxItem->count,
                        'unqualified_count' => 0,
                    ]
                ],
                'tote_id' => $tote->id,
                'robot_id' => $robot->id,
            ]
        )->assertStatus(422)
        ->assertSee('\u672a\u627e\u5230\u6599\u7bb1\u683c'); // 未找到料箱格
        // 没有创建对应数据
        $this->assertEquals(0, RobotPutawayJob::count());
        $this->assertEquals(0, RobotPutawayJobTask::count());
        $this->assertEquals(0, WarehouseEntriesStocktake::count());
    }
    /**
     * 查询机器人上架已清点任务 - 成功
     * @group Robots
     */
    public function testGetRobotPutawayJobStockTakeSuccess()
    {
        $userId = 80000;
        $entry = factory(WarehouseEntry::class)->create([
            'user_id' => $userId,
            'warehouse_id' => 1,
            'container_standard' => '20GP'
        ]);
        $stock = factory(WarehouseEntriesStocktake::class)->create([
            'source_id' => $entry->id,
            'source' => WarehouseEntriesStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'is_robot_job' => true
        ]);

        $this->adminSignIn()->getJson(
            route(
                "admin.robot.robot-warehouse-entry-get-stock-take",
                [
                    'source_id' => $entry->id,
                    'source_type' => WarehouseEntriesStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
                ]
            )
        )->assertStatus(200)
        ->assertSee($stock->id);
    }
    /**
     * 查询机器人上架已清点任务 - 空数据
     * @group Robots
     */
    public function testGetRobotPutawayJobStockTakeWithEmptyResponse()
    {
        $userId = 80000;
        $entry = factory(WarehouseEntry::class)->create([
            'user_id' => $userId,
            'warehouse_id' => 1,
            'container_standard' => '20GP'
        ]);
        $stock = factory(WarehouseEntriesStocktake::class)->create([
            'source_id' => $entry->id,
            'source' => WarehouseEntriesStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'is_robot_job' => false
        ]);
        $this->adminSignIn()->getJson(
            route(
                "admin.robot.robot-warehouse-entry-get-stock-take",
                [
                    'source_id' => $stock->id,
                    'source_type' => WarehouseEntriesStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
                ]
            )
        )->assertStatus(200)
        ->assertJsonFragment(['data' => []]);
    }
    /**
     * 请求机器人已清点任务失败 - 未找到
     * @group Robots
     */
    public function testGetRobotPutawayJobDoPutawayFail()
    {
        $this->adminSignIn()->putJson(
            route("admin.robot.robot-warehouse-entry-do-put-away-job"),
            ['stocktake_id' => 100]
        )->assertStatus(422)
        ->assertSeeText('\u6ca1\u6709\u627e\u5230\u5bf9\u5e94\u8bb0\u5f55'); // 没有找到对应记录
    }
    /**
     * 请求机器人已清点任务上架 - 成功
     * @group Robots
     */
    public function testGetRobotPutawayJobDoPutawaySuccess()
    {
        Queue::fake();
        $userId = 80000;
        $entry = factory(WarehouseEntry::class)->create([
            'user_id' => $userId,
            'warehouse_id' => 1,
            'container_standard' => '20GP'
        ]);
        $stock = factory(WarehouseEntriesStocktake::class)->create([
            'source_id' => $entry->id,
            'source' => WarehouseEntriesStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'is_robot_job' => true
        ]);
        $job = factory(RobotPutawayJob::class)->create([
            'stocktake_id' => $stock->id,
        ]);
        factory(RobotPutawayJobTask::class)->create([
            'job_id' => $job->id,
        ]);

        $this->adminSignIn()->putJson(
            route("admin.robot.robot-warehouse-entry-do-put-away-job"),
            ['stocktake_id' => $stock->id]
        )->assertStatus(200);
        Queue::assertPushedOn('robot', BackendTaskProcessJob::class);
        $btask = BackendTask::first();
        $this->assertEquals(BTaskRobotWarehouseEntryPutawayJobConfirm::TYPE, $btask->type);
    }
    /**
     * 请求机器人已清点任务取消上架 - 成功
     * @group Robots
     */
    public function testGetRobotPutawayJobCancelPutawaySuccess()
    {
        Queue::fake();
        $userId = 80000;
        $entry = factory(WarehouseEntry::class)->create([
            'user_id' => $userId,
            'warehouse_id' => 1,
            'container_standard' => '20GP'
        ]);
        $stock = factory(WarehouseEntriesStocktake::class)->create([
            'source_id' => $entry->id,
            'source' => WarehouseEntriesStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'is_robot_job' => true
        ]);
        $job = factory(RobotPutawayJob::class)->create([
            'stocktake_id' => $stock->id,
        ]);
        factory(RobotPutawayJobTask::class)->create([
            'job_id' => $job->id,
        ]);

        $this->adminSignIn()->putJson(
            route("admin.robot.robot-warehouse-entry-cancel-put-away-job"),
            ['stocktake_id' => $stock->id]
        )->assertStatus(200);
        Queue::assertPushedOn('robot', BackendTaskProcessJob::class);
        $btask = BackendTask::first();
        $this->assertEquals(BTaskRobotWarehouseEntryPutawayJobCancel::TYPE, $btask->type);
    }
    /**
     * 创建机器人商品补货任务 - 成功
     * @group Robots
     */
    public function testRobotCreateTransferTaskSuccess()
    {
        $userId = 80000;
        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId
        ]);
        // 构建储位信息
        // 流通区储位
        $storage = factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'release_at' => null,
        ]);
        factory(WarehousesStorageCommodity::class)->create([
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
            'take_batch_id' => $this->faker->randomNumber(),
            'take_batch_time' => Carbon::now()->subDay(),
        ]);
        factory(WarehousesStorageCommodity::class)->create([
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
        $this->adminSignIn()->postJson(
            route("admin.robot.robot-create-transfer"),
            [
                'storage_id' => $storage->id,
            ]
        )->assertStatus(200)
        ->assertJsonFragment([
            'source_type' => WarehouseStorageRobotTask::SOURCE_ROBOT_RACK_COMMODITIES_TRANSFER
        ]);
    }

    /**
     * 创建机器人出库单补货任务 - 成功
     * @group Robots
     */
    public function testRobotCreateOrderTransferTaskSuccess()
    {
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
        // 流通区储位
        $storage = factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'release_at' => null,
        ]);
        factory(WarehousesStorageCommodity::class)->create([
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
            'take_batch_id' => $this->faker->randomNumber(),
            'take_batch_time' => Carbon::now()->subDay(),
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
        $this->adminSignIn()->postJson(
            route("admin.robot.robot-create-order-transfer"),
            [
                'order_id' => $order->id,
                'item_id' => $orderItem->id
            ]
        )->assertStatus(200)
        ->assertJsonFragment([
            'source_type' => WarehouseStorageRobotTask::SOURCE_ROBOT_OUTBOUND_RACK_COMMODITIES_TRANSFER
        ]);
    }
    /**
     * 创建机器人补货上架清点任务 - 成功
     * @group Robots
     */
    public function testMakeRobotTransferPutawayJobSuccess()
    {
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
        // 流通区储位
        $storage = factory(WarehousesStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'release_at' => null,
        ]);
        factory(WarehousesStorageCommodity::class)->create([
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
            'take_batch_id' => $this->faker->randomNumber(),
            'take_batch_time' => Carbon::now()->subDay(),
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
        $bin = factory(RobotToteBin::class)->create();
        $tote = factory(RobotTote::class)->create();
        $task = factory(WarehouseStorageRobotTask::class)->create([
            'source_type' => WarehouseStorageRobotTask::SOURCE_ROBOT_OUTBOUND_RACK_COMMODITIES_TRANSFER,
            'source_id' => $order->id,
            'commodity_id' => $commodity->id,
            'count' => 9,
            'user_id' => $commodity->user_id
        ]);

        $this->adminSignIn()->postJson(
            route("admin.robot.robot-transfer-stocktake"),
            [
                'source_id' => $task->id,
                'source_type' => WarehouseEntriesStocktake::SOURCE_TYPE_ROBOTTRANSFER,
                'commodities' => [
                    [
                        'id' => $commodity->id,
                        'bin_id' => $bin->id,
                        'count' => $task->count,
                        'unqualified_count' => 0,
                    ]
                ],
                'tote_id' => $tote->id,
            ]
        )->assertStatus(200);
        $this->assertEquals(1, RobotPutawayJob::count());
        $this->assertEquals(1, RobotPutawayJobTask::count());
        $this->assertEquals(1, WarehouseEntriesStocktake::count());
    }

    /**
     * 请求机器人补货已清点任务上架 - 成功
     * @group Robots
     */
    public function testGetRobotPutawayJobTransferDoPutawaySuccess()
    {
        Queue::fake();
        $userId = 80000;

        $order = factory(OutboundOrder::class)->create([
            'user_id' => $userId,
            'warehouse_id' => 1
        ]);
        $stock = factory(WarehouseEntriesStocktake::class)->create([
            'source_id' => $order->id,
            'source' => WarehouseEntriesStocktake::SOURCE_TYPE_ROBOTTRANSFER,
            'is_robot_job' => true
        ]);
        $job = factory(RobotPutawayJob::class)->create([
            'stocktake_id' => $stock->id,
        ]);
        factory(RobotPutawayJobTask::class)->create([
            'job_id' => $job->id,
        ]);

        $this->adminSignIn()->putJson(
            route("admin.robot.robot-transfer-do-put-away-job"),
            ['stocktake_id' => $stock->id]
        )->assertStatus(200);
        Queue::assertPushedOn('robot', BackendTaskProcessJob::class);
        $btask = BackendTask::first();
        $this->assertEquals(BTaskRobotTransferPutawayJobConfirm::TYPE, $btask->type);
    }
    /**
     * 请求机器人补货已清点任务取消上架 - 成功
     * @group Robots
     */
    public function testGetRobotPutawayJobTransferCancelPutawaySuccess()
    {
        Queue::fake();
        $userId = 80000;
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $userId,
            'warehouse_id' => 1
        ]);
        $stock = factory(WarehouseEntriesStocktake::class)->create([
            'source_id' => $order->id,
            'source' => WarehouseEntriesStocktake::SOURCE_TYPE_ROBOTTRANSFER,
            'is_robot_job' => true
        ]);
        $job = factory(RobotPutawayJob::class)->create([
            'stocktake_id' => $stock->id,
        ]);
        factory(RobotPutawayJobTask::class)->create([
            'job_id' => $job->id,
        ]);

        $this->adminSignIn()->putJson(
            route("admin.robot.robot-transfer-cancel-put-away-job"),
            ['stocktake_id' => $stock->id]
        )->assertStatus(200);
        Queue::assertPushedOn('robot', BackendTaskProcessJob::class);
        $btask = BackendTask::first();
        $this->assertEquals(BTaskRobotTransferPutawayJobCancel::TYPE, $btask->type);
    }
}
