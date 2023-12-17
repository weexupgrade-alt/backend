<?php

namespace Tests\Feature\Admin;

use Carbon\Carbon;
use App\OrderItem;
use App\OutboundOrder;
use Tests\FeatureTestCase;
use App\Models\RobotToteBin;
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
        $query_list = ['state','job_method','warehouse_id','admin_id','robot_id', 'robot_sn','tote_id', 'tote_sn', 'batch_id', 'orderId', 'barcodeOrSku', 'bin_id', 'label_sn', 'withTrashed', 'filterFailed'];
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
                route("admin.robot.robot-order-jobs.index", $queryData),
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
    /**
     * 通过商品条码获取对应出库单 - 成功
     * @group Robots
     */
    public function testRobotSearchOutboundOrderSuccess()
    {
        $task = factory(RobotOrderJobTask::class)->create();
        $job = RobotOrderJob::find($task->job_id);
        $job->single_unit = true;
        $job->save();
        $task->state = RobotOrderJobTask::STATE_COMPLETED;
        $task->save();
        $order = OutboundOrder::find($task->orderable_id);
        $order->state = OutboundOrder::STATE_SORTED;
        $order->save();
        $this->adminSignIn()->get(
            route("admin.robot.robot-scan-order", ['query' => $task->item_upc]),
        )->assertStatus(200)
        ->assertSee($order->orderId);
    }
    /**
     * 通过料箱格编码获取对应出库单 - 成功
     * @group Robots
     */
    public function testRobotSearchOutboundOrderWithLabelSnSuccess()
    {
        $task = factory(RobotOrderJobTask::class)->create();
        $job = RobotOrderJob::find($task->job_id);
        $bin = factory(RobotToteBin::class)->create([
            'label_sn' => 'T001',
        ]);
        $job->label_sn = $bin->label_sn;
        $job->bin_id = $bin->id;
        $job->save();
        $order = OutboundOrder::find($task->orderable_id);
        $item = factory(OrderItem::class)->create([
            'orderable_id' => $order->id,
        ]);
        // 重复产品合并
        factory(OrderItem::class)->create([
            'commodity_id' => $item->commodity_id,
            'orderable_id' => $order->id,
        ]);
        $task->state = RobotOrderJobTask::STATE_COMPLETED;
        $task->save();
        $order->state = OutboundOrder::STATE_SORTED;
        $order->save();
        $this->adminSignIn()->get(
            route("admin.robot.robot-scan-order", ['query' => $job->label_sn]),
        )->assertStatus(200)
        ->assertSee($order->orderId);
    }
    /**
     * 通过料箱格编码获取对应出库单 - 料箱编码不允许搜索
     * @group Robots
     */
    public function testRobotSearchOutboundOrderWithLabelSnFail()
    {
        $task = factory(RobotOrderJobTask::class)->create();
        $bin = factory(RobotToteBin::class)->create([
            'label_sn' => 'X1001',
        ]);
        $job = RobotOrderJob::find($task->job_id);
        $job->label_sn = $bin->label_sn;
        $job->bin_id = $bin->id;
        $job->save();
        $this->adminSignIn()->get(
            route("admin.robot.robot-scan-order", ['query' => $job->label_sn]),
        )->assertStatus(422)
        ->assertSee('\u4e0d\u5141\u8bb8\u641c\u7d22\u8f93\u5165\u7684\u6599\u7bb1\u7f16\u53f7'); // 不允许搜索输入的料箱编号
    }
    /**
     * 通过商品条码和料箱格编码获取对应出库单 - 未找到对应任务
     * @group Robots
     */
    public function testRobotSearchOutboundOrderNotFindTaskFail()
    {
        $this->adminSignIn()->get(
            route("admin.robot.robot-scan-order", ['query' => 'nonexist']),
        )->assertStatus(422)
        ->assertSee('\u672a\u627e\u5230\u673a\u5668\u4eba\u4efb\u52a1\u8bb0\u5f55'); // 未找到机器人任务记录
    }
    /**
     * 通过商品条码和料箱格编码获取对应出库单 - 未找到对应订单
     * @group Robots
     */
    public function testRobotSearchOutboundOrderNotFindOrderFail()
    {
        $task = factory(RobotOrderJobTask::class)->create();
        $task->state = RobotOrderJobTask::STATE_COMPLETED;
        $task->orderable_id = 0;
        $task->save();
        $job = RobotOrderJob::find($task->job_id);
        $job->single_unit = true;
        $job->save();
        $this->adminSignIn()->get(
            route("admin.robot.robot-scan-order", ['query' => $task->item_upc]),
        )->assertStatus(422)
        ->assertSee('\u672a\u627e\u5230\u8ba2\u5355\u8bb0\u5f55'); // 未找到订单记录
    }
    /**
     * 通过商品条码和料箱格编码获取对应出库单 - 出库单状态错误
     * @group Robots
     */
    public function testRobotSearchOutboundOrderWrongStatusFail()
    {
        $task = factory(RobotOrderJobTask::class)->create();
        $task->state = RobotOrderJobTask::STATE_COMPLETED;
        $task->save();
        $job = RobotOrderJob::find($task->job_id);
        $job->single_unit = true;
        $job->save();
        $this->adminSignIn()->get(
            route("admin.robot.robot-scan-order", ['query' => $task->item_upc]),
        )->assertStatus(422)
        ->assertSee('\u8ba2\u5355\u72b6\u6001\u4e0d\u6b63\u786e\uff0c\u8be5\u8ba2\u5355\u72b6\u6001\u4e3a\uff1a\u8349\u7a3f'); // 订单状态不正确，该订单状态为：草稿
    }
    /**
     * 通过商品条码和料箱格编码获取对应出库单 - 出库单PAC_SS渠道未添加费用
     * @group Robots
     */
    public function testRobotSearchOutboundOrderWrongChannelFail()
    {
        $task = factory(RobotOrderJobTask::class)->create();
        $task->state = RobotOrderJobTask::STATE_COMPLETED;
        $task->save();
        $order = OutboundOrder::find($task->orderable_id);
        $order->state = OutboundOrder::STATE_SORTED;
        $order->shipping_channel_key = 'PAC_SS';
        $order->save();
        $job = RobotOrderJob::find($task->job_id);
        $job->single_unit = true;
        $job->save();
        $this->adminSignIn()->get(
            route("admin.robot.robot-scan-order", ['query' => $task->item_upc]),
        )->assertStatus(422)
        ->assertSee('PAC_SS \u6e20\u9053\uff0c\u672a\u6dfb\u52a0\u8d39\u7528\uff0c\u4e0d\u80fd\u626b\u63cf\u51fa\u5e93\u3002'); // PAC_SS 渠道，未添加费用，不能扫描出库。
    }
}
