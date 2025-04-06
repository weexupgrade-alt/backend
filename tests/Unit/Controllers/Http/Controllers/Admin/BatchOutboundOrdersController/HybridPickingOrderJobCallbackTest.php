<?php

namespace Tests\Unit\Controllers\Http\Controllers\Admin\BatchOutboundOrdersController;

use App\Models\Robot;
use App\Models\HybridPickingOrderJob;
use App\Models\HybridPickingOrderJobTask;
use App\OutboundOrder;
use Spatie\ArrayToXml\ArrayToXml;

class HybridPickingOrderJobCallbackTest extends HybridPickingTestCase
{
    public function setUp(): void
    {
        parent::setUp();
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
        /** @var HybridPickingOrderJob $orderJob */
        foreach ($batchOutboundOrder->hybridPickingOrderJobs as $key => $orderJob) {
            $data = [
                'EventType' => 'PICKCOMPLETE',
                'EventInfo' => '',
                'JobId' => $orderJob->id,
                'JobStatus' => 'COMPLETED',
                'JobDate' => \now()->format('Y-m-d\TH:i:s'),
                'JobStation' => 'LOCUS',
                'ToteId' => $orderJob->label_sn,
                'JobRobot' => null,
                'JobMethod' => $orderJob->job_method,
                'RequestId' => HybridPickingOrderJob::createRequestId(),
                'JobTasks' => [
                    'OrderJobResultTask' => []
                ]
            ];

            $orderJobResultTasks = [];
            foreach ($orderJob->tasks as $orderJobTask) {
                $orderJobResultTasks[] = [
                    'JobTaskId' => $orderJobTask->id,
                    'OrderId' => $orderJobTask->order_sn,
                    'OrderLineId' => $orderJobTask->order_line_id,
                    'OrderTaskId' => $orderJobTask->order_task_id,
                    'CustOwner' => $orderJobTask->cust_owner,
                    'SiteId' => $orderJobTask->site_id,
                    'TaskStatus' => 'COMPLETED',
                    'TaskType' => $orderJobTask->task_type,
                    'TaskLocation' => $orderJobTask->task_location,
                    'TaskQty' => $orderJobTask->task_qty,
                    'ExecQty' => $orderJobTask->task_qty,
                    'ExecUser' => 'LOCUS',
                    'ExecDate' => \now()->format('Y-m-d\TH:i:s'),
                    'ExecRobot' => null,
                    'ItemNo' => $orderJobTask->item_no,
                    'ExceptionCode' => '',
                    'ExceptionReason' => '',
                ];
            }
            $data['JobTasks']['OrderJobResultTask'] = $orderJobResultTasks;
            // 模拟一部分标准类型的作业
            if (0 == $key % 3) {
                $orderJob->single_unit = false;
                $orderJob->job_method = HybridPickingOrderJob::JOB_METHOD_STANDARD;
                $orderJob->save();
            }

            $response = $this->adminSignIn()->postJson(
                route('admin.hybrid-picking.order-job-result'),
                $data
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
        /** @var HybridPickingOrderJob $orderJob */
        foreach ($batchOutboundOrder->hybridPickingOrderJobs as $key => $orderJob) {
            $data = [
                'EventType' => 'PICKCOMPLETE',
                'EventInfo' => '',
                'JobId' => $orderJob->id,
                'JobStatus' => 'COMPLETED',
                'JobDate' => \now()->format('Y-m-d\TH:i:s'),
                'JobStation' => 'LOCUS',
                'ToteId' => $orderJob->label_sn,
                'JobRobot' => null,
                'JobMethod' => $orderJob->job_method,
                'RequestId' => HybridPickingOrderJob::createRequestId(),
                'JobTasks' => [
                    'OrderJobResultTask' => []
                ]
            ];

            $orderJobResultTasks = [];
            foreach ($orderJob->tasks as $orderJobTask) {
                $orderJobResultTasks[] = [
                    'JobTaskId' => $orderJobTask->id,
                    'OrderId' => $orderJobTask->order_sn,
                    'OrderLineId' => $orderJobTask->order_line_id,
                    'OrderTaskId' => $orderJobTask->order_task_id,
                    'CustOwner' => $orderJobTask->cust_owner,
                    'SiteId' => $orderJobTask->site_id,
                    'TaskStatus' => 'COMPLETED',
                    'TaskType' => $orderJobTask->task_type,
                    'TaskLocation' => $orderJobTask->task_location,
                    'TaskQty' => $orderJobTask->task_qty,
                    'ExecQty' => $orderJobTask->task_qty,
                    'ExecUser' => 'LOCUS',
                    'ExecDate' => \now()->format('Y-m-d\TH:i:s'),
                    'ExecRobot' => null,
                    'ItemNo' => $orderJobTask->item_no,
                    'ExceptionCode' => '',
                    'ExceptionReason' => '',
                ];
            }
            $data['JobTasks']['OrderJobResultTask'] = $orderJobResultTasks;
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

            $response = $this->adminSignIn()->postJson(
                route('admin.hybrid-picking.order-job-result'),
                $data
            );
            $response->assertStatus(200);
            $response->assertExactJson([
                'code' => 200,
                'message' => 'success',
            ]);

            $orderJob->refresh();
            foreach ($orderJob->tasks as $task) {
                $this->assertNull($orderJobTask->orderable->robot_pick_failed_at);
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
        /** @var HybridPickingOrderJob $orderJob */
        foreach ($batchOutboundOrder->hybridPickingOrderJobs as $orderJob) {
            $data = [
                'EventType' => 'PICKCOMPLETE',
                'EventInfo' => '',
                'JobId' => $orderJob->id,
                'JobStatus' => 'COMPLETED',
                'JobDate' => \now()->format('Y-m-d\TH:i:s'),
                'JobStation' => 'LOCUS',
                'ToteId' => $orderJob->label_sn,
                'JobRobot' => null,
                'JobMethod' => $orderJob->job_method,
                'RequestId' => HybridPickingOrderJob::createRequestId(),
                'JobTasks' => [
                    'OrderJobResultTask' => []
                ]
            ];

            $orderJobResultTasks = [];
            foreach ($orderJob->tasks as $orderJobTask) {
                $orderJobResultTasks[] = [
                    'JobTaskId' => $orderJobTask->id,
                    'OrderId' => $orderJobTask->order_sn,
                    'OrderLineId' => $orderJobTask->order_line_id,
                    'OrderTaskId' => $orderJobTask->order_task_id,
                    'CustOwner' => $orderJobTask->cust_owner,
                    'SiteId' => $orderJobTask->site_id,
                    'TaskStatus' => 'COMPLETED',
                    'TaskType' => $orderJobTask->task_type,
                    'TaskLocation' => $orderJobTask->task_location,
                    'TaskQty' => $orderJobTask->task_qty,
                    'ExecQty' => 0,
                    'ExecUser' => 'LOCUS',
                    'ExecDate' => \now()->format('Y-m-d\TH:i:s'),
                    'ExecRobot' => null,
                    'ItemNo' => $orderJobTask->item_no,
                    'ExceptionCode' => 'TOTEFULL',
                    'ExceptionReason' => '',
                ];
            }
            $data['JobTasks']['OrderJobResultTask'] = $orderJobResultTasks;

            $response = $this->adminSignIn()->postJson(
                route('admin.hybrid-picking.order-job-result'),
                $data
            );
            $response->assertStatus(200);
            $response->assertExactJson([
                'code' => 200,
                'message' => 'success',
            ]);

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
        /** @var HybridPickingOrderJob $orderJob */
        foreach ($batchOutboundOrder->hybridPickingOrderJobs as $orderJob) {
            $data = [
                'EventType' => 'PICKCOMPLETE',
                'EventInfo' => '',
                'JobId' => $orderJob->id,
                'JobStatus' => 'COMPLETED',
                'JobDate' => \now()->format('Y-m-d\TH:i:s'),
                'JobStation' => 'LOCUS',
                'ToteId' => $orderJob->label_sn,
                'JobRobot' => null,
                'JobMethod' => $orderJob->job_method,
                'RequestId' => HybridPickingOrderJob::createRequestId(),
                'JobTasks' => [
                    'OrderJobResultTask' => []
                ]
            ];

            $orderJobResultTasks = [];
            foreach ($orderJob->tasks as $orderJobTask) {
                $orderJobResultTasks[] = [
                    'JobTaskId' => $orderJobTask->id,
                    'OrderId' => $orderJobTask->order_sn,
                    'OrderLineId' => $orderJobTask->order_line_id,
                    'OrderTaskId' => $orderJobTask->order_task_id,
                    'CustOwner' => $orderJobTask->cust_owner,
                    'SiteId' => $orderJobTask->site_id,
                    'TaskStatus' => 'COMPLETED',
                    'TaskType' => $orderJobTask->task_type,
                    'TaskLocation' => $orderJobTask->task_location,
                    'TaskQty' => $orderJobTask->task_qty,
                    'ExecQty' => 0,
                    'ExecUser' => 'LOCUS',
                    'ExecDate' => \now()->format('Y-m-d\TH:i:s'),
                    'ExecRobot' => null,
                    'ItemNo' => $orderJobTask->item_no,
                    'ExceptionCode' => 'UNKNOW',
                    'ExceptionReason' => '',
                ];
            }
            $data['JobTasks']['OrderJobResultTask'] = $orderJobResultTasks;

            $response = $this->adminSignIn()->postJson(
                route('admin.hybrid-picking.order-job-result'),
                $data
            );
            $response->assertStatus(200);
            $response->assertExactJson([
                'code' => 200,
                'message' => 'success',
            ]);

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
        /** @var HybridPickingOrderJob $orderJob */
        foreach ($batchOutboundOrder->hybridPickingOrderJobs as $orderJob) {
            $data = [
                'EventType' => 'PICKCOMPLETE',
                'EventInfo' => '',
                'JobId' => $orderJob->id,
                'JobStatus' => 'COMPLETED',
                'JobDate' => \now()->format('Y-m-d\TH:i:s'),
                'JobStation' => 'LOCUS',
                'ToteId' => $orderJob->label_sn,
                'JobRobot' => null,
                'JobMethod' => $orderJob->job_method,
                'RequestId' => HybridPickingOrderJob::createRequestId(),
                'JobTasks' => [
                    'OrderJobResultTask' => []
                ]
            ];

            $orderJobResultTasks = [];
            foreach ($orderJob->tasks as $orderJobTask) {
                $orderJobResultTasks[] = [
                    'JobTaskId' => $orderJobTask->id,
                    'OrderId' => $orderJobTask->order_sn,
                    'OrderLineId' => $orderJobTask->order_line_id,
                    'OrderTaskId' => $orderJobTask->order_task_id,
                    'CustOwner' => $orderJobTask->cust_owner,
                    'SiteId' => $orderJobTask->site_id,
                    'TaskStatus' => 'COMPLETED',
                    'TaskType' => $orderJobTask->task_type,
                    'TaskLocation' => $orderJobTask->task_location,
                    'TaskQty' => $orderJobTask->task_qty,
                    'ExecQty' => 0,
                    'ExecUser' => 'LOCUS',
                    'ExecDate' => \now()->format('Y-m-d\TH:i:s'),
                    'ExecRobot' => null,
                    'ItemNo' => $orderJobTask->item_no,
                    'ExceptionCode' => 'SHORT',
                    'ExceptionReason' => '',
                ];
            }
            $data['JobTasks']['OrderJobResultTask'] = $orderJobResultTasks;

            $response = $this->adminSignIn()->postJson(
                route('admin.hybrid-picking.order-job-result'),
                $data
            );
            $response->assertStatus(200);
            $response->assertExactJson([
                'code' => 200,
                'message' => 'success',
            ]);

            $orderJob->refresh();

            foreach ($orderJob->tasks()->withTrashed()->get() as $task) {
                $this->assertNotNull($orderJobTask->orderable->hybrid_pick_failed_at);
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
        /** @var HybridPickingOrderJob $orderJob */
        foreach ($batchOutboundOrder->hybridPickingOrderJobs as $orderJob) {
            $data = [
                'EventType' => 'PICKCOMPLETE',
                'EventInfo' => '',
                'JobId' => $orderJob->id,
                'JobStatus' => 'COMPLETED',
                'JobDate' => \now()->format('Y-m-d\TH:i:s'),
                'JobStation' => 'LOCUS',
                'ToteId' => $orderJob->label_sn,
                'JobRobot' => null,
                'JobMethod' => $orderJob->job_method,
                'RequestId' => HybridPickingOrderJob::createRequestId(),
                'JobTasks' => [
                    'OrderJobResultTask' => []
                ]
            ];

            $orderJobResultTasks = [];
            foreach ($orderJob->tasks as $key => $orderJobTask) {
                $orderJobResultTasks[$key] = [
                    'JobTaskId' => $orderJobTask->id,
                    'OrderId' => $orderJobTask->order_sn,
                    'OrderLineId' => $orderJobTask->order_line_id,
                    'OrderTaskId' => $orderJobTask->order_task_id,
                    'CustOwner' => $orderJobTask->cust_owner,
                    'SiteId' => $orderJobTask->site_id,
                    'TaskStatus' => 'COMPLETED',
                    'TaskType' => $orderJobTask->task_type,
                    'TaskLocation' => $orderJobTask->task_location,
                    'TaskQty' => $orderJobTask->task_qty,
                    'ExecQty' => 0,
                    'ExecUser' => 'LOCUS',
                    'ExecDate' => \now()->format('Y-m-d\TH:i:s'),
                    'ExecRobot' => null,
                    'ItemNo' => $orderJobTask->item_no,
                    'ExceptionCode' => 'SHORT',
                    'ExceptionReason' => '',
                ];
                // 模拟部分不缺货的任务
                if (0 == $key % 2) {
                    $orderJobResultTasks[$key]['ExecQty'] = $orderJobTask->task_qty;
                    $orderJobResultTasks[$key]['ExceptionCode'] = '';
                }
            }

            $data['JobTasks']['OrderJobResultTask'] = $orderJobResultTasks;

            $response = $this->adminSignIn()->postJson(
                route('admin.hybrid-picking.order-job-result'),
                $data
            );
            $response->assertStatus(200);
            $response->assertExactJson([
                'code' => 200,
                'message' => 'success',
            ]);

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

            $response = $this->adminSignIn()->postJson(
                route('admin.hybrid-picking.order-job-result'),
                $data
            );
            $response->assertStatus(200);
            $response->assertExactJson([
                'code' => 200,
                'message' => 'success',
            ]);
        }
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
        /** @var HybridPickingOrderJob $orderJob */
        foreach ($batchOutboundOrder->hybridPickingOrderJobs as $key => $orderJob) {
            $data = [
                'EventType' => 'PICKCOMPLETE',
                'EventInfo' => '',
                'JobId' => $orderJob->id,
                'JobStatus' => 'COMPLETED',
                'JobDate' => \now()->format('Y-m-d\TH:i:s'),
                'RequestId' => HybridPickingOrderJob::createRequestId(),
                'JobStation' => 'LOCUS',
                'ToteId' => $orderJob->label_sn,
                'JobRobot' => null,
                'JobMethod' => $orderJob->job_method,
                'JobTasks' => [
                    'OrderJobResultTask' => []
                ]
            ];

            $orderJobResultTasks = [];
            $orderJobResultTotefullTasks = [];
            foreach ($orderJob->tasks as $key => $orderJobTask) {
                $orderJobResultTaskData = [
                    'JobTaskId' => $orderJobTask->id,
                    'OrderId' => $orderJobTask->order_sn,
                    'OrderLineId' => $orderJobTask->order_line_id,
                    'OrderTaskId' => $orderJobTask->order_task_id,
                    'CustOwner' => $orderJobTask->cust_owner,
                    'SiteId' => $orderJobTask->site_id,
                    'TaskStatus' => 'COMPLETED',
                    'TaskType' => $orderJobTask->task_type,
                    'TaskLocation' => $orderJobTask->task_location,
                    'TaskQty' => $orderJobTask->task_qty,
                    'ExecQty' => $orderJobTask->task_qty,
                    'ExecUser' => 'LOCUS',
                    'ExecDate' => \now()->format('Y-m-d\TH:i:s'),
                    'ExecRobot' => null,
                    'ItemNo' => $orderJobTask->item_no,
                    'ExceptionCode' => '',
                    'ExceptionReason' => '',
                ];

                $orderJobResultTasks[] = $orderJobResultTaskData;
            }
            $data['JobTasks']['OrderJobResultTask'] = $orderJobResultTasks;
            // 模拟一部分标准类型的作业
            if (0 == $key % 3) {
                $orderJob->single_unit = false;
                $orderJob->job_method = HybridPickingOrderJob::JOB_METHOD_STANDARD;
                $orderJob->save();
            };

            // 先执行 totefull 对应的 pickComplete 回调
            $response = $this->adminSignIn()->postJson(
                route('admin.hybrid-picking.order-job-result'),
                $data
            );
            $response->assertStatus(200);
            $response->assertExactJson([
                'code' => 200,
                'message' => 'success',
            ]);

            // 再执行一次 pickComplete 回调
            $data['RequestId'] = HybridPickingOrderJob::createRequestId();
            $response = $this->adminSignIn()->postJson(
                route('admin.hybrid-picking.order-job-result'),
                $data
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
