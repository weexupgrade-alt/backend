<?php

namespace Tests\Feature\Admin;

use App\BackendTask;
use App\Commodity;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\InboundOrderStocktake;
use App\InboundOrderStocktakeItem;
use App\InventoryLog;
use App\Jobs\BackendTaskProcessJob;
use App\Models\Robot;
use App\Models\RobotEventLog;
use App\Models\RobotPutawayJob;
use App\Models\RobotPutawayJobTask;
use App\Models\RobotTote;
use App\Models\RobotToteBin;
use App\Models\WarehouseStorageRobotTask;
use App\OrderItem;
use App\OutboundOrder;
use App\Services\Business\BackendTask\BTaskRobotTransferPutawayJobCancel;
use App\Services\Business\BackendTask\BTaskRobotTransferPutawayJobConfirm;
use App\Services\Business\BackendTask\BTaskRobotWarehouseEntryPutawayJobCancel;
use App\Services\Business\BackendTask\BTaskRobotWarehouseEntryPutawayJobConfirm;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use App\WarehouseStorageHistory;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\old\FeatureTestCase;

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
        $job = factory(RobotPutawayJob::class)->create([
            'order_sn' => 'testordersn'
        ]);
        $task = factory(RobotPutawayJobTask::class)->create([
            'job_id' => $job->id,
            'item_upc' => 'testupc123'
        ]);
        $query_list = ['id', 'source_type','order_sn','warehouse_id','admin_id','robot_id','tote_id','stocktake_id'];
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
        // 测试查询tote_sn
        $this->adminSignIn()->get(
            route("admin.robot.robot-putaway-jobs.index", ['tote_sn' => $job->tote->tote_sn]),
        )->assertStatus(200)
        ->assertSee($job->id)
        ->assertSee($task->id);
        // 测试查询Barcode(item_upc)
        $this->adminSignIn()->get(
            route("admin.robot.robot-putaway-jobs.index", ['sku_or_barcode' => $task->item_upc]),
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
        // 可以看到最新的 eventLog 详情
        $requestEvent = factory(RobotEventLog::class)->create([
            'jobable_id' => $job->id,
            'jobable_type' => RobotPutawayJob::class,
            'originator' => 'ZIPTO',
            'event_result' => $this->faker->word()
        ]);
        $callbackEvent = factory(RobotEventLog::class)->create([
            'jobable_id' => $job->id,
            'jobable_type' => RobotPutawayJob::class,
            'originator' => 'LOCUS',
            'request_id' => null,
            'event_result' => $this->faker->word()
        ]);
        $query_list = ['id','stocktake_id'];
        foreach ($query_list as $key) {
            $this->adminSignIn()->get(
                route("admin.robot.robot-putaway-job.detail", [$key => (string)$job->{$key}]),
            )->assertStatus(200)
            ->assertSee($job->id)
            ->assertSee($task->id)
            ->assertJsonFragment(['last_request_event' => $requestEvent->event_result])
            ->assertJsonFragment(['last_callback_event' => $callbackEvent->event_result]);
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
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        $entry->state = InboundOrder::STATE_ON_SHELVES;
        $entry->save();
        $entryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $entryBox->id,
        ]);
        $entryBox2 = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity2->id,
            'box_id' => $entryBox2->id,
        ]);

        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $entry->warehouse_id,
            'sorting_count' => 0
        ]);

        // 构建储位信息, entryBox 有上架信息， entryBox2 没有
        $storage = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $entry->warehouse_id,
            'storage_area' => Warehouse::AREA_RACK,
            'release_at' => null,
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

        factory(WarehouseStorageBoxCommodity::class)->create([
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
        $this->adminSignIn()->getJson(
            route(
                "admin.robot.robot-warehouse-entry-search",
                ['id' => $entry->entryId]
            )
        )->assertStatus(200)
        ->assertSee('warehouseStorage')
        ->assertJsonFragment(['canUseRobot' => true])
        ->assertJsonMissing(['canUseRobot' => false]);

        // 订单所属仓库与当前登录用户仓库不一致
        $entry->warehouse_id = $entry->warehouse_id + 1;
        $entry->save();

        $response = $this->adminSignIn()->getJson(
            route(
                "admin.robot.robot-warehouse-entry-search",
                ['id' => $entry->entryId]
            )
        );
        $response->assertStatus(422)
            ->assertExactJson([
                'message' => '订单所属仓库与当前登录管理员的仓库不一致，禁止操作',
                'code' => 422,
            ]);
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
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        $entry->state = InboundOrder::STATE_ON_SHELVES;
        $entry->save();
        $entryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
        ]);
        factory(InboundOrderBoxItem::class)->create([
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
     * 搜索机器人头程单时获取是否可以使用机器人 - 搜索的BOX无可用储位
     * @group Robots
     */
    public function testRobotWarehouseEntrySearchBoxIdFail()
    {
        $userId = 80000;
        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId
        ]);
        $commodity2 = factory(Commodity::class)->create([
            'user_id' => $userId
        ]);
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        $entry->state = InboundOrder::STATE_ON_SHELVES;
        $entry->save();
        $entryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $entryBox->id,
        ]);
        $entryBox2 = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity2->id,
            'box_id' => $entryBox2->id,
        ]);

        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $entry->warehouse_id,
            'sorting_count' => 0
        ]);

        // 构建储位信息, entryBox 有上架信息， entryBox2 没有
        $storage = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $entry->warehouse_id,
            'storage_area' => Warehouse::AREA_RACK,
            'release_at' => null,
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

        factory(WarehouseStorageBoxCommodity::class)->create([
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
        // 搜索无可用储位的商品
        $formEntryId = $entry->entryId . '.' . $entryBox2->boxId;
        $this->adminSignIn()->getJson(
            route(
                "admin.robot.robot-warehouse-entry-search",
                ['id' => $formEntryId]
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
        $warehouseEntry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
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
            'user_id' => $userId,
            'need_measure' => false,
        ]);
        // 已上架数据
        $onShelfEntry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
            'entry_type' => InboundOrder::TYPE_FULL,
            'load_type' => InboundOrder::LOAD_TYPE_FLOOR,
        ]);
        $onShelfEntryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $onShelfEntry->id,
            'boxId' => 1,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $onShelfEntryBox->id,
        ]);
        $onShelfEntry->changeState(InboundOrder::STATE_ON_SHELVES);
        // 已上架数据结束
        $entry = factory(InboundOrder::class)->create([
            'user_id' => $userId,
            'warehouse_id' => 1,
            'container_standard' => '20GP',
            'entry_type' => InboundOrder::TYPE_FULL,
            'load_type' => InboundOrder::LOAD_TYPE_FLOOR,
        ]);
        $entryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
        ]);
        $entryBoxItem = factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $entryBox->id,
            'count' => 80,
            'unqualified_count' => 0
        ]);
        $bin = factory(RobotToteBin::class)->create();
        $bin2 = factory(RobotToteBin::class)->create();
        $tote = factory(RobotTote::class)->create();

        // 构建储位信息
        $storage = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $entry->warehouse_id,
            'storage_area' => Warehouse::AREA_RACK,
            'release_at' => null,
        ]);

        $box = factory(WarehouseStorageBox::class)->create([
            'container_id' => $storage->id,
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
            'box_id' => $box->id,
        ]);
        $unQualifiedCount = $this->faker->numberBetween(1, $entryBoxItem->count);

        $this->adminSignIn()->postJson(
            route("admin.robot.robot-warehouse-entry-stocktake"),
            [
                'source_id' => $entry->id,
                'source_type' => InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
                'container_standard' => $entry->container_standard,
                'has_live_unloading_charge' => $entry->has_live_unloading_charge,
                'loadType' => InboundOrder::LOAD_TYPE_PALLET,
                'commodities' => [
                    // 分两次清点同一商品，放在不同料箱
                    [
                        'length' => $commodity->length,
                        'width' => $commodity->width,
                        'height' => $commodity->height,
                        'weight' => $commodity->weight,
                        'box_id' => $this->faker->text(2500),
                        'id' => $commodity->id,
                        'bin_id' => $bin->id,
                        'count' => $entryBoxItem->count / 2,
                        'unqualified_count' => 0,
                    ],
                    // 分两次清点同一商品，清点数量为头程总数量的一半
                    [
                        'length' => $commodity->length,
                        'width' => $commodity->width,
                        'height' => $commodity->height,
                        'weight' => $commodity->weight,
                        'id' => $commodity->id,
                        'bin_id' => $bin2->id,
                        'count' => $entryBoxItem->count / 2,
                        'unqualified_count' => $unQualifiedCount,
                    ],
                ],
                'tote_id' => $tote->id,
            ]
        )->assertStatus(200);

        // 相同产品放在不同料箱，创建两个机器人 task
        $this->assertEquals(1, RobotPutawayJob::count());
        $this->assertEquals(2, RobotPutawayJobTask::count());
        // 相同产品放在不同料箱
        $this->assertEquals(1, InboundOrderStocktake::count());
        $this->assertEquals(2, InboundOrderStocktakeItem::count());
        // 不合格数量
        $this->assertEquals($unQualifiedCount, $entryBoxItem->refresh()->unqualified_count);
        // 超长box_id
        $stocktakeItem = InboundOrderStocktakeItem::first();
        $this->assertEquals(2000, mb_strlen($stocktakeItem->box_id));

        // 装载类型是否修改成功
        $this->assertEquals(InboundOrder::LOAD_TYPE_PALLET, $entry->refresh()->load_type);
    }
    /**
     * 创建机器人上架清点任务 - 拆分清点密集区储位成功
     * @group Robots
     */
    public function testMakeRobotPutawayJobSplitWarehouseStorageSuccess()
    {
        $userId = 80000;
        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId,
            'need_measure' => false,
        ]);
        // 已上架数据
        $onShelfEntry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        $onShelfEntryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $onShelfEntry->id,
            'boxId' => 1,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $onShelfEntryBox->id,
        ]);
        $onShelfEntry->changeState(InboundOrder::STATE_ON_SHELVES);
        // 已上架数据结束
        $entry = factory(InboundOrder::class)->create([
            'user_id' => $userId,
            'warehouse_id' => 1,
            'container_standard' => '20GP'
        ]);
        $entryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
        ]);
        $entryBoxItem = factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $entryBox->id,
            'count' => 100,
            'unqualified_count' => 0
        ]);
        $bin = factory(RobotToteBin::class)->create();
        $bin2 = factory(RobotToteBin::class)->create();
        $tote = factory(RobotTote::class)->create();

        // 构建储位信息
        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $entry->warehouse_id,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $storage = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $entry->warehouse_id,
            'storage_area' => Warehouse::AREA_RACK,
            'release_at' => null,
        ]);

        $box = factory(WarehouseStorageBox::class)->create([
            'container_id' => $storage->id,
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
            'box_id' => $box->id,
        ]);
        $storageStack = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $entry->warehouse_id,
            'storage_area' => Warehouse::AREA_STACK,
            'release_at' => null,
            'maxcount' => 100
        ]);

        $box1 = factory(WarehouseStorageBox::class)->create([
            'container_id' => $storageStack->id,
        ]);

        factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 10,
            'mounted_count' => 10,
            'user_id' => $commodity->user_id,
            'commodity_id' => $commodity->id,
            'container_id' => $storageStack->container_id,
            'warehouse_id' => $storageStack->warehouse_id,
            'storage_area' => $storageStack->storage_area,
            'released_at' => null,
            'box_id' => $box1->id,
        ]);
        $storageStack2 = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $entry->warehouse_id,
            'storage_area' => Warehouse::AREA_STACK,
            'release_at' => null,
            'maxcount' => 100
        ]);

        $box2 = factory(WarehouseStorageBox::class)->create([
            'container_id' => $storageStack2->id,
        ]);

        factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 10,
            'mounted_count' => 10,
            'user_id' => $commodity->user_id,
            'commodity_id' => $commodity->id,
            'container_id' => $storageStack2->container_id,
            'warehouse_id' => $storageStack2->warehouse_id,
            'storage_area' => $storageStack2->storage_area,
            'released_at' => null,
            'box_id' => $box2->id,
        ]);
        // 构建一个在途机器人数据
        $onTheWayTask = factory(RobotPutawayJobTask::class)->create([
            'commodity_id' => $commodity->id,
            'order_sn' => $entry->entryId,
            'orderable_id' => $entry->id,
            'storage_area' => $storageStack->storage_area,
            'container_id' => $storageStack->container_id,
            'task_qty' => 70,
        ]);
        $onTheWayTask->changeState(RobotPutawayJobTask::STATE_PROCESSING);

        $unQualifiedCount = 3;
        $this->adminSignIn()->postJson(
            route("admin.robot.robot-warehouse-entry-stocktake"),
            [
                'source_id' => $entry->id,
                'source_type' => InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
                'container_standard' => $entry->container_standard,
                'has_live_unloading_charge' => $entry->has_live_unloading_charge,
                'commodities' => [
                    [
                        'length' => $commodity->length,
                        'width' => $commodity->width,
                        'height' => $commodity->height,
                        'weight' => $commodity->weight,
                        'id' => $commodity->id,
                        'bin_id' => $bin->id,
                        'count' => 90,
                        'unqualified_count' => $unQualifiedCount,
                    ],
                    [
                        'length' => $commodity->length,
                        'width' => $commodity->width,
                        'height' => $commodity->height,
                        'weight' => $commodity->weight,
                        'id' => $commodity->id,
                        'bin_id' => $bin2->id,
                        'count' => 10,
                        'unqualified_count' => 0,
                    ],
                ],
                'tote_id' => $tote->id,
            ]
        )->assertStatus(200);

        // 拆分三个机器人任务，放在两个储位
        $tasks = RobotPutawayJobTask::where('state', RobotPutawayJobTask::STATE_CREATED)->get();
        $this->assertEquals(3, count($tasks));
        $stocktakeItems = [];
        $warehouseStorages = [];
        foreach ($tasks as $task) {
            // 一个机器人任务对应一个清点详情
            $stocktakeItems[] = InboundOrderStocktakeItem::find($task->stocktake_item_id);
            $warehouseStorages[] = $task->task_location;
        }
        $stocktakeItems = collect($stocktakeItems)->unique('id');
        $this->assertEquals(2, $stocktakeItems->count());
        $this->assertEquals(2, collect($warehouseStorages)->unique()->count());
        $this->assertEquals($unQualifiedCount, $stocktakeItems->sum('unqualified_count'));
        $this->assertEquals($entryBoxItem->count, $stocktakeItems->sum('count'));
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
        $entry = factory(InboundOrder::class)->create([
            'user_id' => $userId,
            'warehouse_id' => 1,
            'container_standard' => '20GP'
        ]);
        $entryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
        ]);
        $entryBoxItem = factory(InboundOrderBoxItem::class)->create([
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
                'source_type' => InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
                'container_standard' => $entry->container_standard,
                'has_live_unloading_charge' => $entry->has_live_unloading_charge,
                'commodities' => [
                    [
                        'id' => $commodity->id,
                        'bin_id' => $bin->id,
                        'count' => $entryBoxItem->count,
                        'unqualified_count' => 0,
                        'length' => 1,
                        'width' => 1,
                        'height' => 1,
                        'weight' => 1,
                        'confirmed_change' => true
                    ]
                ],
                'tote_id' => $tote->id,
                'robot_id' => $robot->id,
            ]
        )->assertStatus(422)
        ->assertSee('\u6ca1\u6709\u53ef\u7528\u50a8\u4f4d'); // 没有可用储位
        // 没有创建对应数据
        $this->assertEquals(0, RobotPutawayJob::count());
        $this->assertEquals(0, RobotPutawayJobTask::count());
        $this->assertEquals(0, InboundOrderStocktake::count());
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
        $entry = factory(InboundOrder::class)->create([
            'user_id' => $userId,
            'warehouse_id' => 1,
            'container_standard' => '20GP'
        ]);
        $entryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
        ]);
        $entryBoxItem = factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $entryBox->id,
            'count' => 10,
        ]);
        $robot = factory(Robot::class)->create();
        $tote = factory(RobotTote::class)->create();

        // 构建储位信息
        $storage = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $entry->warehouse_id,
            'storage_area' => Warehouse::AREA_RACK,
            'release_at' => null,
        ]);

        $box = factory(WarehouseStorageBox::class)->create([
            'container_id' => $storage->id,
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
            'box_id' => $box->id,
        ]);
        $this->adminSignIn()->postJson(
            route("admin.robot.robot-warehouse-entry-stocktake"),
            [
                'source_id' => $entry->id,
                'source_type' => InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
                'container_standard' => $entry->container_standard,
                'has_live_unloading_charge' => $entry->has_live_unloading_charge,
                'commodities' => [
                    [
                        'id' => $commodity->id,
                        'bin_id' => $this->faker->randomNumber(),
                        'count' => $entryBoxItem->count,
                        'unqualified_count' => 0,
                        'length' => 1,
                        'width' => 1,
                        'height' => 1,
                        'weight' => 1,
                        'confirmed_change' => true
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
        $this->assertEquals(0, InboundOrderStocktake::count());
    }
    /**
     * 创建机器人上架清点任务失败 - 可用上架数量不足
     * @group Robots
     */
    public function testMakeRobotPutawayJobWithInsufficientWarehouseStorageFail()
    {
        $userId = 80000;
        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId
        ]);
        $entry = factory(InboundOrder::class)->create([
            'user_id' => $userId,
            'warehouse_id' => 1,
            'container_standard' => '20GP'
        ]);
        $entryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $entryBox->id,
            'count' => 14,
        ]);
        $robot = factory(Robot::class)->create();
        $tote = factory(RobotTote::class)->create();
        $bin1 = factory(RobotToteBin::class)->create([
            'tote_id' => $tote->id
        ]);
        $bin2 = factory(RobotToteBin::class)->create([
            'tote_id' => $tote->id
        ]);
        // 构建储位信息
        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $entry->warehouse_id,
            'storage_area' => Warehouse::AREA_RACK,
        ]);
        $storage = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $entry->warehouse_id,
            'storage_area' => Warehouse::AREA_RACK,
            'release_at' => null,
        ]);

        $box = factory(WarehouseStorageBox::class)->create([
            'container_id' => $storage->id,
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
            'box_id' => $box->id,
        ]);
        $storageStack = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $entry->warehouse_id,
            'storage_area' => Warehouse::AREA_STACK,
            'release_at' => null,
            'maxcount' => 15
        ]);

        $box1 = factory(WarehouseStorageBox::class)->create([
            'container_id' => $storageStack->id,
        ]);

        factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 10,
            'mounted_count' => 10,
            'user_id' => $commodity->user_id,
            'commodity_id' => $commodity->id,
            'container_id' => $storageStack->container_id,
            'warehouse_id' => $storageStack->warehouse_id,
            'storage_area' => $storageStack->storage_area,
            'released_at' => null,
            'box_id' => $box1->id,
        ]);
        $storageStack2 = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $entry->warehouse_id,
            'storage_area' => Warehouse::AREA_STACK,
            'release_at' => null,
            'maxcount' => 15
        ]);

        $box2 = factory(WarehouseStorageBox::class)->create([
            'container_id' => $storageStack2->id,
        ]);

        factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 10,
            'mounted_count' => 10,
            'user_id' => $commodity->user_id,
            'commodity_id' => $commodity->id,
            'container_id' => $storageStack2->container_id,
            'warehouse_id' => $storageStack2->warehouse_id,
            'storage_area' => $storageStack2->storage_area,
            'released_at' => null,
            'box_id' => $box2->id,
        ]);
        // 构建已清点在途信息
        factory(RobotPutawayJobTask::class)->create([
            'commodity_id' => $commodity->id,
            'order_sn' => $entry->entryId,
            'orderable_id' => $entry->id,
            'storage_area' => $storageStack->storage_area,
            'container_id' => $storageStack->container_id,
            'task_qty' => 1,
        ]);

        $this->adminSignIn()->postJson(
            route("admin.robot.robot-warehouse-entry-stocktake"),
            [
                'source_id' => $entry->id,
                'source_type' => InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
                'container_standard' => $entry->container_standard,
                'has_live_unloading_charge' => $entry->has_live_unloading_charge,
                'commodities' => [
                    [
                        'id' => $commodity->id,
                        'bin_id' => $bin1->id,
                        'count' => 6, // 单个数量小于储位的can_count，总数大于can_count
                        'unqualified_count' => 0,
                        'length' => 1,
                        'width' => 1,
                        'height' => 1,
                        'weight' => 1,
                        'confirmed_change' => true
                    ],
                    [
                        'id' => $commodity->id,
                        'bin_id' => $bin2->id,
                        'count' => 4,
                        'unqualified_count' => 0,
                        'length' => 1,
                        'width' => 1,
                        'height' => 1,
                        'weight' => 1,
                        'confirmed_change' => true
                    ]
                ],
                'tote_id' => $tote->id,
                'robot_id' => $robot->id,
            ]
        )->assertStatus(422)
        ->assertSee('\u53ef\u7528\u4e0a\u67b6\u6570\u91cf\u4e0d\u8db3'); // 可用上架数量不足
        // 没有创建对应数据
    }
    /**
     * 查询机器人上架已清点任务 - 成功
     * @group Robots
     */
    public function testGetRobotPutawayJobStockTakeSuccess()
    {
        $userId = 80000;
        $entry = factory(InboundOrder::class)->create([
            'user_id' => $userId,
            'warehouse_id' => 1,
            'container_standard' => '20GP'
        ]);
        $stock = factory(InboundOrderStocktake::class)->create([
            'source_id' => $entry->id,
            'source' => InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'is_robot_job' => true
        ]);
        $job = factory(RobotPutawayJob::class)->create([
            'stocktake_id' => $stock->id,
        ]);

        $this->adminSignIn()->getJson(
            route(
                "admin.robot.robot-warehouse-entry-get-stock-take",
                [
                    'source_id' => $entry->id,
                    'source_type' => InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
                ]
            )
        )->assertStatus(200)
        ->assertSee($stock->id)
        ->assertSee($job->id);
    }
    /**
     * 查询机器人上架已清点任务 - 空数据
     * @group Robots
     */
    public function testGetRobotPutawayJobStockTakeWithEmptyResponse()
    {
        $userId = 80000;
        $entry = factory(InboundOrder::class)->create([
            'user_id' => $userId,
            'warehouse_id' => 1,
            'container_standard' => '20GP'
        ]);
        $stock = factory(InboundOrderStocktake::class)->create([
            'source_id' => $entry->id,
            'source' => InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'is_robot_job' => false
        ]);
        $this->adminSignIn()->getJson(
            route(
                "admin.robot.robot-warehouse-entry-get-stock-take",
                [
                    'source_id' => $stock->id,
                    'source_type' => InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
                ]
            )
        )->assertStatus(200)
        ->assertJsonFragment(['data' => []]);
    }
    /**
     * 重试机器人上架已清点任务 - 状态错误
     * @group Robots
     */
    public function testRobotPutawayJobRetryFail()
    {
        $job = factory(RobotPutawayJob::class)->create();
        $this->adminSignIn()->putJson(
            route("admin.robot.robot-warehouse-entry-retry-put-away-job"),
            ['job_id' => $job->id ]
        )->assertStatus(422)
        ->assertSeeText('\u975e\u4e0a\u67b6\u5931\u8d25\u7684\u4efb\u52a1\u4e0d\u5141\u8bb8\u91cd\u8bd5'); // 非上架失败的任务不允许重试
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
        $entry = factory(InboundOrder::class)->create([
            'user_id' => $userId,
            'warehouse_id' => 1,
            'container_standard' => '20GP'
        ]);
        $stock = factory(InboundOrderStocktake::class)->create([
            'source_id' => $entry->id,
            'source' => InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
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
        $entry = factory(InboundOrder::class)->create([
            'user_id' => $userId,
            'warehouse_id' => 1,
            'container_standard' => '20GP'
        ]);
        $stock = factory(InboundOrderStocktake::class)->create([
            'source_id' => $entry->id,
            'source' => InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'is_robot_job' => true
        ]);
        $job = factory(RobotPutawayJob::class)->create([
            'stocktake_id' => $stock->id,
        ]);
        $job->state = RobotPutawayJob::STATE_PROCESSING;
        $job->save();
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
     * 请求机器人已清点任务取消上架 - 失败
     * @group Robots
     */
    public function testGetRobotPutawayJobCancelPutawayFail()
    {
        $userId = 80000;
        $entry = factory(InboundOrder::class)->create([
            'user_id' => $userId,
            'warehouse_id' => 1,
            'container_standard' => '20GP'
        ]);
        $stock = factory(InboundOrderStocktake::class)->create([
            'source_id' => $entry->id,
            'source' => InboundOrderStocktake::SOURCE_TYPE_WAREHOUSE_ENTRIES,
            'is_robot_job' => true
        ]);
        $job = factory(RobotPutawayJob::class)->create([
            'stocktake_id' => $stock->id,
        ]);
        $task = factory(RobotPutawayJobTask::class)->create([
            'job_id' => $job->id,
            'orderable_id' => $entry->id,
            'orderable_type' => InboundOrder::class,
        ]);
        $task->state = RobotPutawayJobTask::STATE_COMPLETED;
        $task->save();
        $job->state = RobotPutawayJob::STATE_PROCESSING;
        $job->save();

        $this->adminSignIn()->putJson(
            route("admin.robot.robot-warehouse-entry-cancel-put-away-job"),
            ['stocktake_id' => $stock->id]
        )->assertStatus(422)
        ->assertSee('\u5df2\u6709\u5b50\u4efb\u52a1\u5b8c\u6210\uff0c\u8be5\u4efb\u52a1\u4e0d\u80fd\u53d6\u6d88'); // 已有子任务完成，该任务不能取消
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
        $storage = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'release_at' => null,
        ]);

        $box = factory(WarehouseStorageBox::class)->create([
            'container_id' => $storage->id,
        ]);

        factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 1,
            'mounted_count' => 1,
            'user_id' => $commodity->user_id,
            'commodity_id' => $commodity->id,
            'container_id' => $storage->container_id,
            'warehouse_id' => $storage->warehouse_id,
            'storage_area' => $storage->storage_area,
            'released_at' => null,
            'box_id' => $box->id,
        ]);
        // 密集区储位
        $stack = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK,
            'release_at' => null,
            'take_batch_id' => $this->faker->randomNumber(),
            'take_batch_time' => Carbon::now()->subDay(),
        ]);

        $box1 = factory(WarehouseStorageBox::class)->create([
            'container_id' => $stack->id,
        ]);

        factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $commodity->user_id,
            'commodity_id' => $commodity->id,
            'container_id' => $stack->container_id,
            'warehouse_id' => $stack->warehouse_id,
            'storage_area' => $stack->storage_area,
            'put_on_at' => Carbon::now(),
            'released_at' => null,
            'box_id' => $box1->id,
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
        $storage = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'release_at' => null,
        ]);

        $box = factory(WarehouseStorageBox::class)->create([
            'container_id' => $storage->id,
        ]);

        factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 1,
            'mounted_count' => 1,
            'user_id' => $commodity->user_id,
            'commodity_id' => $commodity->id,
            'container_id' => $storage->container_id,
            'warehouse_id' => $storage->warehouse_id,
            'storage_area' => $storage->storage_area,
            'released_at' => null,
            'box_id' => $box->id,
        ]);
        // 密集区储位
        $stack = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK,
            'release_at' => null,
            'take_batch_id' => $this->faker->randomNumber(),
            'take_batch_time' => Carbon::now()->subDay(),
        ]);

        $box1 = factory(WarehouseStorageBox::class)->create([
            'container_id' => $stack->id,
        ]);

        $stackBatch = factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $commodity->user_id,
            'commodity_id' => $commodity->id,
            'container_id' => $stack->container_id,
            'warehouse_id' => $stack->warehouse_id,
            'storage_area' => $stack->storage_area,
            'put_on_at' => Carbon::now(),
            'released_at' => null,
            'box_id' => $box1->id,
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
            'source_type' => WarehouseStorageRobotTask::SOURCE_ROBOT_OUTBOUND_RACK_COMMODITIES_TRANSFER,
            'status' => WarehouseStorageRobotTask::STATUS_PICKING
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
        $storage = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'release_at' => null,
        ]);

        $box = factory(WarehouseStorageBox::class)->create([
            'container_id' => $storage->id,
        ]);

        factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 1,
            'mounted_count' => 1,
            'user_id' => $commodity->user_id,
            'commodity_id' => $commodity->id,
            'container_id' => $storage->container_id,
            'warehouse_id' => $storage->warehouse_id,
            'storage_area' => $storage->storage_area,
            'released_at' => null,
            'box_id' => $box->id,
        ]);
        // 密集区储位
        $stack = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_STACK,
            'release_at' => null,
            'take_batch_id' => $this->faker->randomNumber(),
            'take_batch_time' => Carbon::now()->subDay(),
        ]);

        $box1 = factory(WarehouseStorageBox::class)->create([
            'container_id' => $stack->id,
        ]);

        $stackBatch = factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 100,
            'mounted_count' => 100,
            'user_id' => $commodity->user_id,
            'commodity_id' => $commodity->id,
            'container_id' => $stack->container_id,
            'warehouse_id' => $stack->warehouse_id,
            'storage_area' => $stack->storage_area,
            'put_on_at' => Carbon::now(),
            'released_at' => null,
            'box_id' => $box1->id,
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
        $task->status = WarehouseStorageRobotTask::STATUS_PICKING;
        $task->save();

        $this->adminSignIn()->postJson(
            route("admin.robot.robot-transfer-stocktake"),
            [
                'source_id' => $task->id,
                'source_type' => InboundOrderStocktake::SOURCE_TYPE_ROBOTTRANSFER,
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
        $this->assertEquals(1, InboundOrderStocktake::count());
        $this->assertEquals(WarehouseStorageRobotTask::STATUS_STOCKING, $task->refresh()->currentState());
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
        $stock = factory(InboundOrderStocktake::class)->create([
            'source_id' => $order->id,
            'source' => InboundOrderStocktake::SOURCE_TYPE_ROBOTTRANSFER,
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
        $stock = factory(InboundOrderStocktake::class)->create([
            'source_id' => $order->id,
            'source' => InboundOrderStocktake::SOURCE_TYPE_ROBOTTRANSFER,
            'is_robot_job' => true
        ]);
        $job = factory(RobotPutawayJob::class)->create([
            'stocktake_id' => $stock->id,
        ]);
        $job->state = RobotPutawayJob::STATE_PROCESSING;
        $job->save();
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
    /**
     * 测试机器人重试完成头程上架作业成功
     * @group Robots/PutawayJobs
     */
    public function testRobotWarehouseEntryRetryPutawayJobSuccess()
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
            'container_id' => mt_rand(77000, 87000),
        ]);
        $box = factory(WarehouseStorageBox::class)->create([
            'container_id' => $storage->id,
        ]);
        factory(WarehouseStorageHistory::class)->create([
            'user_id' => $userId,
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

        // 可重复上架，但不扣费
        $entry->state = InboundOrder::STATE_ON_SHELVES;
        $entry->save();
        // Stocktake 待上架状态
        $stocktake->status = InboundOrderStocktake::STATUS_WAIT_PUT;
        $stocktake->save();
        // Job 上架失败状态
        $job->state = RobotPutawayJob::STATE_SYSTEM_PUTAWAY_FAILED;
        $job->save();
        // Task 处理中状态
        $task->state = RobotPutawayJobTask::STATE_COMPLETED;
        $task->save();
        // 占用料箱
        RobotTote::occupy($job->tote->id, $entry->warehouse_id);
        // 上架前已有数量
        $this->assertEquals($storageCommodity->count, $commodity->totalCountByWarehouse($entry->warehouse_id));
        $this->assertEquals(true, $job->tote->refresh()->occupied);
        // 上架完成后

        $this->adminSignIn()->putJson(
            route("admin.robot.robot-warehouse-entry-retry-put-away-job"),
            ['job_id' => $job->id ]
        )->assertStatus(200);

        $this->assertEquals(RobotPutawayJob::STATE_COMPLETED, $job->refresh()->currentState());
        $this->assertEquals(RobotPutawayJobTask::STATE_COMPLETED, $task->refresh()->currentState());
        $this->assertEquals(InboundOrderStocktake::STATUS_FINISHED, $stocktake->refresh()->currentState());
        $this->assertEquals(false, $job->tote->refresh()->occupied);
        // 上架后总数量
        $exepctCount = $storageCommodity->count + $entryBoxItem->count;
        $this->assertEquals($exepctCount, $commodity->totalCountByWarehouse($entry->warehouse_id));
    }

    /**
     * 搜索机器人头程单时获取是否可以使用机器人 - 条码已修改
     * @group Robots
     */
    public function testRobotWarehouseEntrySearchBarCodeChangedSuccess()
    {
        $userId = 80000;
        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId
        ]);

        $commodity->platformBarCodes = $commodity->barCode . '-changed';
        $commodity->platformSKUs = $commodity->SKU . '-changed';
        $commodity->save();

        $commodity2 = factory(Commodity::class)->create([
            'user_id' => $userId
        ]);
        $entry = factory(InboundOrder::class)->create([
            'warehouse_id' => 1,
        ]);
        $entry->state = InboundOrder::STATE_ON_SHELVES;
        $entry->save();
        $entryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $entryBox->id,
        ]);
        $entryBox2 = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
        ]);
        factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity2->id,
            'box_id' => $entryBox2->id,
        ]);

        $this->commodityWarehouseCreateOrUpdate([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $entry->warehouse_id,
            'sorting_count' => 0
        ]);

        // 构建储位信息, entryBox 有上架信息， entryBox2 没有
        $storage = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $entry->warehouse_id,
            'storage_area' => Warehouse::AREA_RACK,
            'release_at' => null,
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

        factory(WarehouseStorageBoxCommodity::class)->create([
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
        $response = $this->adminSignIn()->getJson(
            route(
                "admin.robot.robot-warehouse-entry-search",
                ['id' => $entry->entryId]
            )
        );
        $response->assertStatus(200)
        ->assertSee('warehouseStorage')
        ->assertJsonFragment(['canUseRobot' => true])
        ->assertJsonMissing(['canUseRobot' => false]);

        $response->assertSee($commodity->platformBarCodes);
        $response->assertSee($commodity->platformSKUs);
        $response->assertSee('old_barCode');
        $response->assertSee('old_SKU');
    }
}
