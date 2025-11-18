<?php

namespace Tests\old\Unit\Controllers\Http\Controllers\Admin\BatchOutboundOrdersController;

use App\Models\Robot;
use App\Models\HybridPickingOrderJob;
use App\Models\HybridPickingOrderJobTask;
use App\Models\RobotToteBin;
use App\OutboundOrder;

// @codingStandardsIgnoreStart
class HybridPickingOrderJobCallbackTest extends HybridPickingTestCase
{
    public function setUp(): void
    {
        parent::setUp();
    }

    /**
     * orderJobResult PICK - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testPickSuccess()
    {
        // 批量创建 single 作业
        $batchOutboundOrder = $this->sortWithHybrid(false, 'rack', false , 1);
        $this->toteInDuctSuccess($batchOutboundOrder);

        $batchOutboundOrder->refresh();

        $formData = [
            'tasks' => [],
        ];
        /** @var HybridPickingOrderJob $orderJob */
        $orderJob = $batchOutboundOrder->hybridPickingOrderJobs[0];
        $formData['id'] = $orderJob->id;
        foreach ($orderJob->tasks as $orderJobTask) {
            $formData['tasks'][] = [
                'id'       => $orderJobTask->id,
                'exec_qty' => $orderJobTask->task_qty,
                'exec_user' => 'WAREHOUSE',
                'exception_code' => '',
                'exception_reason' => '',
            ];
        }

        $response = $this->adminSignIn()->postJson(
            route('admin.hybrid-picking.complete-task'),
            $formData
        );
        $response->assertStatus(200);
        $response->assertJson([
            'code' => 200,
        ]);

        $orderJob->refresh();

        foreach ($orderJob->tasks as $task) {
            /** @var OutboundOrder $outboundOrder */
            $outboundOrder = $task->orderable;
            $this->assertNotEquals(null, $task->exec_user);
            $this->assertNotEquals(null, $task->exec_date);
            $this->assertEquals(HybridPickingOrderJobTask::STATE_PICKED, $task->state);
            $this->assertEquals(1, $task->picks()->count());
            $this->assertEquals(OutboundOrder::STATE_SORTING, $outboundOrder->state);
        }

        // 整体任务来说 应该还没有完成，
        $this->assertEquals(HybridPickingOrderJob::STATE_PROCESSING, $orderJob->state);

        // 这个时候在调用整体完成接口，看下情况，看下后续是否会报错
        $formData = [
            'order_jobs' => []
        ];
        /** @var HybridPickingOrderJob $orderJob */
        foreach ($batchOutboundOrder->hybridPickingOrderJobs as $key => $orderJob) {
            $data = [
                'id' => $orderJob->id,
                'tasks' => []
            ];

            $orderJobResultTasks = [];
            foreach ($orderJob->tasks as $orderJobTask) {
                $orderJobResultTasks[] = [
                    'id'       => $orderJobTask->id,
                    'exec_qty' => $orderJobTask->task_qty,
                    'exec_user' => 'WAREHOUSE',
                    'exception_code' => '',
                    'exception_reason' => '',
                ];
            }
            $data['tasks'] = $orderJobResultTasks;
            $formData['order_jobs'][] = $data;

        }

        $response = $this->adminSignIn()->postJson(
            route('admin.hybrid-picking.order-job-result'),
            $formData
        );
        $response->assertStatus(200);
        $response->assertJson([
            'code' => 200,
        ]);

        /** @var HybridPickingOrderJob $orderJob */
        foreach ($batchOutboundOrder->hybridPickingOrderJobs as $key => $orderJob) {
            $orderJob->refresh();
            if($orderJob->job_method != HybridPickingOrderJob::JOB_METHOD_SINGLE){
                continue;
            }
            foreach ($orderJob->tasks as $task) {
                /** @var OutboundOrder $outboundOrder */
                $outboundOrder = $task->orderable;
                $this->assertNotEquals(null, $task->exec_user);
                $this->assertNotEquals(null, $task->exec_date);
                $this->assertEquals(HybridPickingOrderJobTask::STATE_SORTED, $task->state);
                $this->assertEquals(1, $task->picks()->count());
                $this->assertEquals(OutboundOrder::STATE_SORTED, $outboundOrder->state);
            }

            $this->assertEquals(HybridPickingOrderJob::STATE_SORTED, $orderJob->state);
            $this->assertEquals('拣选完成', $orderJob->last_callback_event);
            $this->assertEquals(\false, $orderJob->bin->occupied);
        }

