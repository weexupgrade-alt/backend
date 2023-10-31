<?php

namespace Tests\Feature\Admin;

use Carbon\Carbon;
use App\Commodity;
use App\Warehouse;
use App\Models\Robots;
use App\WarehouseEntry;
use App\WarehousesStorage;
use App\Models\RobotTotes;
use Tests\FeatureTestCase;
use App\WarehouseEntryBox;
use App\Models\RobotToteBins;
use App\WarehouseEntryBoxItem;
use App\Models\RobotPutawayJobs;
use App\WarehouseEntriesStocktake;
use App\WarehousesStorageCommodity;
use Database\Seeders\TestingSeeder;
use App\Models\RobotPutawayJobTasks;
use Illuminate\Foundation\Testing\WithFaker;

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
    public function testRobotPutawayJobsListSuccess()
    {
        $job = factory(RobotPutawayJobs::class)->create();
        $task = factory(RobotPutawayJobTasks::class)->create([
            'job_id' => $job->id,
        ]);
        $query_list = ['event_type','warehouse_id','admin_id','robot_id','tote_id'];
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
    }
    /**
     * 获取机器人上架子任务列表 - 成功
     * @group Robots
     */
    public function testRobotPutawayJobTasksListSuccess()
    {
        $task = factory(RobotPutawayJobTasks::class)->create();
        $query_list = ['event_action','task_type','job_id','container_id','storage_area','item_no','item_upc'];
        foreach ($query_list as $key) {
            $this->adminSignIn()->get(
                route("admin.robot.robot-putaway-jobs.task", [$key => (string)$task->{$key}]),
            )->assertStatus(200)
            ->assertSee($task->id);
        }
        // 测试时间查询
        $dateStart = Carbon::now()->subDays(1)->format('Y-m-d');
        $dateEnd = Carbon::now()->addDays(1)->format('Y-m-d');
        $this->adminSignIn()->get(
            route("admin.robot.robot-putaway-jobs.task", ['created_at' => $dateStart . ' - ' . $dateEnd]),
        )->assertStatus(200)
        ->assertSee($task->id);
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
        $bin = factory(RobotToteBins::class)->create();
        $robot = factory(Robots::class)->create();
        $tote = factory(RobotTotes::class)->create();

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
                'robot_id' => $robot->id,
            ]
        )->assertStatus(200);
        $this->assertEquals(1, RobotPutawayJobs::count());
        $this->assertEquals(1, RobotPutawayJobTasks::count());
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
        $bin = factory(RobotToteBins::class)->create();
        $robot = factory(Robots::class)->create();
        $tote = factory(RobotTotes::class)->create();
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
        )->assertStatus(400)
        ->assertSee('选中的商品没有可用储位');
        // 没有创建对应数据
        $this->assertEquals(0, RobotPutawayJobs::count());
        $this->assertEquals(0, RobotPutawayJobTasks::count());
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
        $robot = factory(Robots::class)->create();
        $tote = factory(RobotTotes::class)->create();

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
        )->assertStatus(400)
        ->assertSee('未找到料箱格');
        // 没有创建对应数据
        $this->assertEquals(0, RobotPutawayJobs::count());
        $this->assertEquals(0, RobotPutawayJobTasks::count());
        $this->assertEquals(0, WarehouseEntriesStocktake::count());
    }
}
