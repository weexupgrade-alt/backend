<?php

namespace Tests\Unit\Controllers\Http\Controllers\Admin\BatchOutboundOrdersController;

use App\Models\Robot;
use App\Models\HybridPickingOrderJob;
use App\Models\HybridPickingOrderJobTask;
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
        $batchOutboundOrder = $this->sortWithHybrid();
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
        $response->assertExactJson([
            'code' => 200,
            'message' => 'success',
        ]);

        $orderJob->refresh();

        foreach ($orderJob->tasks as $task) {
            /** @var OutboundOrder $outboundOrder */
            $outboundOrder = $task->orderable;
            $this->assertNotEquals(null, $task->exec_user);
            $this->assertNotEquals(null, $task->exec_date);
            $this->assertEquals(HybridPickingOrderJobTask::STATE_SORTED, $task->state);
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

            // 模拟一部分标准类型的作业
            if (0 == $key % 3) {
                $orderJob->single_unit = false;
                $orderJob->job_method = HybridPickingOrderJob::JOB_METHOD_STANDARD;
                $orderJob->save();
            }
        }

        $response = $this->adminSignIn()->postJson(
            route('admin.hybrid-picking.order-job-result'),
            $formData
        );
        $response->assertStatus(200);
        $response->assertExactJson([
            'code' => 200,
            'message' => 'success',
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
     * orderJobResult PICKCOMPLETE - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testPickCompleteSuccess()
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
                    'exec_qty' => $orderJobTask->task_qty,
                    'exec_user' => 'WAREHOUSE',
                    'exception_code' => '',
                    'exception_reason' => '',
                ];
            }
            $data['tasks'] = $orderJobResultTasks;
            $formData['order_jobs'][] = $data;

            // 模拟一部分标准类型的作业
            if (0 == $key % 3) {
                $orderJob->single_unit = false;
                $orderJob->job_method = HybridPickingOrderJob::JOB_METHOD_STANDARD;
                $orderJob->save();
            }
        }

        $response = $this->adminSignIn()->postJson(
            route('admin.hybrid-picking.order-job-result'),
            $formData
        );
        $response->assertStatus(200);
        $response->assertExactJson([
            'code' => 200,
            'message' => 'success',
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
                    'exec_qty' => $orderJobTask->task_qty,
                    'exception_code' => '',
                    'exception_reason' => '',
                ];
            }
            $data['tasks'] = $orderJobResultTasks;
            $formData['order_jobs'][] = $data;

            // 模拟一部分标准类型的作业
            if (0 == $key % 3) {
                $orderJob->single_unit = false;
                $orderJob->job_method = HybridPickingOrderJob::JOB_METHOD_STANDARD;
                $orderJob->save();
            }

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
        $response->assertExactJson([
            'code' => 200,
            'message' => 'success',
        ]);

        /** @var HybridPickingOrderJob $orderJob */
        foreach ($batchOutboundOrder->hybridPickingOrderJobs as $key => $orderJob) {
            $orderJob->refresh();
            foreach ($orderJob->tasks as $task) {
                $this->assertNull($orderJobTask->orderable->pick_failed_at);
                $this->assertNotEquals(null, $task->exec_user);
                $this->assertNotEquals(null, $task->exec_date);
                $this->assertEquals(HybridPickingOrderJobTask::STATE_SORTED, $task->state);
                $this->assertEquals(1, $task->picks()->count());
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
        $response->assertExactJson([
            'code' => 200,
            'message' => 'success',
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
        $response->assertExactJson([
            'code' => 200,
            'message' => 'success',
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
        $response->assertExactJson([
            'code' => 200,
            'message' => 'success',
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
        foreach ($batchOutboundOrder->hybridPickingOrderJobs as $orderJob) {
            $data = [
                'id' => $orderJob->id,
                'tasks' => []
            ];

            $orderJobResultTasks = [];
            foreach ($orderJob->tasks as $key => $orderJobTask) {
                $orderJobResultTasks[] = [
                    'id'       => $orderJobTask->id,
                    'exec_qty' => 0,
                    'exec_user' => 'WAREHOUSE',
                    'exception_code' => 'SHORT',
                    'exception_reason' => '',
                ];

                // 模拟部分不缺货的任务
                if (0 == $key % 2) {
                    $orderJobResultTasks[$key]['exec_qty'] = $orderJobTask->task_qty;
                    $orderJobResultTasks[$key]['exception_code'] = '';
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
        $response->assertExactJson([
            'code' => 200,
            'message' => 'success',
        ]);

        /** @var HybridPickingOrderJob $orderJob */
        foreach ($batchOutboundOrder->hybridPickingOrderJobs as $orderJob) {
            $orderJob->refresh();

            foreach ($orderJob->tasks()->withTrashed()->get() as $key => $task) {
                $this->assertNotEquals(null, $task->exec_user);
                $this->assertNotEquals(null, $task->exec_date);
                $this->assertEquals(1, $task->picks()->count());
                $this->assertEquals(OutboundOrder::STATE_SORTING, $task->orderable->state);
            }
            $this->assertEquals(HybridPickingOrderJob::STATE_FAILED, $orderJob->state);
            $this->assertEquals(false, $orderJob->bin->occupied);
            $this->assertEquals('拣选完成-异常', $orderJob->last_callback_event);
        }

        $batchOutboundOrder->refresh();
        $this->assertEquals(true, $batchOutboundOrder->hybrid_completed);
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
                    'exec_qty' => $orderJobTask->task_qty,
                    'exec_user' => 'WAREHOUSE',
                    'exception_code' => '',
                    'exception_reason' => '',
                ];
            }
            $data['tasks'] = $orderJobResultTasks;
            $formData['order_jobs'][] = $data;

            // 模拟一部分标准类型的作业
            if (0 == $key % 3) {
                $orderJob->single_unit = false;
                $orderJob->job_method = HybridPickingOrderJob::JOB_METHOD_STANDARD;
                $orderJob->save();
            };
        }

            // 先执行一次 pickComplete 回调
            $response = $this->adminSignIn()->postJson(
                route('admin.hybrid-picking.order-job-result'),
                $formData
            );
            $response->assertStatus(200);
            $response->assertExactJson([
                'code' => 200,
                'message' => 'success',
            ]);

            // 再执行一次 pickComplete 回调
            $response = $this->adminSignIn()->postJson(
                route('admin.hybrid-picking.order-job-result'),
                $formData
            );
            $response->assertStatus(200);
            $response->assertExactJson([
                'code' => 200,
                'message' => 'success',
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
