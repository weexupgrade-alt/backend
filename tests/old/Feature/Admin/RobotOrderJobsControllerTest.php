<?php

namespace Tests\Feature\Admin;

use App\AdminUser;
use App\Models\RobotOrderJob;
use App\Models\RobotOrderJobPicking;
use App\Models\RobotOrderJobTask;
use App\Models\RobotToteBin;
use App\OrderItem;
use App\OutboundOrder;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Tests\old\FeatureTestCase;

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
                route("admin.robot.robot-order-jobs.task", $queryData),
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
        $task->state = RobotOrderJobTask::STATE_SORTED;
        $task->save();
        $order = OutboundOrder::find($task->orderable_id);
        $order->state = OutboundOrder::STATE_SORTED;
        $order->save();
        $admin1 = factory(AdminUser::class)->create();
        $admin2 = factory(AdminUser::class)->create();
        $this->adminSignIn($admin1)->get(
            route("admin.robot.robot-scan-order", ['query' => $task->item_upc]),
        )->assertStatus(200)
        ->assertSee($order->orderId)
        ->assertJsonFragment(['hit_lock' => false]);
        $this->assertEquals(RobotOrderJobTask::STATE_SCANNED, $task->refresh()->state);
        $this->assertEquals(RobotOrderJob::STATE_SCANNED, $task->job->refresh()->state);

        // 第二次扫描，可以扫出同一单
        $this->adminSignIn($admin1)->get(
            route("admin.robot.robot-scan-order", ['query' => $task->item_upc]),
        )->assertStatus(200)
        ->assertSee($order->orderId)
        ->assertJsonFragment(['hit_lock' => true]); // 重复扫描到被锁定的单

        $this->assertEquals(RobotOrderJobTask::STATE_SCANNED, $task->refresh()->state);
        $this->assertEquals(RobotOrderJob::STATE_SCANNED, $task->job->refresh()->state);

        // 第二次扫描,不同管理员提示订单已被锁定
        $this->adminSignIn($admin2)->get(
            route("admin.robot.robot-scan-order", ['query' => $task->item_upc]),
        )->assertStatus(422)
        ->assertSee($order->orderId)// 订单被其他管理员锁定。
        ->assertSee($admin1->name, false);  // 管理员名称
    }
    /**
     * 通过商品条码获取对应出库单 - 订单已被扫描失败
     * @group Robots
     */
    public function testRobotSearchOutboundOrderScanedFailed()
    {
        $task = factory(RobotOrderJobTask::class)->create();
        $job = RobotOrderJob::find($task->job_id);
        $job->single_unit = true;
        $job->save();
        $task->state = RobotOrderJobTask::STATE_SORTED;
        $task->save();
        $order = OutboundOrder::find($task->orderable_id);
        $order->state = OutboundOrder::STATE_SORTED;
        $order->scan_order_at = Carbon::now();
        $order->save();
        // 订单已被扫描
        $this->adminSignIn()->get(
            route("admin.robot.robot-scan-order", ['query' => $task->item_upc]),
        )->assertStatus(422)
        ->assertSee("\u5df2\u88ab\u626b\u63cf\u5e76\u5df2\u6253\u5370LABEL\u3002"); // 已被扫描并已打印LABEL。
    }
    /**
     * 通过料箱格编码获取对应出库单 - 成功返回多个料箱的编码
     * @group Robots
     */
    public function testRobotSearchOutboundOrderReturnMultiLabelSnSuccess()
    {
        $task = factory(RobotOrderJobTask::class)->create();
        factory(RobotOrderJobPicking::class)->create([
            'job_id' => $task->job_id,
            'task_id' => $task->id,
            'label_sn' => 'P10001'
        ]);
        factory(RobotOrderJobPicking::class)->create([
            'job_id' => $task->job_id,
            'task_id' => $task->id,
            'label_sn' => 'P10001'
        ]);
        factory(RobotOrderJobPicking::class)->create([
            'job_id' => $task->job_id,
            'task_id' => $task->id,
            'label_sn' => 'P10002'
        ]);
        $job = RobotOrderJob::find($task->job_id);
        $job->single_unit = true;
        $job->save();
        $task->state = RobotOrderJobTask::STATE_SORTED;
        $task->save();
        $order = OutboundOrder::find($task->orderable_id);
        $order->state = OutboundOrder::STATE_SORTED;
        $order->save();
        $this->adminSignIn()->get(
            route("admin.robot.robot-scan-order", ['query' => $task->item_upc]),
        )->assertStatus(200)
        ->assertJsonFragment(['all_label_sn' => ['P10001','P10002']]); // 返回多个料箱编码，合并重复的
        $this->assertEquals(RobotOrderJobTask::STATE_SCANNED, $task->refresh()->state);
        $this->assertEquals(RobotOrderJob::STATE_SCANNED, $task->job->refresh()->state);
    }
    /**
     * 通过料箱格编码获取对应出库单 - 成功
     * @group Robots
     */
    public function testRobotSearchOutboundOrderWithLabelSnSuccess()
    {
        $task = factory(RobotOrderJobTask::class)->create();
        $bin = factory(RobotToteBin::class)->create([
            'label_sn' => 'T001',
        ]);
        factory(RobotOrderJobPicking::class)->create([
            'job_id' => $task->job_id,
            'task_id' => $task->id,
            'bin_id' => $bin->id,
            'label_sn' => $bin->label_sn,
        ]);
        $order = OutboundOrder::find($task->orderable_id);
        $item = factory(OrderItem::class)->create([
            'orderable_id' => $order->id,
            'count' => 11
        ]);
        // 重复产品合并
        factory(OrderItem::class)->create([
            'commodity_id' => $item->commodity_id,
            'orderable_id' => $order->id,
            'count' => 11
        ]);
        $task->state = RobotOrderJobTask::STATE_SORTED;
        $task->save();
        $order->state = OutboundOrder::STATE_SORTED;
        $order->save();
        $this->adminSignIn()->get(
            route("admin.robot.robot-scan-order", ['query' => $bin->label_sn]),
        )->assertStatus(200)
        ->assertSee($order->orderId)
        ->assertJsonFragment(['count' => 22]); // 合并后的产品数量
        // 第二次扫描仍是同一个订单
        $response = $this->adminSignIn()->get(
            route("admin.robot.robot-scan-order", ['query' => $bin->label_sn]),
        );
        $response->assertStatus(200)
        ->assertSee($order->orderId)
        ->assertJsonFragment(['count' => 22]); // 合并后的产品数量
        $data = $response->json('data');
        $this->assertArrayHasKey('items', $data);
        $this->assertArrayHasKey('commodity', $data['items'][0]);
        $this->assertArrayHasKey('ship_to', $data);
        $this->assertEquals(RobotOrderJobTask::STATE_SCANNED, $task->refresh()->state);
        $this->assertEquals(RobotOrderJob::STATE_SCANNED, $task->job->refresh()->state);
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
        $task->state = RobotOrderJobTask::STATE_SORTED;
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
        $task->state = RobotOrderJobTask::STATE_SORTED;
        $task->save();
        $job = RobotOrderJob::find($task->job_id);
        $job->single_unit = true;
        $job->save();
        $this->adminSignIn()->get(
            route("admin.robot.robot-scan-order", ['query' => $task->item_upc]),
        )->assertStatus(422)
        ->assertSee('\u72b6\u6001\u4e0d\u6b63\u786e\uff0c\u8be5\u8ba2\u5355\u72b6\u6001\u4e3a\uff1a\u8349\u7a3f'); // 状态不正确，该订单状态为：草稿
    }
    /**
     * 通过商品条码和料箱格编码获取对应出库单 - 出库单PAC_SS渠道未添加费用
     * @group Robots
     */
    public function testRobotSearchOutboundOrderWrongChannelFail()
    {
        $task = factory(RobotOrderJobTask::class)->create();
        $task->state = RobotOrderJobTask::STATE_SORTED;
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
    /**
     * 通过商品条码获取对应出库单 - 所有出库单都不符合出库条件
     * @group Robots
     */
    public function testRobotSearchOutboundOrderNotFoundFail()
    {
        // 一个商品条码关联两个出库单
        $task = factory(RobotOrderJobTask::class)->create();
        $task2 = factory(RobotOrderJobTask::class)->create([
            'item_upc' => $task->item_upc
        ]);
        $job = RobotOrderJob::find($task->job_id);
        $job->single_unit = true;
        $job->save();
        $task->state = RobotOrderJobTask::STATE_SORTED;
        $task->save();
        $job2 = RobotOrderJob::find($task2->job_id);
        $job2->single_unit = true;
        $job2->save();
        $task2->state = RobotOrderJobTask::STATE_SORTED;
        $task2->save();

        $this->adminSignIn()->get(
            route("admin.robot.robot-scan-order", ['query' => $task->item_upc]),
        )->assertStatus(422)
        ->assertSee('\u672a\u627e\u5230\u7b26\u5408\u6761\u4ef6\u7684\u51fa\u5e93\u5355'); // 未找到符合条件的出库单
        $this->assertEquals(RobotOrderJobTask::STATE_SORTED, $task->refresh()->state);
        $this->assertEquals(RobotOrderJobTask::STATE_SORTED, $task2->refresh()->state);
        $this->assertNull($task->refresh()->scan_user_id);
        $this->assertNull($task2->refresh()->scan_user_id);
    }

    /**
     * 通过商品条码获取对应出库单 - 订单不属于当前登录仓库
     * @group Robots
     */
    public function testRobotSearchOutboundOrderNotBelongCurrentWarehouseFailed()
    {
        $task = factory(RobotOrderJobTask::class)->create();
        $job = RobotOrderJob::find($task->job_id);
        $job->single_unit = true;
        $job->save();
        $task->state = RobotOrderJobTask::STATE_SORTED;
        $task->save();
        $order = OutboundOrder::find($task->orderable_id);
        $order->state = OutboundOrder::STATE_SORTED;
        $order->warehouse_id = $order->warehouse_id + 1;
        $order->save();

        // 订单已被扫描
        $response = $this->adminSignIn()->get(
            route("admin.robot.robot-scan-order", ['query' => $task->item_upc]),
        );

        $response->assertStatus(422);
        $response->assertExactJson([
            // @codingStandardsIgnoreLine
            'message' => '订单所属仓库与当前登录管理员的仓库不一致，禁止操作',
            'code' => 422,
        ]);
    }
}
