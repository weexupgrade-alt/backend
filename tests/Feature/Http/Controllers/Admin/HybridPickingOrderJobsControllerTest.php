<?php

namespace Tests\Feature\Admin;

use App\AdminUser;
use App\Commodity;
use App\Models\HybridPickingOrderJob;
use App\Models\HybridPickingOrderJobPicking;
use App\Models\HybridPickingOrderJobTask;
use App\Models\HybridPickingWall;
use App\Models\HybridPickingWallCell;
use App\Models\RobotTote;
use App\Models\RobotToteBin;
use App\OrderItem;
use App\OutboundOrder;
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
        $this->mockUserPanel([]);
    }

    /**
     * 获取混合拣货任务列表 - 成功
     * @group Hybrid
     */
    public function testIndexWhenValidQueryParameters()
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
        $response = $this->adminSignIn()->get(
            route("admin.hybrid-picking.order-jobs.index", ['job_date' => $dateStart . ' - ' . $dateEnd]),
        )->assertStatus(200)
        ->assertSee($job->id)
        ->assertSee($task->id);
        $response->assertSee('human_state');
    }

    /**
     * 获取混合拣货子任务列表 - 成功
     * @group Hybrid
     */
    public function testTaskWhenValidQueryParameters()
    {
        $task = factory(HybridPickingOrderJobTask::class)->create();
        $commodity = $task->commodity;
        $commodity->platformBarCodes = 'IMOLDBARCODE,IMALSOOLDBARCODE';
        $commodity->save();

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
                route("admin.hybrid-picking.order-job-tasks", $queryData),
            )->assertStatus(200)
            ->assertSee($task->id);
        }
        // 测试时间查询
        $dateStart = Carbon::now()->subDays(1)->format('Y-m-d');
        $dateEnd = Carbon::now()->addDays(1)->format('Y-m-d');

        $response = $this->adminSignIn()->get(
            route("admin.hybrid-picking.order-job-tasks", ['created_at' => $dateStart . ' - ' . $dateEnd]),
        );

        $response->assertJsonFragment([
            'old_barcodes' => $commodity->platformBarCodes,
        ])->assertStatus(200)
        ->assertSee($task->id);
    }

    /**
     * 通过商品条码获取对应出库单 - 成功
     * @group HybridPicking
     */
    public function testScanOrderWhenItemUpcProvided()
    {
        $task = factory(HybridPickingOrderJobTask::class)->create();
        $job = HybridPickingOrderJob::find($task->job_id);
        $job->single_unit = true;
        $job->save();
        $task->state = HybridPickingOrderJobTask::STATE_SORTED;
        $task->save();
        $order = OutboundOrder::find($task->orderable_id);
        $order->state = OutboundOrder::STATE_SORTED;
        $order->save();
        $admin1 = factory(AdminUser::class)->create();
        $admin2 = factory(AdminUser::class)->create();

        // 根据商品旧条码查询
        $oldBarcode = 'IMOLDBACODE,IMALSOOLDBARCODE';
        factory(Commodity::class)->create([
            'barCode' => $task->item_upc,
            'platformBarCodes' => $oldBarcode,
        ]);

        $this->adminSignIn($admin1)->get(
            route("admin.hybrid-picking.scan-order", ['query' => 'IMALSOOLDBARCODE']),
        )->assertStatus(200)
        ->assertSee($order->orderId)
        ->assertJsonFragment(['hit_lock' => false]);

        $this->assertEquals(HybridPickingOrderJobTask::STATE_SCANNED, $task->refresh()->state);
        $this->assertEquals(HybridPickingOrderJob::STATE_SCANNED, $task->job->refresh()->state);

        // 第二次扫描，可以扫出同一单
        $this->adminSignIn($admin1)->get(
            route("admin.hybrid-picking.scan-order", ['query' => $task->item_upc]),
        )->assertStatus(200)
        ->assertSee($order->orderId)
        ->assertJsonFragment(['hit_lock' => true]); // 重复扫描到被锁定的单

        $this->assertEquals(HybridPickingOrderJobTask::STATE_SCANNED, $task->refresh()->state);
        $this->assertEquals(HybridPickingOrderJob::STATE_SCANNED, $task->job->refresh()->state);

        // 第二次扫描,不同管理员提示订单已被锁定
        $this->adminSignIn($admin2)->get(
            route("admin.hybrid-picking.scan-order", ['query' => $task->item_upc]),
        )->assertStatus(422)
        ->assertSee($order->orderId)// 订单被其他管理员锁定。
        ->assertSee($admin1->name, false);  // 管理员名称
    }
    /**
     * 通过商品条码获取对应出库单 - 订单已被扫描失败
     * @group HybridPicking
     */
    public function testScanOrderWhenOrderAlreadyScanned()
    {
        $task = factory(HybridPickingOrderJobTask::class)->create();
        $job = HybridPickingOrderJob::find($task->job_id);
        $job->single_unit = true;
        $job->save();
        $task->state = HybridPickingOrderJobTask::STATE_SORTED;
        $task->save();
        $order = OutboundOrder::find($task->orderable_id);
        $order->state = OutboundOrder::STATE_SORTED;
        $order->scan_order_at = Carbon::now();
        $order->save();
        // 订单已被扫描
        $this->adminSignIn()->get(
            route("admin.hybrid-picking.scan-order", ['query' => $task->item_upc]),
        )->assertStatus(422)
        ->assertSee("\u5df2\u88ab\u626b\u63cf\u5e76\u5df2\u6253\u5370LABEL\u3002"); // 已被扫描并已打印LABEL。
    }
    /**
     * 通过料箱格编码获取对应出库单 - 成功返回多个料箱的编码
     * @group HybridPicking
     */
    public function testScanOrderWhenMultipleLabelSn()
    {
        $task = factory(HybridPickingOrderJobTask::class)->create();
        factory(HybridPickingOrderJobPicking::class)->create([
            'job_id' => $task->job_id,
            'task_id' => $task->id,
            'label_sn' => 'P10001'
        ]);
        factory(HybridPickingOrderJobPicking::class)->create([
            'job_id' => $task->job_id,
            'task_id' => $task->id,
            'label_sn' => 'P10001'
        ]);
        factory(HybridPickingOrderJobPicking::class)->create([
            'job_id' => $task->job_id,
            'task_id' => $task->id,
            'label_sn' => 'P10002'
        ]);
        $job = HybridPickingOrderJob::find($task->job_id);
        $job->single_unit = true;
        $job->save();
        $task->state = HybridPickingOrderJobTask::STATE_SORTED;
        $task->save();
        $order = OutboundOrder::find($task->orderable_id);
        $order->state = OutboundOrder::STATE_SORTED;
        $order->save();
        $this->adminSignIn()->get(
            route("admin.hybrid-picking.scan-order", ['query' => $task->item_upc]),
        )->assertStatus(200)
        ->assertJsonFragment(['all_label_sn' => ['P10001','P10002']]); // 返回多个料箱编码，合并重复的
    }
    /**
     * 通过料箱格编码获取对应出库单 - 成功
     * @group HybridPicking
     */
    public function testScanOrderWhenLabelSnProvided()
    {
        $task = factory(HybridPickingOrderJobTask::class)->create();
        $bin = factory(RobotToteBin::class)->create([
            'label_sn' => 'T001',
        ]);
        factory(HybridPickingOrderJobPicking::class)->create([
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
        $task->state = HybridPickingOrderJobTask::STATE_SORTED;
        $task->save();
        $order->state = OutboundOrder::STATE_SORTED;
        $order->save();
        $this->adminSignIn()->get(
            route("admin.hybrid-picking.scan-order", ['query' => $bin->label_sn]),
        )->assertStatus(200)
        ->assertSee($order->orderId)
        ->assertJsonFragment(['count' => 22]); // 合并后的产品数量
        // 第二次扫描仍是同一个订单
        $response = $this->adminSignIn()->get(
            route("admin.hybrid-picking.scan-order", ['query' => $bin->label_sn]),
        );
        $response->assertStatus(200)
        ->assertSee($order->orderId)
        ->assertJsonFragment(['count' => 22]); // 合并后的产品数量
        $data = $response->json('data');
        $this->assertArrayHasKey('items', $data);
        $this->assertArrayHasKey('commodity', $data['items'][0]);
        $this->assertArrayHasKey('ship_to', $data);
        $this->assertEquals(HybridPickingOrderJobTask::STATE_SCANNED, $task->refresh()->state);
        $this->assertEquals(HybridPickingOrderJob::STATE_SCANNED, $task->job->refresh()->state);
    }
    /**
     * 通过料箱格编码获取对应出库单 - 料箱编码不允许搜索
     * @group HybridPicking
     */
    public function testScanOrderWhenLabelSnNotAllowed()
    {
        $task = factory(HybridPickingOrderJobTask::class)->create();
        $bin = factory(RobotToteBin::class)->create([
            'label_sn' => 'X1001',
        ]);
        $job = HybridPickingOrderJob::find($task->job_id);
        $job->label_sn = $bin->label_sn;
        $job->bin_id = $bin->id;
        $job->save();
        $this->adminSignIn()->get(
            route("admin.hybrid-picking.scan-order", ['query' => $job->label_sn]),
        )->assertStatus(422)
        ->assertSee('\u4e0d\u5141\u8bb8\u641c\u7d22\u8f93\u5165\u7684\u6599\u7bb1\u7f16\u53f7'); // 不允许搜索输入的料箱编号
    }
    /**
     * 通过商品条码和料箱格编码获取对应出库单 - 未找到对应任务
     * @group HybridPicking
     */
    public function testScanOrderWhenTaskNotFound()
    {
        $this->adminSignIn()->get(
            route("admin.hybrid-picking.scan-order", ['query' => 'nonexist']),
        )->assertStatus(422)
        ->assertSee('\u672a\u627e\u5230\u6df7\u5408\u62e3\u8d27\u4efb\u52a1\u8bb0\u5f55'); // 未找到混合拣货任务记录
    }
    /**
     * 通过商品条码和料箱格编码获取对应出库单 - 未找到对应订单
     * @group HybridPicking
     */
    public function testScanOrderWhenOrderNotFound()
    {
        $task = factory(HybridPickingOrderJobTask::class)->create();
        $task->state = HybridPickingOrderJobTask::STATE_SORTED;
        $task->orderable_id = 0;
        $task->save();
        $job = HybridPickingOrderJob::find($task->job_id);
        $job->single_unit = true;
        $job->save();
        $this->adminSignIn()->get(
            route("admin.hybrid-picking.scan-order", ['query' => $task->item_upc]),
        )->assertStatus(422)
        ->assertSee('\u672a\u627e\u5230\u8ba2\u5355\u8bb0\u5f55'); // 未找到订单记录
    }
    /**
     * 通过商品条码和料箱格编码获取对应出库单 - 出库单状态错误
     * @group HybridPicking
     */
    public function testScanOrderWhenOrderStatusWrong()
    {
        $task = factory(HybridPickingOrderJobTask::class)->create();
        $task->state = HybridPickingOrderJobTask::STATE_SORTED;
        $task->save();
        $job = HybridPickingOrderJob::find($task->job_id);
        $job->single_unit = true;
        $job->save();

        $order = $task->orderable;
        $order->state = OutboundOrder::STATE_DRAFT;
        $order->save();

        $this->adminSignIn()->get(
            route("admin.hybrid-picking.scan-order", ['query' => $task->item_upc]),
        )->assertStatus(422)
        ->assertSee('\u72b6\u6001\u4e0d\u6b63\u786e\uff0c\u8be5\u8ba2\u5355\u72b6\u6001\u4e3a\uff1a\u8349\u7a3f'); // 状态不正确，该订单状态为：草稿
    }
    /**
     * 通过商品条码和料箱格编码获取对应出库单 - 出库单PAC_SS渠道未添加费用
     * @group HybridPicking
     */
    public function testScanOrderWhenChannelWithoutCharge()
    {
        $task = factory(HybridPickingOrderJobTask::class)->create();
        $task->state = HybridPickingOrderJobTask::STATE_SORTED;
        $task->save();
        $order = OutboundOrder::find($task->orderable_id);
        $order->state = OutboundOrder::STATE_SORTED;
        $order->shipping_channel_key = 'PAC_SS';
        $order->save();
        $job = HybridPickingOrderJob::find($task->job_id);
        $job->single_unit = true;
        $job->save();
        $this->adminSignIn()->get(
            route("admin.hybrid-picking.scan-order", ['query' => $task->item_upc]),
        )->assertStatus(422)
        ->assertSee('PAC_SS \u6e20\u9053\uff0c\u672a\u6dfb\u52a0\u8d39\u7528\uff0c\u4e0d\u80fd\u626b\u63cf\u51fa\u5e93\u3002'); // PAC_SS 渠道，未添加费用，不能扫描出库。
    }
    /**
     * 通过商品条码获取对应出库单 - 所有出库单都不符合出库条件
     * @group HybridPicking
     */
    public function testScanOrderWhenNoValidOrderFound()
    {
        // 一个商品条码关联两个出库单
        $task = factory(HybridPickingOrderJobTask::class)->create();
        $task2 = factory(HybridPickingOrderJobTask::class)->create([
            'item_upc' => $task->item_upc
        ]);
        $job = HybridPickingOrderJob::find($task->job_id);
        $job->single_unit = true;
        $job->save();
        $task->state = HybridPickingOrderJobTask::STATE_SORTED;
        $task->save();
        $job2 = HybridPickingOrderJob::find($task2->job_id);
        $job2->single_unit = true;
        $job2->save();
        $task2->state = HybridPickingOrderJobTask::STATE_SORTED;
        $task2->save();

        $task->orderable_id = $task->orderable_id + 100;
        $task->save();
        $task2->orderable_id = $task2->orderable_id + 100;
        $task2->save();


        $this->adminSignIn()->get(
            route("admin.hybrid-picking.scan-order", ['query' => $task->item_upc]),
        )->assertStatus(422)
        ->assertSee('\u672a\u627e\u5230\u7b26\u5408\u6761\u4ef6\u7684\u51fa\u5e93\u5355'); // 未找到符合条件的出库单
        $this->assertEquals(HybridPickingOrderJobTask::STATE_SORTED, $task->refresh()->state);
        $this->assertEquals(HybridPickingOrderJobTask::STATE_SORTED, $task2->refresh()->state);
        $this->assertNull($task->refresh()->scan_user_id);
        $this->assertNull($task2->refresh()->scan_user_id);
    }

    /**
     * 通过出库单订单号获取对应出库单 - 成功
     * @group HybridPicking
     */
    public function testScanOrderWhenOrderIdProvided()
    {
        $task = factory(HybridPickingOrderJobTask::class)->create();
        $job = HybridPickingOrderJob::find($task->job_id);
        $job->single_unit = true;
        $job->save();
        $task->state = HybridPickingOrderJobTask::STATE_SORTED;
        $task->save();
        $order = OutboundOrder::find($task->orderable_id);
        $order->state = OutboundOrder::STATE_SORTED;
        $order->save();
        $admin1 = factory(AdminUser::class)->create();
        $admin2 = factory(AdminUser::class)->create();

        $this->adminSignIn($admin1)->get(
            route("admin.hybrid-picking.scan-order", ['query' => $order->orderId]),
        )->assertStatus(200)
        ->assertSee($order->orderId)
        ->assertJsonFragment(['hit_lock' => false]);

        $this->assertEquals(HybridPickingOrderJobTask::STATE_SCANNED, $task->refresh()->state);
        $this->assertEquals(HybridPickingOrderJob::STATE_SCANNED, $task->job->refresh()->state);

        // 第二次扫描，可以扫出同一单
        $this->adminSignIn($admin1)->get(
            route("admin.hybrid-picking.scan-order", ['query' => $order->orderId]),
        )->assertStatus(200)
        ->assertSee($order->orderId)
        ->assertJsonFragment(['hit_lock' => true]); // 重复扫描到被锁定的单

        $this->assertEquals(HybridPickingOrderJobTask::STATE_SCANNED, $task->refresh()->state);
        $this->assertEquals(HybridPickingOrderJob::STATE_SCANNED, $task->job->refresh()->state);

        // 第二次扫描,不同管理员提示订单已被锁定
        $this->adminSignIn($admin2)->get(
            route("admin.hybrid-picking.scan-order", ['query' => $order->orderId]),
        )->assertStatus(422)
        ->assertSee($order->orderId)// 订单被其他管理员锁定。
        ->assertSee($admin1->name, false);  // 管理员名称
    }

    /**
     * 通过商品条码获取对应出库单，作业类型为 single_unit - 成功
     * @group HybridPicking
     */
    // public function testHybridPickingSearchOutboundOrderSingleUnitSuccess()
    // {
    //     $task = factory(HybridPickingOrderJobTask::class)->create();
    //     $job = HybridPickingOrderJob::find($task->job_id);
    //     $job->state = HybridPickingOrderJob::STATE_PICKING;
    //     $job->single_unit = true;
    //     $job->save();
    //     $task->state = HybridPickingOrderJobTask::STATE_PROCESSING;
    //     $task->save();
    //     $order = OutboundOrder::find($task->orderable_id);
    //     $order->state = OutboundOrder::STATE_SORTING;
    //     $order->save();
    //     $admin1 = factory(AdminUser::class)->create();

    //     /** @var OutboundOrderPickingBatch $batchOutboundOrder */
    //     $batchOutboundOrder = OutboundOrderPickingBatch::query()->find($job->batch_id);
    //     $batchOutboundOrder->sort_with = OutboundOrderPickingBatch::SORT_WITH_HYBRID;
    //     $batchOutboundOrder->save();

    //     // 构造一条 TOTEINDUCT 回调日志
    //     factory(HybridPickingOrderJobEventLog::class)->create([
    //         'jobable_id'       => $job->id,
    //         'jobable_type'     => HybridPickingOrderJob::class,
    //         'event_name'       => 'TOTEINDUCT',
    //         'event_info'       => 'TOTEINDUCT haha',
    //         'originator'       => 'WAREHOUSE',
    //         'event_result'     => null,
    //     ]);

    //     $this->adminSignIn($admin1)->get(
    //         route("admin.hybrid-picking.scan-order", ['query' => $task->item_upc]),
    //     )->assertStatus(200)
    //     ->assertSee($order->orderId)
    //     ->assertJsonFragment(['hit_lock' => false]);

    //     $this->assertEquals(HybridPickingOrderJob::STATE_SCANNED, $job->refresh()->state);
    //     $this->assertEquals(HybridPickingOrderJobTask::STATE_SCANNED, $task->refresh()->state);
    //     $this->assertEquals(OutboundOrder::STATE_SORTED, $order->refresh()->state);

    //     // 检查作业所属批次的拣货作业是否全部完成
    //     $this->assertEquals(true, $batchOutboundOrder->refresh()->hybrid_completed);
    // }

    /**
     * 二次分拣任务情况统计 - 成功
     * @group HybridPicking
     */
    public function testResortStatusWhenHasData()
    {
        // 创建测试数据
        $job = factory(HybridPickingOrderJob::class)->create([
            'state' => HybridPickingOrderJob::STATE_RESORTING,
            'job_method' => HybridPickingOrderJob::JOB_METHOD_STANDARD,
        ]);

        $task1 = factory(HybridPickingOrderJobTask::class)->create([
            'job_id' => $job->id,
            'state' => HybridPickingOrderJobTask::STATE_PICKCOMPLETED,
            'item_upc' => 'TEST001',
            'exec_qty' => 5
        ]);

        $task1->commodity->platformBarCodes = 'olsdTest001';
        $task1->commodity->save();

        $task2 = factory(HybridPickingOrderJobTask::class)->create([
            'job_id' => $job->id,
            'state' => HybridPickingOrderJobTask::STATE_PICKCOMPLETED,
            'item_upc' => 'TEST001',
            'exec_qty' => 3
        ]);
        $task2->commodity->platformBarCodes = 'olsdTest001';
        $task2->commodity->save();

        $task3 = factory(HybridPickingOrderJobTask::class)->create([
            'job_id' => $job->id,
            'state' => HybridPickingOrderJobTask::STATE_PICKCOMPLETED,
            'item_upc' => 'TEST002',
            'exec_qty' => 10
        ]);
        $task3->commodity->platformBarCodes = 'olsdTest002';
        $task3->commodity->save();

        $response = $this->adminSignIn()->get(
            route("admin.hybrid-picking.resort-status")
        );

        $response->assertStatus(200);
        $data = $response->json('data.data');

        // 验证返回的数据结构
        $this->assertIsArray($data);
        $this->assertCount(2, $data); // 应该有两个不同的商品条码

        // 验证数据按总数量降序排列
        $this->assertEquals('TEST002', $data[0]['item_upc']);
        $this->assertEquals(10, $data[0]['total']);
        $this->assertEquals('TEST001', $data[1]['item_upc']);
        $this->assertEquals(8, $data[1]['total']); // 5 + 3 = 8
    }

    /**
     * 二次分拣任务情况统计 - 无数据
     * @group HybridPicking
     */
    public function testResortStatusWhenNoData()
    {
        $response = $this->adminSignIn()->get(
            route("admin.hybrid-picking.resort-status")
        );

        $response->assertStatus(200);
        $data = $response->json('data.data');
        $this->assertIsArray($data);
        $this->assertEmpty($data);
    }

    /**
     * 生成二次分拣批次 - 成功
     * @group HybridPicking
     */
    public function testResortGetWhenValidBarcode()
    {
        // 创建测试数据
        $job = factory(HybridPickingOrderJob::class)->create([
            'state' => HybridPickingOrderJob::STATE_RESORTING,
            'job_method' => HybridPickingOrderJob::JOB_METHOD_STANDARD,
            'label_sn' => 'LABEL001'
        ]);

        $task1 = factory(HybridPickingOrderJobTask::class)->create([
            'job_id' => $job->id,
            'state' => HybridPickingOrderJobTask::STATE_PICKCOMPLETED,
            'item_upc' => 'TEST001',
            'exec_qty' => 5,
            'resort_batch_id' => null
        ]);

        $task1->commodity->platformBarCodes = 'IMOLDBARCODE,IMALSOBARCODE';
        $task1->commodity->save();

        $task2 = factory(HybridPickingOrderJobTask::class)->create([
            'job_id' => $job->id,
            'state' => HybridPickingOrderJobTask::STATE_PICKCOMPLETED,
            'item_upc' => 'TEST001',
            'exec_qty' => 3,
            'resort_batch_id' => null
        ]);

        $response = $this->adminSignIn()->post(
            route("admin.hybrid-picking.resort-get"),
            ['barcode' => 'TEST001']
        );

        $response->assertJsonFragment([
            'old_barcodes' => 'IMOLDBARCODE,IMALSOBARCODE'
        ]);

        $response->assertStatus(200);
        $data = $response->json('data');

        // 验证返回的数据结构
        $this->assertArrayHasKey('resort_batch_id', $data);
        $this->assertArrayHasKey('tasks', $data);
        $this->assertArrayHasKey('resort_batch_id_dns1', $data);

        // 验证任务数据
        $this->assertCount(2, $data['tasks']);
        $this->assertEquals('TEST001', $data['tasks'][0]['item_upc']);
        $this->assertEquals('TEST001', $data['tasks'][1]['item_upc']);

        // 验证数据库中的 resort_batch_id 已更新
        $task1->refresh();
        $task2->refresh();
        $this->assertNotNull($task1->resort_batch_id);
        $this->assertNotNull($task2->resort_batch_id);
        $this->assertEquals($task1->resort_batch_id, $task2->resort_batch_id);
        $this->assertEquals($data['resort_batch_id'], $task1->resort_batch_id);

        // PDA 查询未完成的历史数据
        $response = $this->adminSignIn()->post(
            route("admin.hybrid-picking.resort-get"),
            [
                'barcode' => 'TEST001',
                'deviceType' => 'pda'
            ]
        );
        $response->assertStatus(200);
        $data = $response->json('data');

        // 验证返回的数据结构
        $this->assertArrayHasKey('resort_batch_id', $data);
        $this->assertArrayHasKey('tasks', $data);
        $this->assertArrayHasKey('resort_batch_id_dns1', $data);


        // 验证任务数据
        $this->assertCount(1, $data['tasks']);
        $this->assertEquals('TEST001', $data['tasks'][0]['item_upc']);
        $this->assertNotNull($task1->resort_batch_id);
        $this->assertEquals($data['resort_batch_id'], $task1->resort_batch_id);

        // PDA 创建新任务，只创建并返回一个任务
        $task1->resort_batch_id = null;
        $task1->state = HybridPickingOrderJobTask::STATE_PICKCOMPLETED;
        $task1->resort_user_id = null;
        $task1->save();
        $task2->resort_batch_id = null;
        $task2->state = HybridPickingOrderJobTask::STATE_PICKCOMPLETED;
        $task2->resort_user_id = null;
        $task2->save();
        $response = $this->adminSignIn()->post(
            route("admin.hybrid-picking.resort-get"),
            [
                'barcode' => 'TEST001',
                'deviceType' => 'pda'
            ]
        );

        $response->assertStatus(200);
        $data = $response->json('data');

        // 验证返回的数据结构
        $this->assertArrayHasKey('resort_batch_id', $data);
        $this->assertArrayHasKey('tasks', $data);
        $this->assertArrayHasKey('resort_batch_id_dns1', $data);

        // 验证任务数据
        $this->assertCount(1, $data['tasks']);
        $this->assertEquals('TEST001', $data['tasks'][0]['item_upc']);

        // 验证数据库中的 resort_batch_id 已更新
        $task1->refresh();
        $task2->refresh();
        $this->assertNotNull($task1->resort_batch_id);
        $this->assertNull($task2->resort_batch_id);
        $this->assertEquals($data['resort_batch_id'], $task1->resort_batch_id);
    }

    /**
     * 生成二次分拣批次 - 缺少条码参数
     * @group HybridPicking
     */
    public function testResortGetWhenBarcodeNotProvided()
    {
        $response = $this->adminSignIn()->post(
            route("admin.hybrid-picking.resort-get"),
            []
        );

        $response->assertStatus(422)
            ->assertSee('\u8bf7\u8f93\u5165\u5546\u54c1\u6761\u7801');
    }

    /**
     * 生成二次分拣批次 - 未找到可分拣任务
     * @group HybridPicking
     */
    public function testResortGetWhenNoTasksAvailable()
    {
        $response = $this->adminSignIn()->post(
            route("admin.hybrid-picking.resort-get"),
            ['barcode' => 'NONEXISTENT']
        );

        $response->assertStatus(422)
            ->assertSee('\u672a\u627e\u5230\u53ef\u4e8c\u6b21\u5206\u62e3\u7684\u4efb\u52a1');
    }

    /**
     * 生成二次分拣批次 - 任务已有分拣批次ID
     * @group HybridPicking
     */
    public function testResortGetWhenTasksHaveBatchId()
    {
        // 创建已有分拣批次ID的任务
        $job = factory(HybridPickingOrderJob::class)->create([
            'state' => HybridPickingOrderJob::STATE_PICKING,
            'job_method' => HybridPickingOrderJob::JOB_METHOD_STANDARD,
        ]);

        $task = factory(HybridPickingOrderJobTask::class)->create([
            'job_id' => $job->id,
            'state' => HybridPickingOrderJobTask::STATE_PICKCOMPLETED,
            'item_upc' => 'TEST001',
            'exec_qty' => 5,
            'resort_batch_id' => 123456789 // 已有分拣批次ID
        ]);

        $response = $this->adminSignIn()->post(
            route("admin.hybrid-picking.resort-get"),
            ['barcode' => 'TEST001']
        );

        $response->assertStatus(422)
            ->assertSee('\u672a\u627e\u5230\u53ef\u4e8c\u6b21\u5206\u62e3\u7684\u4efb\u52a1');
    }

    /**
     * 查询二次分拣批次任务 - 成功
     * @group HybridPicking
     */
    public function testResortQueryWhenValidBatchId()
    {
        // 创建测试数据
        $resortBatchId = 123456789;
        $job = factory(HybridPickingOrderJob::class)->create([
            'state' => HybridPickingOrderJob::STATE_RESORTING,
            'job_method' => HybridPickingOrderJob::JOB_METHOD_STANDARD,
            'label_sn' => 'LABEL001'
        ]);

        $task1 = factory(HybridPickingOrderJobTask::class)->create([
            'job_id' => $job->id,
            'state' => HybridPickingOrderJobTask::STATE_PICKCOMPLETED,
            'item_upc' => 'TEST001',
            'exec_qty' => 5,
            'resort_batch_id' => $resortBatchId
        ]);

        $task1->commodity->platformBarCodes = 'IMOLDBARCODE,IMALSOBARCODE';
        $task1->commodity->save();

        $task2 = factory(HybridPickingOrderJobTask::class)->create([
            'job_id' => $job->id,
            'state' => HybridPickingOrderJobTask::STATE_PICKCOMPLETED,
            'item_upc' => 'TEST001',
            'exec_qty' => 3,
            'resort_batch_id' => $resortBatchId
        ]);

        $response = $this->adminSignIn()->post(
            route("admin.hybrid-picking.resort-query"),
            ['resort_batch_id' => $resortBatchId]
        );

        $response->assertJsonFragment([
            'old_barcodes' => 'IMOLDBARCODE,IMALSOBARCODE'
        ]);

        $response->assertStatus(200);
        $data = $response->json('data');

        // 验证返回的数据结构
        $this->assertArrayHasKey('resort_batch_id', $data);
        $this->assertArrayHasKey('tasks', $data);
        $this->assertEquals($resortBatchId, $data['resort_batch_id']);

        // 验证任务数据
        $this->assertCount(2, $data['tasks']);
        $this->assertEquals('TEST001', $data['tasks'][0]['item_upc']);
        $this->assertEquals('TEST001', $data['tasks'][1]['item_upc']);
        $this->assertEquals($resortBatchId, $data['tasks'][0]['resort_batch_id']);
        $this->assertEquals($resortBatchId, $data['tasks'][1]['resort_batch_id']);

        // 手持设备只返回第一个任务
        $response = $this->adminSignIn()->post(
            route("admin.hybrid-picking.resort-query"),
            ['resort_batch_id' => $resortBatchId, 'deviceType' => 'pda']
        );

        $response->assertStatus(200);
        $data = $response->json('data');
        $this->assertCount(1, $data['tasks']);
        $this->assertEquals('TEST001', $data['tasks'][0]['item_upc']);
        $this->assertEquals($resortBatchId, $data['tasks'][0]['resort_batch_id']);
    }

    /**
     * 查询二次分拣批次任务 - 缺少批次ID参数
     * @group HybridPicking
     */
    public function testResortQueryWhenBatchIdNotProvided()
    {
        $response = $this->adminSignIn()->post(
            route("admin.hybrid-picking.resort-query"),
            []
        );

        $response->assertStatus(422)
            ->assertSee('\u8bf7\u8f93\u5165\u4e8c\u6b21\u5206\u62e3\u6279\u6b21ID');
    }

    /**
     * 查询二次分拣批次任务 - 未找到对应批次任务
     * @group HybridPicking
     */
    public function testResortQueryWhenBatchIdNotFound()
    {
        $response = $this->adminSignIn()->post(
            route("admin.hybrid-picking.resort-query"),
            ['resort_batch_id' => 999999999]
        );

        $response->assertStatus(422)
            ->assertSee('\u672a\u627e\u5230\u5bf9\u5e94\u6279\u6b21\u7684\u4e8c\u6b21\u5206\u62e3\u7684\u4efb\u52a1');
    }

    /**
     * 查询二次分拣批次任务 - 任务状态不正确
     * @group HybridPicking
     */
    public function testResortQueryWhenTaskStateWrong()
    {
        // 创建状态不正确的任务
        $resortBatchId = 123456789;
        $job = factory(HybridPickingOrderJob::class)->create([
            'state' => HybridPickingOrderJob::STATE_PICKING,
            'job_method' => HybridPickingOrderJob::JOB_METHOD_STANDARD,
        ]);

        $task = factory(HybridPickingOrderJobTask::class)->create([
            'job_id' => $job->id,
            'state' => HybridPickingOrderJobTask::STATE_SORTED, // 错误状态
            'item_upc' => 'TEST001',
            'exec_qty' => 5,
            'resort_batch_id' => $resortBatchId
        ]);

        $response = $this->adminSignIn()->post(
            route("admin.hybrid-picking.resort-query"),
            ['resort_batch_id' => $resortBatchId]
        );

        $response->assertStatus(422)
            ->assertJsonFragment(['message' => '未找到对应批次的二次分拣的任务']);
    }

    /**
     * @group HybridPicking
     */
    public function testResortScanToteSuccess()
    {
        $states = [HybridPickingOrderJob::STATE_WAITING_FOR_RESORT, HybridPickingOrderJob::STATE_RESORTING];
        $tote = factory(RobotTote::class)->create();
        $job = factory(HybridPickingOrderJob::class)->create([
            'tote_sn' => $tote->tote_sn,
            'tote_id' => $tote->id,
            'state' => $states[array_rand($states)],
            'job_method' => HybridPickingOrderJob::JOB_METHOD_STANDARD,
        ]);
        $task = factory(HybridPickingOrderJobTask::class)->create([
            'job_id' => $job->id,
            'state' => HybridPickingOrderJobTask::STATE_PICKCOMPLETED,
        ]);

        $task->commodity->platformBarCodes = 'IMOLDBARCODE,IMALSOOLDBARCODE';
        $task->commodity->save();

        $response = $this->adminSignIn()->post(route('admin.hybrid-picking.resort-scan-tote'), [
            'tote_sn' => $tote->tote_sn,
            'warehouse_id' => $tote->warehouse_id,
        ]);

        $response->assertJsonFragment(['old_barcodes' => 'IMOLDBARCODE,IMALSOOLDBARCODE']);
        $response->assertStatus(200);
        $this->assertEquals($job->id, data_get($response->json(), 'data.tasks.0.job_id'));
    }

    /**
     * @group HybridPicking
     */
    public function testResortScanToteWhenToteNotFound()
    {
        $response = $this->adminSignIn()->post(route('admin.hybrid-picking.resort-scan-tote'), [
            'tote_sn' => 'NON-EXISTENT-TOTE',
            'warehouse_id' => 1,
        ]);

        $response->assertStatus(422)->assertJsonFragment(['message' => '料箱编号不存在']);
    }

    /**
     * @group HybridPicking
     */
    public function testResortScanToteWhenNoTasks()
    {
        $tote = factory(RobotTote::class)->create();
        $response = $this->adminSignIn()->post(route('admin.hybrid-picking.resort-scan-tote'), [
            'tote_sn' => $tote->tote_sn,
            'warehouse_id' => $tote->warehouse_id,
        ]);

        $response->assertStatus(422)->assertJsonFragment(['message' => '该料箱没有二次分拣的任务']);
    }

    /**
     * @group HybridPicking
     */
    public function testResortScanWallSuccess()
    {
        $states = [HybridPickingOrderJob::STATE_WAITING_FOR_RESORT, HybridPickingOrderJob::STATE_RESORTING];
        $tote = factory(RobotTote::class)->create();
        $wall = factory(HybridPickingWall::class)->create([
            'warehouse_id' => $tote->warehouse_id,
            'current_tote_id' => null,
        ]);
        factory(HybridPickingWallCell::class)->create(['wall_id' => $wall->id]);
        $job = factory(HybridPickingOrderJob::class)->create([
            'tote_sn' => $tote->tote_sn,
            'tote_id' => $tote->id,
            'state' => $states[array_rand($states)],
            'job_method' => HybridPickingOrderJob::JOB_METHOD_STANDARD,
        ]);
        $task = factory(HybridPickingOrderJobTask::class)->create([
            'job_id' => $job->id,
            'state' => HybridPickingOrderJobTask::STATE_PICKCOMPLETED,
        ]);

        $task->commodity->platformBarCodes = 'IMOLDBARCODE,IMALSOOLDBARCODE';
        $task->commodity->save();

        $response = $this->adminSignIn()->post(route('admin.hybrid-picking.resort-scan-wall'), [
            'tote_sn' => $tote->tote_sn,
            'wall_sn' => $wall->name,
            'warehouse_id' => $wall->warehouse_id,
        ]);

        $response->assertJsonFragment(['old_barcodes' => 'IMOLDBARCODE,IMALSOOLDBARCODE']);
        $response->assertStatus(200);
        $this->assertEquals($wall->id, data_get($response->json(), 'data.wall.id'));
        $response->assertJsonPath('data.alreadyBindWall', false);
        $this->assertDatabaseHas('hybrid_picking_walls', ['id' => $wall->id, 'current_tote_id' => $tote->id]);
    }

    /**
     * @group HybridPicking
     */
    public function testResortScanWallWhenAlreadyBound()
    {
        $states = [HybridPickingOrderJob::STATE_WAITING_FOR_RESORT, HybridPickingOrderJob::STATE_RESORTING];
        $tote = factory(RobotTote::class)->create();
        $wall = factory(HybridPickingWall::class)->create([
            'warehouse_id' => $tote->warehouse_id,
            'current_tote_id' => $tote->id,
        ]);
        $job = factory(HybridPickingOrderJob::class)->create([
            'tote_sn' => $tote->tote_sn,
            'tote_id' => $tote->id,
            'state' => $states[array_rand($states)],
            'job_method' => HybridPickingOrderJob::JOB_METHOD_STANDARD,
        ]);
        factory(HybridPickingOrderJobTask::class)->create([
            'job_id' => $job->id,
            'state' => HybridPickingOrderJobTask::STATE_PICKCOMPLETED,
        ]);

        $response = $this->adminSignIn()->post(route('admin.hybrid-picking.resort-scan-wall'), [
            'tote_sn' => $tote->tote_sn,
            'wall_sn' => $wall->name,
            'warehouse_id' => $wall->warehouse_id,
        ]);

        $response->assertStatus(200);
        $this->assertEquals($wall->id, data_get($response->json(), 'data.wall.id'));
        $response->assertJsonPath('data.alreadyBindWall', true);
    }

    /**
     * @group HybridPicking
     */
    public function testResortScanWallFailWhenWallBoundToOtherTote()
    {
        $tote1 = factory(RobotTote::class)->create();
        $tote2 = factory(RobotTote::class)->create(['warehouse_id' => $tote1->warehouse_id]);
        $wall = factory(HybridPickingWall::class)->create([
            'warehouse_id' => $tote1->warehouse_id,
            'current_tote_id' => $tote2->id,
        ]);

        $response = $this->adminSignIn()->post(route('admin.hybrid-picking.resort-scan-wall'), [
            'tote_sn' => $tote1->tote_sn,
            'wall_sn' => $wall->name,
            'warehouse_id' => $wall->warehouse_id,
        ]);
        $response->assertStatus(422)->assertJsonFragment(['message' => '当前分拣墙已绑定其他料箱']);
    }

    /**
     * @group HybridPicking
     */
    public function testResortScanWallFailWhenToteBoundToOtherWall()
    {
        $tote = factory(RobotTote::class)->create();
        $wall1 = factory(HybridPickingWall::class)->create([
            'warehouse_id' => $tote->warehouse_id,
            'current_tote_id' => $tote->id,
        ]);
        $wall2 = factory(HybridPickingWall::class)->create([
            'warehouse_id' => $tote->warehouse_id,
        ]);

        $response = $this->adminSignIn()->post(route('admin.hybrid-picking.resort-scan-wall'), [
            'tote_sn' => $tote->tote_sn,
            'wall_sn' => $wall2->name,
            'warehouse_id' => $wall2->warehouse_id,
        ]);
        $response->assertStatus(422)->assertJsonFragment(['message' => '该料箱已绑定其它分拣墙，请勿重复绑定']);
    }

    /**
     * @group HybridPicking
     */
    public function testResortScanBarcodeSuccess()
    {
        $tote = factory(RobotTote::class)->create();
        $wall = factory(HybridPickingWall::class)->create([
            'warehouse_id' => $tote->warehouse_id,
            'current_tote_id' => $tote->id,
        ]);
        $job = factory(HybridPickingOrderJob::class)->create([
            'tote_sn' => $tote->tote_sn,
            'tote_id' => $tote->id,
            'state' => HybridPickingOrderJob::STATE_RESORTING,
            'job_method' => HybridPickingOrderJob::JOB_METHOD_STANDARD,
        ]);
        $task = factory(HybridPickingOrderJobTask::class)->create([
            'job_id' => $job->id,
            'state' => HybridPickingOrderJobTask::STATE_PICKCOMPLETED,
        ]);

        $task->commodity->platformBarCodes = 'IMOLDBACODE1,IMALSOOLDBARCODE2';
        $task->commodity->save();

        $response = $this->adminSignIn()->post(route('admin.hybrid-picking.resort-scan-barcode'), [
            'tote_sn' => $tote->tote_sn,
            'barcode' => $task->item_upc,
            'warehouse_id' => $tote->warehouse_id,
        ]);

        $response->assertJsonFragment([
            'old_barcodes' => 'IMOLDBACODE1,IMALSOOLDBARCODE2'
        ]);

        $response->assertStatus(200);
        $this->assertEquals($task->id, data_get($response->json(), 'data.task.id'));
        $this->assertEquals($wall->id, data_get($response->json(), 'data.wall.id'));

        // 根据商品旧条码查询
        $oldBarcode = 'IMOLDBACODE,IMALSOOLDBARCODE';
        factory(Commodity::class)->create([
            'barCode' => $task->item_upc,
            'platformBarCodes' => $oldBarcode,
        ]);

        $response = $this->adminSignIn()->post(route('admin.hybrid-picking.resort-scan-barcode'), [
            'tote_sn' => $tote->tote_sn,
            'barcode' => 'IMOLDBACODE',
            'warehouse_id' => $tote->warehouse_id,
        ]);

        $response->assertStatus(200);
        $this->assertEquals($task->id, data_get($response->json(), 'data.task.id'));
        $this->assertEquals($wall->id, data_get($response->json(), 'data.wall.id'));

        $response = $this->adminSignIn()->post(route('admin.hybrid-picking.resort-scan-barcode'), [
            'tote_sn' => $tote->tote_sn,
            'barcode' => 'IMALSOOLDBARCODE',
            'warehouse_id' => $tote->warehouse_id,
        ]);

        $response->assertStatus(200);
        $this->assertEquals($task->id, data_get($response->json(), 'data.task.id'));
        $this->assertEquals($wall->id, data_get($response->json(), 'data.wall.id'));
    }

    /**
     * @group HybridPicking
     */
    public function testResortScanBarcodeWhenToteNotBound()
    {
        $tote = factory(RobotTote::class)->create();
        $job = factory(HybridPickingOrderJob::class)->create([
            'tote_sn' => $tote->tote_sn,
            'tote_id' => $tote->id,
            'state' => HybridPickingOrderJob::STATE_PICKING,
            'job_method' => HybridPickingOrderJob::JOB_METHOD_STANDARD,
        ]);
        $task = factory(HybridPickingOrderJobTask::class)->create([
            'job_id' => $job->id,
            'state' => HybridPickingOrderJobTask::STATE_PICKCOMPLETED,
        ]);

        $response = $this->adminSignIn()->post(route('admin.hybrid-picking.resort-scan-barcode'), [
            'tote_sn' => $tote->tote_sn,
            'barcode' => $task->item_upc,
            'warehouse_id' => $tote->warehouse_id,
        ]);

        $response->assertStatus(422)->assertJsonFragment(['message' => '该料箱未绑定分拣墙，请先绑定分拣墙']);
    }

    /**
     * @group HybridPicking
     */
    public function testResortScanBarcodeWhenNoTask()
    {
        $tote = factory(RobotTote::class)->create();
        $wall = factory(HybridPickingWall::class)->create([
            'warehouse_id' => $tote->warehouse_id,
            'current_tote_id' => $tote->id,
        ]);

        $response = $this->adminSignIn()->post(route('admin.hybrid-picking.resort-scan-barcode'), [
            'tote_sn' => $tote->tote_sn,
            'barcode' => 'NON-EXISTENT-BARCODE',
            'warehouse_id' => $tote->warehouse_id,
        ]);

        $response->assertStatus(422)->assertJsonFragment(['message' => '该条码没有二次分拣任务']);
    }

    /**
     * 通过分拣墙格位编码获取对应出库单 - 成功
     * @group HybridPicking
     */
    public function testScanOrderWhenWallCellProvided()
    {
        $cell = factory(HybridPickingWallCell::class)->create([
            'name' => $this->faker->lexify('W-??????????'),
            'warehouse_id' => 1
        ]);
        $job = factory(HybridPickingOrderJob::class)->create([
            'resort_wall_cell' => $cell->name,
            'state' => HybridPickingOrderJob::STATE_WAITING_FOR_OUTBOUND,
            'warehouse_id' => 1
        ]);
        $cell->current_job_id = $job->id;
        $cell->save();

        $task = factory(HybridPickingOrderJobTask::class)->create([
            'job_id' => $job->id,
            'state' => HybridPickingOrderJobTask::STATE_SORTED,
        ]);

        $order = OutboundOrder::find($task->orderable_id);
        $order->state = OutboundOrder::STATE_SORTED;
        $order->save();

        $this->adminSignIn()->get(
            route("admin.hybrid-picking.scan-order", ['query' => $cell->name]),
        )->assertStatus(200)
        ->assertSee($order->orderId);

        $this->assertEquals(HybridPickingOrderJobTask::STATE_SCANNED, $task->refresh()->state);
        $this->assertEquals(HybridPickingOrderJob::STATE_SCANNED, $job->refresh()->state);
    }

    /**
     * 通过分拣墙格位编码获取对应出库单 - 失败，工作状态不正确
     * @group HybridPicking
     */
    public function testScanOrderWhenWallCellProvidedButJobNotSorted()
    {
        $cell = factory(HybridPickingWallCell::class)->create([
            'name' => $this->faker->lexify('W-??????????'),
            'warehouse_id' => 1
        ]);
        $job = factory(HybridPickingOrderJob::class)->create([
            'resort_wall_cell' => $cell->name,
            'state' => HybridPickingOrderJob::STATE_PICKING, // an incorrect state
            'warehouse_id' => 1
        ]);
        $cell->current_job_id = $job->id;
        $cell->save();

        factory(HybridPickingOrderJobTask::class)->create([
            'job_id' => $job->id,
            'state' => HybridPickingOrderJobTask::STATE_SORTED,
        ]);


        $this->adminSignIn()->get(
            route("admin.hybrid-picking.scan-order", ['query' => $cell->name]),
        )->assertStatus(422)
        ->assertJsonFragment(['message' => '该分拣墙格子的订单尚未完成二次分拣']);
    }

    /**
     * 获取混合拣货作业状态统计 - 有数据成功
     * @group HybridPicking
     */
    public function testStatusWhenHasData()
    {
        $warehouseId = 1;

        // 创建单件拣货作业数据
        factory(HybridPickingOrderJob::class)->create([
            'warehouse_id' => $warehouseId,
            'job_method' => HybridPickingOrderJob::JOB_METHOD_SINGLE,
            'state' => HybridPickingOrderJob::STATE_WAITING_FOR_PICKING,
        ]);

        factory(HybridPickingOrderJob::class)->create([
            'warehouse_id' => $warehouseId,
            'job_method' => HybridPickingOrderJob::JOB_METHOD_SINGLE,
            'state' => HybridPickingOrderJob::STATE_PICKING,
        ]);

        factory(HybridPickingOrderJob::class)->create([
            'warehouse_id' => $warehouseId,
            'job_method' => HybridPickingOrderJob::JOB_METHOD_SINGLE,
            'state' => HybridPickingOrderJob::STATE_WAITING_FOR_OUTBOUND,
        ]);

        // 创建标准拣货作业数据
        factory(HybridPickingOrderJob::class)->create([
            'warehouse_id' => $warehouseId,
            'job_method' => HybridPickingOrderJob::JOB_METHOD_STANDARD,
            'state' => HybridPickingOrderJob::STATE_WAITING_FOR_PICKING,
        ]);

        factory(HybridPickingOrderJob::class)->create([
            'warehouse_id' => $warehouseId,
            'job_method' => HybridPickingOrderJob::JOB_METHOD_STANDARD,
            'state' => HybridPickingOrderJob::STATE_PICKING,
        ]);

        factory(HybridPickingOrderJob::class)->create([
            'warehouse_id' => $warehouseId,
            'job_method' => HybridPickingOrderJob::JOB_METHOD_STANDARD,
            'state' => HybridPickingOrderJob::STATE_WAITING_FOR_RESORT,
        ]);

        factory(HybridPickingOrderJob::class)->create([
            'warehouse_id' => $warehouseId,
            'job_method' => HybridPickingOrderJob::JOB_METHOD_STANDARD,
            'state' => HybridPickingOrderJob::STATE_RESORTING,
        ]);

        factory(HybridPickingOrderJob::class, 2)->create([
            'warehouse_id' => $warehouseId,
            'job_method' => HybridPickingOrderJob::JOB_METHOD_STANDARD,
            'state' => HybridPickingOrderJob::STATE_WAITING_FOR_OUTBOUND,
        ]);

        // 创建分拣墙和料箱数据
        $tote1 = factory(RobotTote::class)->create([
            'warehouse_id' => $warehouseId,
        ]);

        $tote2 = factory(RobotTote::class)->create([
            'warehouse_id' => $warehouseId,
        ]);

        $wall1 = factory(HybridPickingWall::class)->create([
            'warehouse_id' => $warehouseId,
            'name' => 'W-001',
            'current_tote_id' => $tote1->id,
        ]);

        $wall2 = factory(HybridPickingWall::class)->create([
            'warehouse_id' => $warehouseId,
            'name' => 'W-002',
            'current_tote_id' => $tote2->id,
        ]);

        $wall3 = factory(HybridPickingWall::class)->create([
            'warehouse_id' => $warehouseId,
            'name' => 'W-003',
            'current_tote_id' => null,
        ]);

        $response = $this->adminSignIn()->get(
            route("admin.hybrid-picking.status", ['warehouse_id' => $warehouseId])
        );

        $response->assertStatus(200);
        $data = $response->json('data');

        // 验证返回的数据结构
        $this->assertArrayHasKey('jobs', $data);
        $this->assertArrayHasKey('walls', $data);

        // 验证单件拣货作业统计
        $singleJobs = $data['jobs'][HybridPickingOrderJob::JOB_METHOD_SINGLE];
        $this->assertEquals(1, $singleJobs[HybridPickingOrderJob::STATE_WAITING_FOR_PICKING]);
        $this->assertEquals(1, $singleJobs[HybridPickingOrderJob::STATE_PICKING]);
        $this->assertEquals(1, $singleJobs[HybridPickingOrderJob::STATE_WAITING_FOR_OUTBOUND]);
        $this->assertEquals(0, $singleJobs[HybridPickingOrderJob::STATE_WAITING_FOR_MANUAL]);

        // 验证标准拣货作业统计
        $standardJobs = $data['jobs'][HybridPickingOrderJob::JOB_METHOD_STANDARD];
        $this->assertEquals(1, $standardJobs[HybridPickingOrderJob::STATE_WAITING_FOR_PICKING]);
        $this->assertEquals(1, $standardJobs[HybridPickingOrderJob::STATE_PICKING]);
        $this->assertEquals(1, $standardJobs[HybridPickingOrderJob::STATE_WAITING_FOR_RESORT]);
        $this->assertEquals(1, $standardJobs[HybridPickingOrderJob::STATE_RESORTING]);
        $this->assertEquals(2, $standardJobs[HybridPickingOrderJob::STATE_WAITING_FOR_OUTBOUND]);
        $this->assertEquals(0, $standardJobs[HybridPickingOrderJob::STATE_WAITING_FOR_MANUAL]);

        // 验证分拣墙数据
        $this->assertCount(3, $data['walls']);
        $this->assertEquals('W-001', $data['walls'][0]['name']);
        $this->assertEquals($tote1->tote_sn, $data['walls'][0]['tote_name']);
        $this->assertEquals('W-002', $data['walls'][1]['name']);
        $this->assertEquals($tote2->tote_sn, $data['walls'][1]['tote_name']);
        $this->assertEquals('W-003', $data['walls'][2]['name']);
        $this->assertNull($data['walls'][2]['tote_name']);
    }

    /**
     * 获取混合拣货作业状态统计 - 无数据成功
     * @group HybridPicking
     */
    public function testStatusWhenNoData()
    {
        $warehouseId = 1;

        $response = $this->adminSignIn()->get(
            route("admin.hybrid-picking.status", ['warehouse_id' => $warehouseId])
        );

        $response->assertStatus(200);
        $data = $response->json('data');

        // 验证返回的数据结构
        $this->assertArrayHasKey('jobs', $data);
        $this->assertArrayHasKey('walls', $data);

        // 验证单件拣货作业统计 - 所有状态都应该为 0
        $singleJobs = $data['jobs'][HybridPickingOrderJob::JOB_METHOD_SINGLE];
        $this->assertEquals(0, $singleJobs[HybridPickingOrderJob::STATE_WAITING_FOR_PICKING]);
        $this->assertEquals(0, $singleJobs[HybridPickingOrderJob::STATE_PICKING]);
        $this->assertEquals(0, $singleJobs[HybridPickingOrderJob::STATE_WAITING_FOR_OUTBOUND]);
        $this->assertEquals(0, $singleJobs[HybridPickingOrderJob::STATE_WAITING_FOR_MANUAL]);

        // 验证标准拣货作业统计 - 所有状态都应该为 0
        $standardJobs = $data['jobs'][HybridPickingOrderJob::JOB_METHOD_STANDARD];
        $this->assertEquals(0, $standardJobs[HybridPickingOrderJob::STATE_WAITING_FOR_PICKING]);
        $this->assertEquals(0, $standardJobs[HybridPickingOrderJob::STATE_PICKING]);
        $this->assertEquals(0, $standardJobs[HybridPickingOrderJob::STATE_WAITING_FOR_RESORT]);
        $this->assertEquals(0, $standardJobs[HybridPickingOrderJob::STATE_RESORTING]);
        $this->assertEquals(0, $standardJobs[HybridPickingOrderJob::STATE_WAITING_FOR_OUTBOUND]);
        $this->assertEquals(0, $standardJobs[HybridPickingOrderJob::STATE_WAITING_FOR_MANUAL]);

        // 验证分拣墙数据 - 应该为空数组
        $this->assertIsArray($data['walls']);
        $this->assertEmpty($data['walls']);
    }

    /**
     * 获取混合拣货作业状态统计 - 仅有分拣墙数据
     * @group HybridPicking
     */
    public function testStatusWhenOnlyWallsData()
    {
        $warehouseId = 1;

        // 只创建分拣墙数据，不创建作业数据
        $tote = factory(RobotTote::class)->create([
            'warehouse_id' => $warehouseId,
        ]);

        factory(HybridPickingWall::class)->create([
            'warehouse_id' => $warehouseId,
            'name' => 'W-100',
            'current_tote_id' => $tote->id,
        ]);

        factory(HybridPickingWall::class)->create([
            'warehouse_id' => $warehouseId,
            'name' => 'W-200',
            'current_tote_id' => null,
        ]);

        $response = $this->adminSignIn()->get(
            route("admin.hybrid-picking.status", ['warehouse_id' => $warehouseId])
        );

        $response->assertStatus(200);
        $data = $response->json('data');

        // 验证作业统计都为 0
        $singleJobs = $data['jobs'][HybridPickingOrderJob::JOB_METHOD_SINGLE];
        $standardJobs = $data['jobs'][HybridPickingOrderJob::JOB_METHOD_STANDARD];
        $this->assertEquals(0, array_sum($singleJobs));
        $this->assertEquals(0, array_sum($standardJobs));

        // 验证分拣墙数据正确
        $this->assertCount(2, $data['walls']);
        $this->assertEquals('W-100', $data['walls'][0]['name']);
        $this->assertEquals($tote->tote_sn, $data['walls'][0]['tote_name']);
        $this->assertEquals('W-200', $data['walls'][1]['name']);
        $this->assertNull($data['walls'][1]['tote_name']);
    }

    /**
     * 获取混合拣货作业状态统计 - 不同仓库的数据隔离
     * @group HybridPicking
     */
    public function testStatusWhenDifferentWarehouse()
    {
        $warehouseId1 = 1;
        $warehouseId2 = 2;

        // 为仓库1创建数据
        factory(HybridPickingOrderJob::class)->create([
            'warehouse_id' => $warehouseId1,
            'job_method' => HybridPickingOrderJob::JOB_METHOD_SINGLE,
            'state' => HybridPickingOrderJob::STATE_PICKING,
        ]);

        $tote1 = factory(RobotTote::class)->create([
            'warehouse_id' => $warehouseId1,
        ]);

        factory(HybridPickingWall::class)->create([
            'warehouse_id' => $warehouseId1,
            'name' => 'W1-001',
            'current_tote_id' => $tote1->id,
        ]);

        // 为仓库2创建数据
        factory(HybridPickingOrderJob::class)->create([
            'warehouse_id' => $warehouseId2,
            'job_method' => HybridPickingOrderJob::JOB_METHOD_STANDARD,
            'state' => HybridPickingOrderJob::STATE_RESORTING,
        ]);

        $tote2 = factory(RobotTote::class)->create([
            'warehouse_id' => $warehouseId2,
        ]);

        factory(HybridPickingWall::class)->create([
            'warehouse_id' => $warehouseId2,
            'name' => 'W2-001',
            'current_tote_id' => $tote2->id,
        ]);

        // 查询仓库1的数据
        $response1 = $this->adminSignIn()->get(
            route("admin.hybrid-picking.status", ['warehouse_id' => $warehouseId1])
        );

        $response1->assertStatus(200);
        $data1 = $response1->json('data');

        // 验证仓库1只有自己的数据
        $this->assertEquals(1, $data1['jobs'][HybridPickingOrderJob::JOB_METHOD_SINGLE][HybridPickingOrderJob::STATE_PICKING]);
        $this->assertEquals(0, $data1['jobs'][HybridPickingOrderJob::JOB_METHOD_STANDARD][HybridPickingOrderJob::STATE_RESORTING]);
        $this->assertCount(1, $data1['walls']);
        $this->assertEquals('W1-001', $data1['walls'][0]['name']);

        // 查询仓库2的数据
        $response2 = $this->adminSignIn()->get(
            route("admin.hybrid-picking.status", ['warehouse_id' => $warehouseId2])
        );

        $response2->assertStatus(200);
        $data2 = $response2->json('data');

        // 验证仓库2只有自己的数据
        $this->assertEquals(0, $data2['jobs'][HybridPickingOrderJob::JOB_METHOD_SINGLE][HybridPickingOrderJob::STATE_PICKING]);
        $this->assertEquals(1, $data2['jobs'][HybridPickingOrderJob::JOB_METHOD_STANDARD][HybridPickingOrderJob::STATE_RESORTING]);
        $this->assertCount(1, $data2['walls']);
        $this->assertEquals('W2-001', $data2['walls'][0]['name']);
    }
}
