<?php

namespace Tests\Feature\Admin;

use App\Models\HybridPickingOrderJob;
use App\Models\HybridPickingOrderJobTask;
use App\Services\HybridPicking\OrderJobService;
use App\Models\RobotToteBin;
use App\Models\RobotTote;
use App\Warehouse;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\FeatureTestCase;

class ScanToteControllerTest extends FeatureTestCase
{
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $warehouse = Warehouse::find(1);
        $warehouse->has_hybrid_picking = true;
        $warehouse->save();
    }

    /**
     * 获取混合拣货任务状态 - 成功
     * @group Hybrid
     */
    public function testOrderJobStatusSuccess()
    {
        $job = factory(HybridPickingOrderJob::class)->create(
            ['state' => HybridPickingOrderJob::STATE_CREATED]
        );
        $job->warehouse_id = 1;
        $job->tote_sn = $job->tote->tote_sn;
        $job->robot_sn = $job->robot->robot_sn;
        $job->tote_type = 'X1';
        $job->save();
        $task = factory(HybridPickingOrderJobTask::class)->create([
            'job_id' => $job->id,
        ]);
        $response = $this->adminSignIn()->get(
            route("admin.hybrid-picking.order-job-status", ['warehouse_id' => $job->warehouse_id]),
        );
        $response->assertStatus(200);
        $response->assertJsonFragment(['total' => 1]);
        $response->assertJsonFragment(["tote_type" => "X1", "total" => 1]);
    }

    /**
     * 扫描料箱-领取拣货任务 - 成功
     * @group Hybrid
     */
    public function testGetOrderJobSuccess()
    {
        $job = factory(HybridPickingOrderJob::class)->create(
            ['state' => HybridPickingOrderJob::STATE_CREATED]
        );

        $task = factory(HybridPickingOrderJobTask::class)->create([
            'job_id' => $job->id,
            'item_length' => 1,
            'item_height' => 1,
            'item_width' => 1,
        ]);

        $task2 = factory(HybridPickingOrderJobTask::class)->create([
            'job_id' => $job->id,
            'item_length' => 2,
            'item_height' => 2,
            'item_width' => 2,
        ]);

        $tote = factory(RobotTote::class)->create([
            'tote_sn' => 'X1001',
            'warehouse_id' => 1,
        ]);
        $toteBin = factory(RobotToteBin::class)->create([
            'tote_id' => $tote->id,
            'label_sn' => 'X1001',
            'warehouse_id' => 1,
        ]);

        $job->warehouse_id = 1;
        $job->tote_sn = $job->tote->tote_sn;
        $job->robot_sn = $job->robot->robot_sn;
        $job->tote_type = 'X1';
        $job->save();

        $orderJobService = new OrderJobService();
        $orderJobService->setWarehouse(Warehouse::find(1));
        $orderJobService->addJob($job); // 模拟添加任务到队列

        $response = $this->adminSignIn()->get(
            route("admin.hybrid-picking.get-order-job", ['warehouse_id' => $job->warehouse_id, 'tote_sn' => "X1001"]),
        );
        $response->assertStatus(200);
        $response->assertJsonFragment(['tote_sn' => 'X1001']);
        $response->assertJsonFragment(['tote_type' => 'X1']);
    }

    /**
     * 扫描料箱-领取拣货任务 - 失败
     * @group Hybrid
     */
    public function testGetOrderJobFailed()
    {

        factory(RobotTote::class)->create([
            'tote_sn' => 'X1001',
            'warehouse_id' => 1,
        ]);

        $response = $this->adminSignIn()->get(
            route("admin.hybrid-picking.get-order-job", ['warehouse_id' => 1, 'tote_sn' => "X1001"]),
        );
        $response->assertStatus(422);
        $response->assertJsonFragment(['message' => '没有可分配的拣货任务']);
    }
}
