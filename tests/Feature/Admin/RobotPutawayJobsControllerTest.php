<?php

namespace Tests\Feature\Admin;

use Carbon\Carbon;
use Tests\FeatureTestCase;
use App\Models\RobotPutawayJobs;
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
}
