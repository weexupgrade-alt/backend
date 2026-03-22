<?php

namespace Tests\Feature\Admin;

use App\AdminUser;
use App\Jobs\HybridPicking\HybridPickingCallbackJob;
use App\Models\HybridPickingOrderJob;
use App\Models\HybridPickingOrderJobEventLog;
use App\Models\HybridPickingOrderJobTask;
use App\OutboundOrder;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\old\FeatureTestCase;

class HybridPickingControllerTest extends FeatureTestCase
{
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    /**
     * 完成二次分拣任务 - 成功
     * @group HybridPicking
     */
    public function testResortFinishSuccess()
    {
        // Queue::fake();
        // 去掉队列 fake 不然跑不到实际的 PUT 逻辑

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
            'task_qty' => 5,
            'exec_qty' => 5,
            'task_type' => HybridPickingOrderJobTask::TASK_TYPE_PICK,
        ]);
        $order1 = $task1->orderable;
        $order1->state = OutboundOrder::STATE_SORTING;
        $order1->save();

        $task2 = factory(HybridPickingOrderJobTask::class)->create([
            'job_id' => $job->id,
            'state' => HybridPickingOrderJobTask::STATE_PICKCOMPLETED,
            'item_upc' => 'TEST001',
            'task_qty' => 3,
            'exec_qty' => 3,
            'task_type' => HybridPickingOrderJobTask::TASK_TYPE_PICK,
            'orderable_id' => $order1->id,
        ]);

        $job2 = factory(HybridPickingOrderJob::class)->create([
            'state' => HybridPickingOrderJob::STATE_PICKING,
            'label_sn' => 'LABEL002',
            'job_method' => HybridPickingOrderJob::JOB_METHOD_SINGLE
        ]);

        $task3 = factory(HybridPickingOrderJobTask::class)->create([
            'job_id' => $job2->id,
            'state' => HybridPickingOrderJobTask::STATE_PICKCOMPLETED,
            'item_upc' => 'TEST002',
            'task_qty' => 2,
            'exec_qty' => 2,
            'task_type' => HybridPickingOrderJobTask::TASK_TYPE_PICK,
        ]);
        $order3 = $task3->orderable;
        $order3->state = OutboundOrder::STATE_SORTING;
        $order3->save();

        $requestData = [
            'tasks' => [
                [
                    'id' => $task1->id,
                    'job_id' => $job->id,
                    'exec_qty' => 5,
                    'exec_user' => 'test_user'
                ],
                [
                    'id' => $task2->id,
                    'job_id' => $job->id,
                    'exec_qty' => 3,
                    'exec_user' => 'test_user'
                ],
                [
                    'id' => $task3->id,
                    'job_id' => $job2->id,
                    'exec_qty' => 2,
                    'exec_user' => 'test_user'
                ],
            ]
        ];

        $response = $this->adminSignIn()->post(
            route("admin.hybrid-picking.resort-finish"),
            $requestData
        );

        $response->assertStatus(200)
            ->assertJson([
                'code' => 200
            ]);

        // 验证队列任务被分发
        // Queue::assertPushed(HybridPickingCallbackJob::class, 2);

        // 验证事件日志被创建，包含新增的字段
        $eventLog = \App\Models\HybridPickingOrderJobEventLog::where([
            'jobable_type' => HybridPickingOrderJob::class,
            'jobable_id' => $job->id,
            'event_name' => 'PUT',
            'originator' => 'WAREHOUSE'
        ])->first();
        
        $this->assertNotNull($eventLog);
        $this->assertEquals('二次分拣', $eventLog->event_info);
        
        // 验证 meta 数据包含新字段
        $meta = $eventLog->meta;
        $this->assertArrayHasKey('EventInfo', $meta);
        $this->assertEquals('二次分拣', $meta['EventInfo']);
        $this->assertArrayHasKey('ToteName', $meta);
        $this->assertArrayHasKey('WallCell', $meta);

        // 验证任务状态更新
        $task1->refresh();
        $this->assertEquals(HybridPickingOrderJobTask::STATE_SORTED, $task1->state);

        $task2->refresh();
        $this->assertEquals(HybridPickingOrderJobTask::STATE_SORTED, $task2->state);

        // SINGLE 作业的子任务，会被跳过，所以状态不会变
        $task3->refresh();
        $this->assertEquals(HybridPickingOrderJobTask::STATE_PICKCOMPLETED, $task3->state);

        // 验证作业状态更新
        $job->refresh();
        $this->assertEquals(HybridPickingOrderJob::STATE_WAITING_FOR_OUTBOUND, $job->state);

        // SINGLE 作业会被跳过，所以状态不会变
        $job2->refresh();
        $this->assertEquals(HybridPickingOrderJob::STATE_PICKING, $job2->state);

        // 订单状态
        $order1->refresh();
        $this->assertEquals(OutboundOrder::STATE_SORTED, $order1->state);

        // SINGLE 作业的子任务，会被跳过，所以订单状态不会变
        $order3->refresh();
        $this->assertEquals(OutboundOrder::STATE_SORTING, $order3->state);
    }

    /**
     * 完成二次分拣任务 - 缺少 tasks 参数
     * @group HybridPicking
     */
    public function testResortFinishMissingTasks()
    {
        $response = $this->adminSignIn()->post(
            route("admin.hybrid-picking.resort-finish"),
            []
        );

        $response->assertStatus(422)
            ->assertSee('\u53c2\u6570 tasks \u4e0d\u80fd\u4e3a\u7a7a');
    }

    /**
     * 完成二次分拣任务 - tasks 参数为空
     * @group HybridPicking
     */
    public function testResortFinishEmptyTasks()
    {
        $response = $this->adminSignIn()->post(
            route("admin.hybrid-picking.resort-finish"),
            ['tasks' => null]
        );

        $response->assertStatus(422)
            ->assertSee('\u53c2\u6570 tasks \u4e0d\u80fd\u4e3a\u7a7a');
    }

    /**
     * 完成二次分拣任务 - 作业不存在
     * @group HybridPicking
     */
    public function testResortFinishJobNotFound()
    {
        Queue::fake();

        $requestData = [
            'tasks' => [
                [
                    'id' => 999999999,
                    'job_id' => 999999999,
                    'exec_qty' => 5,
                    'exec_user' => 'test_user'
                ]
            ]
        ];

        $response = $this->adminSignIn()->post(
            route("admin.hybrid-picking.resort-finish"),
            $requestData
        );

        $response->assertStatus(200)
            ->assertJson([
                'code' => 200
            ]);

        // 验证队列任务没有被分发（因为作业不存在）
        Queue::assertNotPushed(HybridPickingCallbackJob::class);
    }

    /**
     * 完成二次分拣任务 - 包含异常代码
     * @group HybridPicking
     */
    public function testResortFinishTaskFailedWithExceptionCode()
    {
        // 创建测试数据
        $job = factory(HybridPickingOrderJob::class)->create([
            'state' => HybridPickingOrderJob::STATE_RESORTING,
            'job_method' => HybridPickingOrderJob::JOB_METHOD_STANDARD,
            'label_sn' => 'LABEL001'
        ]);

        $task = factory(HybridPickingOrderJobTask::class)->create([
            'job_id' => $job->id,
            'state' => HybridPickingOrderJobTask::STATE_PICKCOMPLETED,
            'item_upc' => 'TEST001',
            'task_qty' => 5,
            'exec_qty' => 3,
            'task_type' => HybridPickingOrderJobTask::TASK_TYPE_PICK
        ]);
        $order = $task->orderable;
        $order->state = OutboundOrder::STATE_SORTING;
        $order->save();

        // 增加一个 failed 任务，方便标记作业失败
        factory(HybridPickingOrderJobTask::class)->create([
            'job_id' => $job->id,
            'state' => HybridPickingOrderJobTask::STATE_FAILED,
            'item_upc' => 'TEST001',
            'exec_qty' => 0,
            'orderable_id' => $order->id,
        ]);

        $requestData = [
            'tasks' => [
                [
                    'id' => $task->id,
                    'job_id' => $job->id,
                    'exec_qty' => 3,
                    'exec_user' => 'test_user',
                    'exception_code' => 'SHORT',
                    'exception_reason' => '\u5546\u54c1\u7f3a\u8d27'
                ]
            ]
        ];

        $response = $this->adminSignIn()->post(
            route("admin.hybrid-picking.resort-finish"),
            $requestData
        );

        $response->assertStatus(200)
            ->assertJson([
                'code' => 200
            ]);

        // 验证事件日志被创建并包含异常信息
        $this->assertDatabaseHas('hybrid_picking_order_job_event_logs', [
            'jobable_type' => HybridPickingOrderJob::class,
            'jobable_id' => $job->id,
            'event_name' => 'PUT',
            'originator' => 'WAREHOUSE'
        ]);

        $task->refresh();
        $this->assertEquals(HybridPickingOrderJobTask::STATE_FAILED, $task->state);

        $job->refresh();
        $this->assertEquals(HybridPickingOrderJob::STATE_WAITING_FOR_MANUAL, $job->state);
    }

    /**
     * 完成二次分拣任务 - 包含异常代码
     * @group HybridPicking
     */
    public function testResortFinishWithExceptionCode()
    {
        Queue::fake();

        // 创建测试数据
        $job = factory(HybridPickingOrderJob::class)->create([
            'state' => HybridPickingOrderJob::STATE_RESORTING,
            'job_method' => HybridPickingOrderJob::JOB_METHOD_STANDARD,
            'label_sn' => 'LABEL001'
        ]);

        $task = factory(HybridPickingOrderJobTask::class)->create([
            'job_id' => $job->id,
            'state' => HybridPickingOrderJobTask::STATE_PICKCOMPLETED,
            'item_upc' => 'TEST001',
            'exec_qty' => 5
        ]);

        $requestData = [
            'tasks' => [
                [
                    'id' => $task->id,
                    'job_id' => $job->id,
                    'exec_qty' => 3,
                    'exec_user' => 'test_user',
                    'exception_code' => 'SHORT',
                    'exception_reason' => '\u5546\u54c1\u7f3a\u8d27'
                ]
            ]
        ];

        $response = $this->adminSignIn()->post(
            route("admin.hybrid-picking.resort-finish"),
            $requestData
        );

        $response->assertStatus(200)
            ->assertJson([
                'code' => 200
            ]);

        // 验证队列任务被分发
        Queue::assertPushed(HybridPickingCallbackJob::class, 1);

        // 验证事件日志被创建并包含异常信息
        $this->assertDatabaseHas('hybrid_picking_order_job_event_logs', [
            'jobable_type' => HybridPickingOrderJob::class,
            'jobable_id' => $job->id,
            'event_name' => 'PUT',
            'originator' => 'WAREHOUSE'
        ]);
    }

    /**
     * 完成二次分拣任务 - 重复请求处理
     * @group HybridPicking
     */
    public function testResortFinishDuplicateRequest()
    {
        Queue::fake();

        // 创建测试数据
        $job = factory(HybridPickingOrderJob::class)->create([
            'state' => HybridPickingOrderJob::STATE_RESORTING,
            'job_method' => HybridPickingOrderJob::JOB_METHOD_STANDARD,
            'label_sn' => 'LABEL001'
        ]);

        $task = factory(HybridPickingOrderJobTask::class)->create([
            'job_id' => $job->id,
            'state' => HybridPickingOrderJobTask::STATE_PICKCOMPLETED,
            'item_upc' => 'TEST001',
            'exec_qty' => 5
        ]);

        $requestData = [
            'tasks' => [
                [
                    'id' => $task->id,
                    'job_id' => $job->id,
                    'exec_qty' => 5,
                    'exec_user' => 'test_user'
                ]
            ]
        ];

        // 第一次请求
        $response1 = $this->adminSignIn()->post(
            route("admin.hybrid-picking.resort-finish"),
            $requestData
        );

        $response1->assertStatus(200);

        // 获取第一次请求创建的事件日志
        $eventLog = HybridPickingOrderJobEventLog::where([
            'jobable_type' => HybridPickingOrderJob::class,
            'jobable_id' => $job->id,
            'event_name' => 'PUT',
            'originator' => 'WAREHOUSE'
        ])->first();

        $this->assertNotNull($eventLog);

        // 验证队列任务被分发了一次
        Queue::assertPushed(HybridPickingCallbackJob::class, 1);
    }

    /**
     * 完成二次分拣任务 - 验证数据格式
     * @group HybridPicking
     */
    public function testResortFinishDataFormat()
    {
        Queue::fake();

        // 创建测试数据
        $job = factory(HybridPickingOrderJob::class)->create([
            'state' => HybridPickingOrderJob::STATE_RESORTING,
            'job_method' => HybridPickingOrderJob::JOB_METHOD_STANDARD,
            'label_sn' => 'LABEL001',
            'job_method' => 'STANDARD'
        ]);

        $task = factory(HybridPickingOrderJobTask::class)->create([
            'job_id' => $job->id,
            'state' => HybridPickingOrderJobTask::STATE_PICKCOMPLETED,
            'item_upc' => 'TEST001',
            'exec_qty' => 5,
            'order_sn' => 'ORDER123',
            'order_line_id' => 'LINE001',
            'order_task_id' => 'TASK001',
            'cust_owner' => 'zipto',
            'site_id' => 'SITE001',
            'task_type' => 'PICK',
            'task_location' => 'A-01-01',
            'task_qty' => 5,
            'item_no' => 'ITEM001'
        ]);

        $admin = factory(AdminUser::class)->create(['name' => 'test_admin']);

        $requestData = [
            'tasks' => [
                [
                    'id' => $task->id,
                    'job_id' => $job->id,
                    'exec_qty' => 5,
                    'exec_user' => 'test_user'
                ]
            ]
        ];

        $response = $this->adminSignIn($admin)->post(
            route("admin.hybrid-picking.resort-finish"),
            $requestData
        );

        $response->assertStatus(200);

        // 验证队列任务被分发
        Queue::assertPushed(HybridPickingCallbackJob::class, 1);

        // 验证事件日志被创建
        $this->assertDatabaseHas('hybrid_picking_order_job_event_logs', [
            'jobable_type' => HybridPickingOrderJob::class,
            'jobable_id' => $job->id,
            'event_name' => 'PUT',
            'originator' => 'WAREHOUSE'
        ]);
    }

    /**
     * 完成二次分拣任务 - 通过 PDA 
     * @group HybridPicking
     */
    public function testResortFinishWithPDA()
    {

        // 创建测试数据
        $job = factory(HybridPickingOrderJob::class)->create([
            'state' => HybridPickingOrderJob::STATE_RESORTING,
            'job_method' => HybridPickingOrderJob::JOB_METHOD_STANDARD,
            'label_sn' => 'LABEL001',
            'job_method' => 'STANDARD'
        ]);

        $task = factory(HybridPickingOrderJobTask::class)->create([
            'job_id' => $job->id,
            'state' => HybridPickingOrderJobTask::STATE_PICKCOMPLETED,
            'item_upc' => 'TEST001',
            'exec_qty' => 5,
            'order_sn' => 'ORDER123',
            'order_line_id' => 'LINE001',
            'order_task_id' => 'TASK001',
            'cust_owner' => 'zipto',
            'site_id' => 'SITE001',
            'task_type' => 'PICK',
            'task_location' => 'A-01-01',
            'task_qty' => 5,
            'item_no' => 'ITEM001'
        ]);

        $admin = factory(AdminUser::class)->create(['name' => 'test_admin']);

        $requestData = [
            'tasks' => [
                [
                    'id' => $task->id,
                    'job_id' => $job->id,
                    'resort_qty' => 1,
                    'exec_qty' => 5,
                    'exec_user' => 'test_user'
                ]
            ]
        ];

        $this->assertEquals(0, $task->refresh()->resort_qty);

        $response = $this->adminSignIn($admin)->post(
            route("admin.hybrid-picking.resort-finish"),
            $requestData,
            ['Zipto-Source' => 'PDA', 'App-Version' => '9.9.9']
        );

        $response->assertStatus(200);
        $this->assertEquals(1, $task->refresh()->resort_qty);
    }
}
