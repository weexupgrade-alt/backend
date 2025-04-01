<?php

namespace Tests\Feature\Admin;

use App\Models\HybridPickingOrderJob;
use App\Models\HybridPickingOrderJobTask;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

class HybridPickingOrderJobsControllerTest extends FeatureTestCase
{
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    /**
     * 获取混合拣货任务列表 - 成功
     * @group Hybrid
     */
    public function testOutboundOrderJobsListSuccess()
    {
        $job = factory(HybridPickingOrderJob::class)->create();
        $job->tote_sn = $job->tote->tote_sn;
        $job->robot_sn = $job->robot->robot_sn;
        $job->save();
        $task = factory(HybridPickingOrderJobTask::class)->create([
            'job_id' => $job->id,
        ]);
        $query_list = ['id', 'state','job_method','warehouse_id','admin_id','robot_id', 'robot_sn','tote_id', 'tote_sn', 'batch_id', 'orderId', 'barcodeOrSku', 'bin_id', 'label_sn', 'withTrashed', 'filterFailed'];
        foreach ($query_list as $key) {
            $queryData = [
                $key => (string)$job->{$key}
            ];

            if ('orderId' == $key) {
                $queryData = [
                    $key => (string)$task->order_sn
                ];
            }

            if ('barcodeOrSku' == $key) {
                $queryData = [
                    $key => (string)$task->item_no
                ];
            }

            if ('withTrashed' == $key) {
                $queryData = [
                    $key => false
                ];
            }

            if ('filterFailed' == $key) {
                $queryData = [
                    $key => true
                ];
            }

            $response = $this->adminSignIn()->get(
                route("admin.hybrid-picking.order-jobs.index", $queryData),
            );

            $response->assertStatus(200);

            if ('filterFailed' != $key) {
                $response->assertSee($job->id)
                ->assertSee($task->id);
            }
        }
        // 测试时间查询
        $dateStart = Carbon::now()->subDays(1)->format('Y-m-d');
        $dateEnd = Carbon::now()->addDays(1)->format('Y-m-d');
        $this->adminSignIn()->get(
            route("admin.hybrid-picking.order-jobs.index", ['job_date' => $dateStart . ' - ' . $dateEnd]),
        )->assertStatus(200)
        ->assertSee($job->id)
        ->assertSee($task->id);
    }

    /**
     * 获取混合拣货子任务列表 - 成功
     * @group Hybrid
     */
    public function testOutboundOrderJobTasksListSuccess()
    {
        $task = factory(HybridPickingOrderJobTask::class)->create();
        $query_list = ['id', 'state','task_type','job_id','container_id','storage_area','item_no','item_upc', 'withTrashed', 'batchId'];
        foreach ($query_list as $key) {
            $queryData = [
                $key => (string)$task->{$key}
            ];

            if ('withTrashed' == $key) {
                $queryData = [
                    $key => false
                ];
            }

            if ('batchId' == $key) {
                $queryData = [
                    $key => $task->job->batch_id
                ];
            }
            $this->adminSignIn()->get(
                route("admin.hybrid-picking.order-jobs.task", $queryData),
            )->assertStatus(200)
            ->assertSee($task->id);
        }
        // 测试时间查询
        $dateStart = Carbon::now()->subDays(1)->format('Y-m-d');
        $dateEnd = Carbon::now()->addDays(1)->format('Y-m-d');
        $this->adminSignIn()->get(
            route("admin.hybrid-picking.order-jobs.task", ['created_at' => $dateStart . ' - ' . $dateEnd]),
        )->assertStatus(200)
        ->assertSee($task->id);
    }
}
