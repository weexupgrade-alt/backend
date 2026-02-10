<?php

namespace Tests\Feature\Http\Controllers\HybridPicking;

use App\Models\HybridPickingOrderJob;
use App\Models\HybridPickingOrderJobTask;
use App\Models\RobotTote;
use App\Models\RobotToteBin;
use App\Services\HybridPicking\OrderJobService;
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
        $this->mockUserPanel([]);
        $warehouse = Warehouse::find(1);
        $warehouse->has_hybrid_picking = true;
        $warehouse->save();
    }

    // @codingStandardsIgnoreStart
    /**
     * 获取混合拣货任务状态 - 成功
     * @group Hybrid
     */
    public function testOrderJobStatusSuccess()
    {
        $job = factory(HybridPickingOrderJob::class)->create(
            ['state' => HybridPickingOrderJob::STATE_WAITING_FOR_PICKING]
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
            ['state' => HybridPickingOrderJob::STATE_WAITING_FOR_PICKING]
        );

        $task = factory(HybridPickingOrderJobTask::class)->create([
            'job_id' => $job->id,
            'item_length' => 1,
            'item_height' => 1,
            'item_width' => 1,
            'state' => HybridPickingOrderJobTask::STATE_CREATED
        ]);

        $task->commodity->platformBarCodes = 'IMOLDBARCODE,IMALSOOLDBARCODE';
        $task->commodity->save();

        $task2 = factory(HybridPickingOrderJobTask::class)->create([
            'job_id' => $job->id,
            'item_length' => 2,
            'item_height' => 2,
            'item_width' => 2,
            'state' => HybridPickingOrderJobTask::STATE_CREATED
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

        $response->assertJsonFragment([
            'old_barcodes' => $task->commodity->platformBarCodes,
        ]);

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

    /**
     * 测试动态任务模式 - 成功分配任务
     * @group Hybrid
     */
    public function testNewOrderJobsWithDynamicJobsSuccess()
    {
        // 创建 X1 类型料箱（动态任务模式）
        $tote = factory(RobotTote::class)->create([
            'tote_sn' => 'X1001',
            'warehouse_id' => 1,
        ]);

        // 创建料箱格子
        $toteBin = factory(RobotToteBin::class)->create([
            'tote_id' => $tote->id,
            'label_sn' => 'X1001',
            'warehouse_id' => 1,
        ]);

        // 创建多个拣货任务
        $jobs = [];
        for ($i = 0; $i < 5; $i++) {
            $job = factory(HybridPickingOrderJob::class)->create([
                'state' => HybridPickingOrderJob::STATE_WAITING_FOR_PICKING,
                'warehouse_id' => 1,
                'tote_type' => 'X1',
                'job_method' => 'SINGLE'
            ]);

            factory(HybridPickingOrderJobTask::class)->create([
                'job_id' => $job->id,
                'warehouse_id' => 1,
                'state' => HybridPickingOrderJobTask::STATE_CREATED,
                'item_length' => 10,
                'item_width' => 10,
                'item_height' => 10,
                'task_qty' => 1
            ]);

            $jobs[] = $job;
        }

        $response = $this->adminSignIn()->get(
            route("admin.hybrid-picking.get-order-job", ['warehouse_id' => 1, 'tote_sn' => "X1001"]),
        );

        $response->assertStatus(200);

        // 验证任务状态已更新为 PROCESSING
        $this->assertDatabaseHas('hybrid_picking_order_jobs', [
            'tote_sn' => 'X1001',
            'state' => HybridPickingOrderJob::STATE_PROCESSING
        ]);
    }

    /**
     * 测试动态任务模式 - 无可分配任务
     * @group Hybrid
     */
    public function testNewOrderJobsWithDynamicJobsNoTasks()
    {
        // 创建 X1 类型料箱（动态任务模式）
        $tote = factory(RobotTote::class)->create([
            'tote_sn' => 'X1001',
            'warehouse_id' => 1,
        ]);

        factory(RobotToteBin::class)->create([
            'tote_id' => $tote->id,
            'label_sn' => 'X1001',
            'warehouse_id' => 1,
        ]);

        // 不创建任何拣货任务

        $response = $this->adminSignIn()->get(
            route("admin.hybrid-picking.get-order-job", ['warehouse_id' => 1, 'tote_sn' => "X1001"]),
        );

        $response->assertStatus(422);
        $response->assertJsonFragment(['message' => '没有可分配的拣货任务']);
    }

    /**
     * 测试固定任务模式 - 成功分配任务
     * @group Hybrid
     */
    public function testNewOrderJobsWithFixedJobsSuccess()
    {
        // 创建 X3 类型料箱（固定任务模式）
        $tote = factory(RobotTote::class)->create([
            'tote_sn' => 'X3001',
            'warehouse_id' => 1,
        ]);

        // 创建多个料箱格子
        $toteBins = [];
        for ($i = 0; $i < 3; $i++) {
            $toteBins[] = factory(RobotToteBin::class)->create([
                'tote_id' => $tote->id,
                'label_sn' => 'X3001_' . $i,
                'warehouse_id' => 1,
            ]);
        }

        // 创建拣货任务并添加到队列
        $orderJobService = new OrderJobService();
        $orderJobService->setWarehouse(Warehouse::find(1));

        for ($i = 0; $i < 3; $i++) {
            $job = factory(HybridPickingOrderJob::class)->create([
                'state' => HybridPickingOrderJob::STATE_WAITING_FOR_PICKING,
                'warehouse_id' => 1,
                'tote_type' => 'X3',
                'job_method' => 'STANDARD'
            ]);

            factory(HybridPickingOrderJobTask::class)->create([
                'job_id' => $job->id,
                'warehouse_id' => 1,
                'state' => HybridPickingOrderJobTask::STATE_CREATED,
                'item_length' => 5,
                'item_width' => 5,
                'item_height' => 5,
                'task_qty' => 1
            ]);

            $orderJobService->addJob($job);
        }

        $response = $this->adminSignIn()->get(
            route("admin.hybrid-picking.get-order-job", ['warehouse_id' => 1, 'tote_sn' => "X3001"]),
        );

        $response->assertStatus(200);

        // 验证任务状态已更新为 PROCESSING
        $this->assertDatabaseHas('hybrid_picking_order_jobs', [
            'tote_sn' => 'X3001',
            'state' => HybridPickingOrderJob::STATE_PROCESSING
        ]);
    }

    /**
     * 测试固定任务模式 - 部分格子获取到任务
     * @group Hybrid
     */
    public function testNewOrderJobsWithFixedJobsPartialSuccess()
    {
        // 创建 X3 类型料箱（固定任务模式）
        $tote = factory(RobotTote::class)->create([
            'tote_sn' => 'X3002',
            'warehouse_id' => 1,
        ]);

        // 创建多个料箱格子
        for ($i = 0; $i < 3; $i++) {
            factory(RobotToteBin::class)->create([
                'tote_id' => $tote->id,
                'label_sn' => 'P3002_' . $i,
                'warehouse_id' => 1,
            ]);
        }

        // 只创建一个拣货任务
        $orderJobService = new OrderJobService();
        $orderJobService->setWarehouse(Warehouse::find(1));

        $job = factory(HybridPickingOrderJob::class)->create([
            'state' => HybridPickingOrderJob::STATE_WAITING_FOR_PICKING,
            'warehouse_id' => 1,
            'tote_type' => 'X3',
            'job_method' => 'STANDARD'
        ]);

        factory(HybridPickingOrderJobTask::class)->create([
            'job_id' => $job->id,
            'warehouse_id' => 1,
            'state' => HybridPickingOrderJobTask::STATE_CREATED,
            'item_length' => 5,
            'item_width' => 5,
            'item_height' => 5,
            'task_qty' => 1
        ]);

        $orderJobService->addJob($job);

        $response = $this->adminSignIn()->get(
            route("admin.hybrid-picking.get-order-job", ['warehouse_id' => 1, 'tote_sn' => "X3002"]),
        );

        $response->assertStatus(200);
        $responseData = $response->json();

        // 验证只分配了一个任务
        $this->assertCount(1, $responseData['data']['order_jobs']);

        // 验证任务状态已更新为 PROCESSING
        $this->assertDatabaseHas('hybrid_picking_order_jobs', [
            'id' => $job->id,
            'state' => HybridPickingOrderJob::STATE_PROCESSING
        ]);
    }

    /**
     * 测试料箱编号格式错误
     * @group Hybrid
     */
    public function testScanToteWithInvalidFormat()
    {
        $response = $this->adminSignIn()->get(
            route("admin.hybrid-picking.get-order-job", ['warehouse_id' => 1, 'tote_sn' => "INVALID001"]),
        );

        $response->assertStatus(422);
        $response->assertJsonFragment(['message' => '料箱编号不存在']);
    }

    /**
     * 测试料箱不存在
     * @group Hybrid
     */
    public function testScanToteNotExists()
    {
        $response = $this->adminSignIn()->get(
            route("admin.hybrid-picking.get-order-job", ['warehouse_id' => 1, 'tote_sn' => "X1999"]),
        );

        $response->assertStatus(422);
        $response->assertJsonFragment(['message' => '料箱编号不存在']);
    }

    /**
     * 测试已绑定任务的料箱
     * @group Hybrid
     */
    public function testGetOrderJobsAlreadyBound()
    {
        // 创建料箱
        $tote = factory(RobotTote::class)->create([
            'tote_sn' => 'X1003',
            'warehouse_id' => 1,
        ]);

        factory(RobotToteBin::class)->create([
            'tote_id' => $tote->id,
            'label_sn' => 'X1003',
            'warehouse_id' => 1,
        ]);

        // 创建已绑定的拣货任务
        $job = factory(HybridPickingOrderJob::class)->create([
            'state' => HybridPickingOrderJob::STATE_PROCESSING,
            'warehouse_id' => 1,
            'tote_sn' => 'X1003',
            'picking_batch_id' => 12345
        ]);

        factory(HybridPickingOrderJobTask::class)->create([
            'job_id' => $job->id,
            'warehouse_id' => 1,
            'state' => HybridPickingOrderJobTask::STATE_PROCESSING
        ]);

        $response = $this->adminSignIn()->get(
            route("admin.hybrid-picking.get-order-job", ['warehouse_id' => 1, 'tote_sn' => "X1003"]),
        );

        $response->assertStatus(200);
        $responseData = $response->json();

        // 验证返回已绑定的任务
        $this->assertEquals(12345, $responseData['data']['picking_batch_id']);
        $this->assertCount(1, $responseData['data']['order_jobs']);
    }

    /**
     * 测试通过 picking_batch_id 查询任务
     * @group Hybrid
     */
    public function testGetOrderJobsByPickingBatchId()
    {
        // 创建料箱
        $tote = factory(RobotTote::class)->create([
            'tote_sn' => 'X1004',
            'warehouse_id' => 1,
        ]);

        // 创建已绑定的拣货任务
        $job = factory(HybridPickingOrderJob::class)->create([
            'state' => HybridPickingOrderJob::STATE_PROCESSING,
            'warehouse_id' => 1,
            'tote_sn' => 'X1004',
            'picking_batch_id' => 54321
        ]);

        $response = $this->adminSignIn()->get(
            route("admin.hybrid-picking.get-order-job", [
                'warehouse_id' => 1,
                'picking_batch_id' => 54321
            ]),
        );

        $response->assertStatus(200);
        $responseData = $response->json();

        // 验证返回正确的任务
        $this->assertEquals(54321, $responseData['data']['picking_batch_id']);
        $this->assertCount(1, $responseData['data']['order_jobs']);
    }

    /**
     * 测试 picking_batch_id 不存在
     * @group Hybrid
     */
    public function testGetOrderJobsPickingBatchNotFound()
    {
        $response = $this->adminSignIn()->get(
            route("admin.hybrid-picking.get-order-job", [
                'warehouse_id' => 1,
                'picking_batch_id' => 99999
            ]),
        );

        $response->assertStatus(422);
        $response->assertJsonFragment(['message' => '批次不存在或已完成']);
    }

    /**
     * 测试通过模拟数据库连接失败触发异常
     * @group Hybrid
     */
    public function testToteInductExceptionByDatabaseFailure()
    {
        // 创建 X1 类型料箱（动态任务模式）
        $tote = factory(RobotTote::class)->create([
            'tote_sn' => 'X1006',
            'warehouse_id' => 1,
        ]);

        factory(RobotToteBin::class)->create([
            'tote_id' => $tote->id,
            'label_sn' => 'X1006',
            'warehouse_id' => 1,
        ]);

        // 创建拣货任务
        $job = factory(HybridPickingOrderJob::class)->create([
            'state' => HybridPickingOrderJob::STATE_WAITING_FOR_PICKING,
            'warehouse_id' => 1,
            'tote_type' => 'X1',
            'job_method' => 'SINGLE'
        ]);

        factory(HybridPickingOrderJobTask::class)->create([
            'job_id' => $job->id,
            'warehouse_id' => 1,
            'state' => HybridPickingOrderJobTask::STATE_CREATED,
            'item_length' => 10,
            'item_width' => 10,
            'item_height' => 10,
            'task_qty' => 1
        ]);

        // 模拟数据库异常 - 临时删除事件日志表
        \DB::statement('ALTER TABLE hybrid_picking_order_job_event_logs RENAME TO hybrid_picking_order_job_event_logs_backup');

        try {
            $response = $this->adminSignIn()->get(
                route("admin.hybrid-picking.get-order-job", ['warehouse_id' => 1, 'tote_sn' => "X1006"]),
            );

            // 验证返回错误
            $response->assertStatus(422);
            $response->assertJsonFragment(['message' => '拣货作业领取失败，请稍后再试']);

            // 验证任务状态没有被更新（事务回滚）
            $this->assertDatabaseHas('hybrid_picking_order_jobs', [
                'id' => $job->id,
                'state' => HybridPickingOrderJob::STATE_WAITING_FOR_PICKING,
                'picking_batch_id' => null
            ]);
        } finally {
            // 恢复表名
            \DB::statement('ALTER TABLE hybrid_picking_order_job_event_logs_backup RENAME TO hybrid_picking_order_job_event_logs');
        }
    }
}
