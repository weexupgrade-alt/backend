<?php

namespace Tests\Feature\Admin;

use Carbon\Carbon;
use Tests\FeatureTestCase;
use App\Models\RobotOrderJob;
use App\Models\RobotOrderJobTask;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;

class RobotOrderJobsControllerTest extends FeatureTestCase
{
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    /**
     * 获取机器人拣货任务列表 - 成功
     * @group Robots
     */
    public function testRobotOrderJobsListSuccess()
    {
        $job = factory(RobotOrderJob::class)->create();
        $job->tote_sn = $job->tote->tote_sn;
        $job->robot_sn = $job->robot->robot_sn;
        $job->save();
        $task = factory(RobotOrderJobTask::class)->create([
            'job_id' => $job->id,
        ]);
        $query_list = ['state','job_method','warehouse_id','admin_id','robot_id', 'robot_sn','tote_id', 'tote_sn', 'batch_id', 'orderId', 'sku', 'barcode'];
        foreach ($query_list as $key) {
            $queryData = [
                $key => (string)$job->{$key}
            ];

            if ('orderId' == $key) {
                $queryData = [
                    $key => (string)$task->order_sn
                ];
            }

            if ('sku' == $key) {
                $queryData = [
                    $key => (string)$task->item_no
                ];
            }

            if ('barcode' == $key) {
                $queryData = [
                    $key => (string)$task->item_upc
                ];
            }

            $this->adminSignIn()->get(
                route("admin.robot.robot-order-jobs.index", $queryData),
            )->assertStatus(200)
            ->assertSee($job->id)
            ->assertSee($task->id);
        }
        // 测试时间查询
        $dateStart = Carbon::now()->subDays(1)->format('Y-m-d');
        $dateEnd = Carbon::now()->addDays(1)->format('Y-m-d');
        $this->adminSignIn()->get(
            route("admin.robot.robot-order-jobs.index", ['job_date' => $dateStart . ' - ' . $dateEnd]),
        )->assertStatus(200)
        ->assertSee($job->id)
        ->assertSee($task->id);
    }
    /**
     * 获取机器人拣货子任务列表 - 成功
     * @group Robots
     */
    public function testRobotOrderJobTasksListSuccess()
    {
        $task = factory(RobotOrderJobTask::class)->create();
        $query_list = ['state','task_type','job_id','container_id','storage_area','item_no','item_upc'];
        foreach ($query_list as $key) {
            $this->adminSignIn()->get(
                route("admin.robot.robot-order-jobs.task", [$key => (string)$task->{$key}]),
            )->assertStatus(200)
            ->assertSee($task->id);
        }
        // 测试时间查询
        $dateStart = Carbon::now()->subDays(1)->format('Y-m-d');
        $dateEnd = Carbon::now()->addDays(1)->format('Y-m-d');
        $this->adminSignIn()->get(
            route("admin.robot.robot-order-jobs.task", ['created_at' => $dateStart . ' - ' . $dateEnd]),
        )->assertStatus(200)
        ->assertSee($task->id);
    }
}