        // 批次下的拣货作业是否全部完成
        $batchOutboundOrder->refresh();
        $this->assertEquals(true, $batchOutboundOrder->hybrid_completed);
    }


    /**
     * orderJobResult PICKCOMPLETE - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testPickCompleteSuccess()
    {
        $batchOutboundOrder = $this->sortWithHybrid(false , 'rack', false , 1);
        $this->toteInDuctSuccess($batchOutboundOrder);

        $batchOutboundOrder->refresh();

        $formData = [
            'order_jobs' => []
        ];
        /** @var HybridPickingOrderJob $orderJob */
        foreach ($batchOutboundOrder->hybridPickingOrderJobs as $key => $orderJob) {
            $data = [
                'id' => $orderJob->id,
                'tasks' => []
            ];

            $orderJobResultTasks = [];
            foreach ($orderJob->tasks as $orderJobTask) {
                $orderJobResultTasks[] = [
                    'id'       => $orderJobTask->id,
                    'exec_qty' => $orderJobTask->task_qty,
                    'exec_user' => 'WAREHOUSE',
                    'exception_code' => '',
                    'exception_reason' => '',
                ];
            }
            $data['tasks'] = $orderJobResultTasks;
            $formData['order_jobs'][] = $data;

        }

        $response = $this->adminSignIn()->postJson(
            route('admin.hybrid-picking.order-job-result'),
            $formData
        );
        $response->assertStatus(200);
        $response->assertJson([
            'code' => 200,
        ]);

        /** @var HybridPickingOrderJob $orderJob */
        foreach ($batchOutboundOrder->hybridPickingOrderJobs as $key => $orderJob) {
            $orderJob->refresh();
            foreach ($orderJob->tasks as $task) {
                /** @var OutboundOrder $outboundOrder */
                $outboundOrder = $task->orderable;
                $this->assertNotEquals(null, $task->exec_user);
                $this->assertNotEquals(null, $task->exec_date);
                $this->assertEquals(HybridPickingOrderJobTask::STATE_SORTED, $task->state);
                $this->assertEquals(1, $task->picks()->count());
                $this->assertEquals(OutboundOrder::STATE_SORTED, $outboundOrder->state);
            }

            $this->assertEquals(HybridPickingOrderJob::STATE_SORTED, $orderJob->state);
            $this->assertEquals('拣选完成', $orderJob->last_callback_event);
            $this->assertEquals(\false, $orderJob->bin->occupied);
        }

        // 批次下的拣货作业是否全部完成
        $batchOutboundOrder->refresh();
        $this->assertEquals(true, $batchOutboundOrder->hybrid_completed);
    }

    /**
     * orderJobResult PICKCOMPLETE - 包含已删除订单 - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testPickCompleteHasDeletedOrderSuccess()
    {
        $batchOutboundOrder = $this->sortWithHybrid(false, 'rack', false , 1);
        $this->toteInDuctSuccess($batchOutboundOrder);

        $batchOutboundOrder->refresh();
        $formData = [
            'order_jobs' => []
        ];
        /** @var HybridPickingOrderJob $orderJob */
        foreach ($batchOutboundOrder->hybridPickingOrderJobs as $key => $orderJob) {
            $data = [
                'id' => $orderJob->id,
                'tasks' => []
            ];

            $orderJobResultTasks = [];
            foreach ($orderJob->tasks as $orderJobTask) {
                $orderJobResultTasks[] = [
                    'id'       => $orderJobTask->id,
                    'exec_qty' => $orderJobTask->task_qty,
                    'exception_code' => '',
                    'exception_reason' => '',
                ];
            }
            $data['tasks'] = $orderJobResultTasks;
            $formData['order_jobs'][] = $data;



            // mock 一半已删除的订单
            if (0 == $key % 2) {
                $orderJobTask->orderable->delete();
            }
        }

        $response = $this->adminSignIn()->postJson(
            route('admin.hybrid-picking.order-job-result'),
            $formData
        );
        $response->assertStatus(200);
        $response->assertJson([
            'code' => 200,
        ]);

        // 批次下的拣货作业是否全部完成
        $batchOutboundOrder->refresh();
        $this->assertEquals(true, $batchOutboundOrder->hybrid_completed);
    }

    /**
     * orderJobResult PICKCOMPLETE - TOTEFULL
     * @test
     * @group Unit/Controllers
     */
    public function testPickCompleteToteFull()
    {
        $batchOutboundOrder = $this->sortWithHybrid();
        $this->toteInDuctSuccess($batchOutboundOrder);

        $batchOutboundOrder->refresh();
        $formData = [
            'order_jobs' => []
        ];
        /** @var HybridPickingOrderJob $orderJob */
        foreach ($batchOutboundOrder->hybridPickingOrderJobs as $key => $orderJob) {
            $data = [
                'id' => $orderJob->id,
                'tasks' => []
            ];

            $orderJobResultTasks = [];
            foreach ($orderJob->tasks as $orderJobTask) {
                $orderJobResultTasks[] = [
                    'id'       => $orderJobTask->id,
                    'exec_qty' => 0,
                    'exec_user' => 'WAREHOUSE',
                    'exception_code' => 'TOTEFULL',
                    'exception_reason' => '',
                ];
            }
            $data['tasks'] = $orderJobResultTasks;
            $formData['order_jobs'][] = $data;
        }

        $response = $this->adminSignIn()->postJson(
            route('admin.hybrid-picking.order-job-result'),
            $formData
        );
        $response->assertStatus(200);
        $response->assertJson([
            'code' => 200,
        ]);

        /** @var HybridPickingOrderJob $orderJob */
        foreach ($batchOutboundOrder->hybridPickingOrderJobs as $orderJob) {
            $orderJob->refresh();

            foreach ($orderJob->tasks as $task) {
                $this->assertNotEquals(null, $task->exec_user);
                $this->assertNotEquals(null, $task->exec_date);
                $this->assertEquals(HybridPickingOrderJobTask::STATE_PROCESSING, $task->state);
                $this->assertEquals(1, $task->picks()->count());
            }
            $this->assertEquals(HybridPickingOrderJob::STATE_PROCESSING, $orderJob->state);
            $this->assertEquals(false, $orderJob->bin->occupied);
            $this->assertEquals('拣选完成-异常', $orderJob->last_callback_event);
        }

        // 批次下的拣货作业是否全部完成
        $batchOutboundOrder->refresh();
        $this->assertEquals(false, $batchOutboundOrder->hybrid_completed);
    }

    /**
     * orderJobResult PICKCOMPLETE - UNKNOW EXCEPTION
     * @test
     * @group Unit/Controllers
     */
    public function testPickCompleteUnknownException()
    {
        $batchOutboundOrder = $this->sortWithHybrid();
        $this->toteInDuctSuccess($batchOutboundOrder);

        $batchOutboundOrder->refresh();
        $formData = [
            'order_jobs' => []
        ];
        /** @var HybridPickingOrderJob $orderJob */
        foreach ($batchOutboundOrder->hybridPickingOrderJobs as $key => $orderJob) {
            $data = [
                'id' => $orderJob->id,
                'tasks' => []
            ];

            $orderJobResultTasks = [];
            foreach ($orderJob->tasks as $orderJobTask) {
                $orderJobResultTasks[] = [
                    'id'       => $orderJobTask->id,
                    'exec_qty' => 0,
                    'exec_user' => 'WAREHOUSE',
                    'exception_code' => 'UNKNOWN',
                    'exception_reason' => '',
                ];
            }
            $data['tasks'] = $orderJobResultTasks;
            $formData['order_jobs'][] = $data;
        }

        $response = $this->adminSignIn()->postJson(
            route('admin.hybrid-picking.order-job-result'),
            $formData
        );
        $response->assertStatus(200);
        $response->assertJson([
            'code' => 200,
        ]);

        /** @var HybridPickingOrderJob $orderJob */
        foreach ($batchOutboundOrder->hybridPickingOrderJobs as $orderJob) {
            $orderJob->refresh();

            foreach ($orderJob->tasks as $task) {
                $this->assertNotEquals(null, $task->exec_user);
                $this->assertNotEquals(null, $task->exec_date);
                $this->assertEquals(HybridPickingOrderJobTask::STATE_FAILED, $task->state);
                $this->assertEquals(1, $task->picks()->count());
            }
            $this->assertEquals(HybridPickingOrderJob::STATE_CANCELED, $orderJob->state);
            $this->assertEquals(false, $orderJob->bin->occupied);
            $this->assertEquals('拣选完成-异常', $orderJob->last_callback_event);
        }

        // 批次下的拣货作业是否全部完成
        $batchOutboundOrder->refresh();
        $this->assertEquals(true, $batchOutboundOrder->hybrid_completed);
    }

    /**
     * orderJobResult PICKCOMPLETE - SHORT
     * @test
     * @group Unit/Controllers
     */
    public function testPickCompleteOtherException()
    {
        $batchOutboundOrder = $this->sortWithHybrid();
        $this->toteInDuctSuccess($batchOutboundOrder);
        $batchOutboundOrder->refresh();
        $formData = [
            'order_jobs' => []
        ];
        /** @var HybridPickingOrderJob $orderJob */
        foreach ($batchOutboundOrder->hybridPickingOrderJobs as $orderJob) {
            $data = [
                'id' => $orderJob->id,
                'tasks' => []
            ];

            $orderJobResultTasks = [];
            foreach ($orderJob->tasks as $key => $orderJobTask) {
                $orderJobResultTasks[$key] = [
                    'id'       => $orderJobTask->id,
                    'exec_qty' => 0,
                    'exec_user' => 'WAREHOUSE',
                    'exception_code' => 'SHORT',
                    'exception_reason' => '',
                ];

                // 一半设置为 DAMAGED
                if (0 == $key % 2) {
                    $orderJobResultTasks[$key]['exception_code'] = 'DAMAGED';
                }
            }

            $data['tasks'] = $orderJobResultTasks;
            $formData['order_jobs'][] = $data;
        }

        $response = $this->adminSignIn()->postJson(
            route('admin.hybrid-picking.order-job-result'),
            $formData
        );
        $response->assertStatus(200);
        $response->assertJson([
            'code' => 200,
        ]);

        /** @var HybridPickingOrderJob $orderJob */
        foreach ($batchOutboundOrder->hybridPickingOrderJobs as $orderJob) {
            $orderJob->refresh();

            foreach ($orderJob->tasks()->withTrashed()->get() as $task) {
                $this->assertNotNull($orderJobTask->orderable->pick_failed_at);
                $this->assertNotEquals(null, $task->exec_user);
                $this->assertNotEquals(null, $task->exec_date);
                $this->assertEquals(HybridPickingOrderJobTask::STATE_FAILED, $task->state);
                $this->assertEquals(1, $task->picks()->count());
                $this->assertEquals(OutboundOrder::STATE_WAITING_FOR_SORT, $task->orderable->state);
            }
            $this->assertEquals(HybridPickingOrderJob::STATE_CANCELED, $orderJob->state);
            $this->assertEquals(false, $orderJob->bin->occupied);
            $this->assertEquals('拣选完成-异常', $orderJob->last_callback_event);
        }

        $batchOutboundOrder->refresh();
        $this->assertEquals(true, $batchOutboundOrder->hybrid_completed);
    }

    /**
     * orderJobResult PICKCOMPLETE - SOME - SHORT
     * @test
     * @group Unit/Controllers
     */
    public function testPickCompleteSomeShortException()
    {
        $batchOutboundOrder = $this->sortWithHybrid();
        $this->toteInDuctSuccess($batchOutboundOrder);

        $batchOutboundOrder->refresh();
        $formData = [
            'order_jobs' => []
        ];
        /** @var HybridPickingOrderJob $orderJob */
        foreach ($batchOutboundOrder->hybridPickingOrderJobs as $key => $orderJob) {
            // 模拟一个 single 拣货作业
            if ($key == 0) {
                $orderJob->job_method = HybridPickingOrderJob::JOB_METHOD_SINGLE;
                $orderJob->single_unit = true;
                $orderJob->save();
            }

            $data = [
                'id' => $orderJob->id,
                'tasks' => []
            ];

            $orderJobResultTasks = [];
            foreach ($orderJob->tasks as $taskKey => $orderJobTask) {
                $orderJobResultTasks[] = [
                    'id'       => $orderJobTask->id,
                    'exec_qty' => 0,
                    'exec_user' => 'WAREHOUSE',
                    'exception_code' => 'SHORT',
                    'exception_reason' => '',
                ];

                // 模拟一个只拣了一部分的任务
                if (1 == $taskKey) {
                    $orderJobTask->task_qty += 1;
                    $orderJobTask->save();
                    $orderJobResultTasks[$taskKey]['exec_qty'] = $orderJobTask->task_qty - 1;
                }

                // 模拟部分不缺货的任务
                if (0 == $taskKey % 2) {
                    $orderJobResultTasks[$taskKey]['exec_qty'] = $orderJobTask->task_qty;
                    $orderJobResultTasks[$taskKey]['exception_code'] = '';
                }
            }

            $data['tasks'] = $orderJobResultTasks;
            $formData['order_jobs'][] = $data;
        }

        $response = $this->adminSignIn()->postJson(
            route('admin.hybrid-picking.order-job-result'),
            $formData
        );
        $response->assertStatus(200);
        $response->assertJson([
            'code' => 200,
        ]);

        /** @var HybridPickingOrderJob $orderJob */
        foreach ($batchOutboundOrder->hybridPickingOrderJobs as $jobKey => $orderJob) {
            $orderJob->refresh();

            // SINGLE
            if (0 == $jobKey) {
                foreach ($orderJob->tasks()->withTrashed()->get() as $key => $task) {
                    $this->assertNotEquals(null, $task->exec_user);
                    $this->assertNotEquals(null, $task->exec_date);
                    $this->assertEquals(1, $task->picks()->count());
                    if (0 == $key % 2) {
                        $this->assertEquals(HybridPickingOrderJobTask::STATE_SORTED, $task->state);
                    } else {
                        $this->assertEquals(HybridPickingOrderJobTask::STATE_FAILED, $task->state);
                    }
                    $this->assertEquals(OutboundOrder::STATE_SORTING, $task->orderable->state);
                }
            } else {
                // 标准作业
                foreach ($orderJob->tasks()->withTrashed()->get() as $key => $task) {
                    $this->assertNotEquals(null, $task->exec_user);
                    $this->assertNotEquals(null, $task->exec_date);
                    $this->assertEquals(1, $task->picks()->count());
                    // 完整拣货
                    if (0 == $key % 2) {
                        $this->assertEquals($task->task_qty, $task->exec_qty);
                        $this->assertEquals(HybridPickingOrderJobTask::STATE_PICKCOMPLETED, $task->state);
                    } elseif (1 == $key) {
                        // 部分拣货
                        $this->assertEquals($task->task_qty - 1, $task->exec_qty);
                        $this->assertEquals(HybridPickingOrderJobTask::STATE_PICKCOMPLETED, $task->state);
                    } else {
                        // 一个都没拣到
                        $this->assertEquals(0, $task->exec_qty);
                        $this->assertEquals(HybridPickingOrderJobTask::STATE_FAILED, $task->state);
                    }
                    $this->assertEquals(OutboundOrder::STATE_SORTING, $task->orderable->state);
                }
            }

            $this->assertEquals($jobKey == 0 ? HybridPickingOrderJob::STATE_FAILED : HybridPickingOrderJob::STATE_PROCESSING, $orderJob->state);
            $this->assertEquals(false, $orderJob->bin->occupied);
            $this->assertEquals('拣选完成-异常', $orderJob->last_callback_event);
        }

        $batchOutboundOrder->refresh();
        $this->assertEquals(false, $batchOutboundOrder->hybrid_completed);
    }

    /**
     * orderJobResult PICKCOMPLETE - WITH PROCESSING AND PICKCOMPLETED TASK - SOME - SHORT
     * @test
     * @group Unit/Controllers
     */
    public function testPickCompleteWithProcessingAndPickcompletedTaskSomeShortException()
    {
        $toteBin = factory(RobotToteBin::class)->create([
            'occupied' => true,
        ]);
        // 创建测试数据
        $job = factory(HybridPickingOrderJob::class)->create([
            'state' => HybridPickingOrderJob::STATE_PROCESSING,
            'job_method' => HybridPickingOrderJob::JOB_METHOD_STANDARD,
            'label_sn' => $toteBin->label_sn,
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

        $task1 = factory(HybridPickingOrderJobTask::class)->create([
            'job_id' => $job->id,
            'state' => HybridPickingOrderJobTask::STATE_PROCESSING,
            'item_upc' => 'TEST001',
            'task_qty' => 5,
            'exec_qty' => 0,
            'task_type' => HybridPickingOrderJobTask::TASK_TYPE_PICK
        ]);

        // 增加一个 processing 任务，方便标记作业失败
        $task2 = factory(HybridPickingOrderJobTask::class)->create([
            'job_id' => $job->id,
            'state' => HybridPickingOrderJobTask::STATE_PROCESSING,
            'item_upc' => 'TEST001',
            'task_qty' => 5,
            'exec_qty' => 0,
            'orderable_id' => $order->id,
            'task_type' => HybridPickingOrderJobTask::TASK_TYPE_PICK
        ]);

        $requestData = [
            'order_jobs' => [
                [
                    'id' => $job->id,
                    'tasks' => [
                        [
                            'id' => $task2->id,
                            'exec_qty' => 0,
                            'exec_user' => 'test_user',
                            'exception_code' => 'SHORT',
                            'exception_reason' => '\u5546\u54c1\u7f3a\u8d27'
                        ]
                    ]
                ]
            ]
        ];

        $response = $this->adminSignIn()->post(
            route("admin.hybrid-picking.order-job-result"),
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
            'event_name' => 'PICKCOMPLETE',
            'originator' => 'WAREHOUSE'
        ]);

        // 状态不变
        $task->refresh();
        $this->assertEquals(HybridPickingOrderJobTask::STATE_PICKCOMPLETED, $task->state);

        $task1->refresh();
        $this->assertEquals(HybridPickingOrderJobTask::STATE_PROCESSING, $task1->state);

        // 任务失败
        $task2->refresh();
        $this->assertEquals(HybridPickingOrderJobTask::STATE_FAILED, $task2->state);

        // 因为存在 processing 和 pickcompleted 任务，所以作业状态不变
        $job->refresh();
        $this->assertEquals(HybridPickingOrderJob::STATE_PROCESSING, $job->state);

        $task->state = HybridPickingOrderJobTask::STATE_FAILED;
        $task->save();

        $task1->state = HybridPickingOrderJobTask::STATE_COMPLETED;
        $task1->save();

        $task2->state = HybridPickingOrderJobTask::STATE_SORTED;
        $task2->save();

        // 没有 processing 和 pickcompleted 任务，作业状态变为失败
        $task3 = factory(HybridPickingOrderJobTask::class)->create([
            'job_id' => $job->id,
            'state' => HybridPickingOrderJobTask::STATE_PROCESSING,
            'item_upc' => 'TEST001',
            'task_qty' => 5,
            'exec_qty' => 0,
            'task_type' => HybridPickingOrderJobTask::TASK_TYPE_PICK
        ]);

        $requestData = [
            'order_jobs' => [
                [
                    'id' => $job->id,
                    'tasks' => [
                        [
                            'id' => $task3->id,
                            'exec_qty' => 0,
                            'exec_user' => 'test_user',
                            'exception_code' => 'SHORT',
                            'exception_reason' => '\u5546\u54c1\u7f3a\u8d27'
                        ]
                    ]
                ]
            ]
        ];

        $response = $this->adminSignIn()->post(
            route("admin.hybrid-picking.order-job-result"),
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
            'event_name' => 'PICKCOMPLETE',
            'originator' => 'WAREHOUSE'
        ]);

        $task3->refresh();
        $this->assertEquals(HybridPickingOrderJobTask::STATE_FAILED, $task3->state);

        $job->refresh();
        $this->assertEquals(HybridPickingOrderJob::STATE_FAILED, $job->state);
    }

    /**
     * orderJobResult UNKNOWN 未知事件类型 - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testUnknownSuccess()
    {
        $batchOutboundOrder = $this->sortWithHybrid();
        $this->toteInDuctSuccess($batchOutboundOrder);

        $batchOutboundOrder->refresh();
        $formData = [];
        /** @var HybridPickingOrderJob $orderJob */
        foreach ($batchOutboundOrder->hybridPickingOrderJobs as $orderJob) {
            $robot = \factory(Robot::class)->create();
            $data = [
                'EventType' => 'UNKNOWN',
                'EventInfo' => '',
                'JobId' => $orderJob->id,
                'JobDate' => \now()->format('Y-m-d\TH:i:s'),
                'RequestId' => HybridPickingOrderJob::createRequestId(),
                'ToteId' => $orderJob->tote_sn,
                'JobRobot' => $robot->robot_sn,
            ];
            $formData[] = $data;
        }

        $response = $this->adminSignIn()->postJson(
            route('admin.hybrid-picking.order-job-result'),
            $formData
        );
        $response->assertStatus(400);
    }

    /**
     * orderJobResult MULT PICKCOMPLETE - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testMultPickCompleteSuccess()
    {
        $batchOutboundOrder = $this->sortWithHybrid(false, 'rack', false , 1);
        $this->toteInDuctSuccess($batchOutboundOrder);

        $batchOutboundOrder->refresh();
        $formData = [
            'order_jobs' => []
        ];
        /** @var HybridPickingOrderJob $orderJob */
        foreach ($batchOutboundOrder->hybridPickingOrderJobs as $key => $orderJob) {
            $data = [
                'id' => $orderJob->id,
                'tasks' => []
            ];

            $orderJobResultTasks = [];
            foreach ($orderJob->tasks as $orderJobTask) {
                $orderJobResultTasks[] = [
                    'id'       => $orderJobTask->id,
                    'exec_qty' => $orderJobTask->task_qty,
                    'exec_user' => 'WAREHOUSE',
                    'exception_code' => '',
                    'exception_reason' => '',
                ];
            }
            $data['tasks'] = $orderJobResultTasks;
            $formData['order_jobs'][] = $data;

        }

            // 先执行一次 pickComplete 回调
            $response = $this->adminSignIn()->postJson(
                route('admin.hybrid-picking.order-job-result'),
                $formData
            );
            $response->assertStatus(200);
            $response->assertJson([
                'code' => 200,
            ]);

            // 再执行一次 pickComplete 回调
            $response = $this->adminSignIn()->postJson(
                route('admin.hybrid-picking.order-job-result'),
                $formData
            );
            $response->assertStatus(200);

        /** @var HybridPickingOrderJob $orderJob */
        foreach ($batchOutboundOrder->hybridPickingOrderJobs as $key => $orderJob) {
            $orderJob->refresh();

            foreach ($orderJob->tasks as $task) {
                /** @var OutboundOrder $outboundOrder */
                $outboundOrder = $task->orderable;
                $this->assertNotEquals(null, $task->exec_user);
                $this->assertNotEquals(null, $task->exec_date);
                $this->assertEquals(HybridPickingOrderJobTask::STATE_SORTED, $task->state);
                $this->assertEquals($task->task_qty, $task->exec_qty);
                $this->assertEquals(OutboundOrder::STATE_SORTED, $outboundOrder->state);
            }

            $this->assertEquals(HybridPickingOrderJob::STATE_SORTED, $orderJob->state);
            $this->assertEquals('拣选完成', $orderJob->last_callback_event);
            $this->assertEquals(\false, $orderJob->bin->occupied);
        }
        // 批次下的拣货作业是否全部完成
        $batchOutboundOrder->refresh();
        $this->assertEquals(true, $batchOutboundOrder->hybrid_completed);
    }
}
