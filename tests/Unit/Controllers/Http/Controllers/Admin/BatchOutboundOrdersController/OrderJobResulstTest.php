<?php

namespace Tests\Unit\Controllers\Http\Controllers\Admin\BatchOutboundOrdersController;

use App\Models\Robot;
use App\Models\RobotOrderJob;
use App\Models\RobotOrderJobPicking;
use App\Models\RobotOrderJobTask;
use App\Models\RobotToteBin;
use App\OutboundOrder;
use Spatie\ArrayToXml\ArrayToXml;

class OrderJobResulstTest extends RobotTestCase
{
    public function setUp(): void
    {
        parent::setUp();
    }

    /**
     * orderJobResult TOTEINDUCT 料箱放置 - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testToteInDuctSuccess()
    {
        $batchOutboundOrder = $this->sortWithRobot();
        $this->newRobotCallback($batchOutboundOrder, false, true);

        $this->toteInDuctSuccess($batchOutboundOrder);
    }

    /**
     * orderJobResult TOTEINDUCT 料箱放置 - ToteId 传递的是料格编号，料箱不存在
     * @test
     * @group Unit/Controllers
     */
    public function testToteInDuctToteWithToteBinLabelSnNotFoundFail()
    {
        $batchOutboundOrder = $this->sortWithRobot();
        $this->newRobotCallback($batchOutboundOrder, false, true);

        $orderJob = $batchOutboundOrder->robotOrderJobs[0];
        $data = [
            'EventType' => 'TOTEINDUCT',
            'EventInfo' => '',
            'JobId' => $orderJob->id,
            'JobDate' => \now()->format('Y-m-d\TH:i:s'),
            'RequestId' => null,
            'ToteId' => 'Ptote_sn_test',
            'JobRobot' => 'robot_sn_test',
        ];

        $xmlData = ArrayToXml::convert($data, 'OrderJobResult');
        $response = $this->call(
            'POST',
            route('api.robot.orderJobResult'),
            [],
            [],
            [],
            $this->setHeaders(),
            $xmlData
        );

        $response->assertStatus(500);
        $response->assertSee('机器人 orderJobResult 回调异常：料箱不存在');
    }

    /**
     * orderJobResult TOTEINDUCT 料箱放置 - 料箱不存在 - 失败
     * @test
     * @group Unit/Controllers
     */
    public function testToteInDuctToteNotFoundFail()
    {
        $batchOutboundOrder = $this->sortWithRobot();
        $this->newRobotCallback($batchOutboundOrder, false, true);

        $orderJob = $batchOutboundOrder->robotOrderJobs[0];
        $data = [
            'EventType' => 'TOTEINDUCT',
            'EventInfo' => '',
            'JobId' => $orderJob->id,
            'JobDate' => \now()->format('Y-m-d\TH:i:s'),
            'RequestId' => null,
            'ToteId' => 'tote_sn_test',
            'JobRobot' => 'robot_sn_test',
        ];

        $xmlData = ArrayToXml::convert($data, 'OrderJobResult');
        $response = $this->call(
            'POST',
            route('api.robot.orderJobResult'),
            [],
            [],
            [],
            $this->setHeaders(),
            $xmlData
        );

        $response->assertStatus(500);
        $response->assertSee('机器人 orderJobResult 回调异常：料箱不存在');
    }

    /**
     * orderJobResult TOTEINDUCT 料箱放置 - 机器人不存在 - 失败
     * @test
     * @group Unit/Controllers
     */
    public function testToteInDuctRobotNotFoundFail()
    {
        $batchOutboundOrder = $this->sortWithRobot();
        $this->newRobotCallback($batchOutboundOrder, false, true);
        $orderJob = $batchOutboundOrder->robotOrderJobs[0];
        $toteBin = \factory(RobotToteBin::class)->create();
        $data = [
            'EventType' => 'TOTEINDUCT',
            'EventInfo' => '',
            'JobId' => $orderJob->id,
            'JobDate' => \now()->format('Y-m-d\TH:i:s'),
            'RequestId' => null,
            'ToteId' => $toteBin->label_sn,
            'JobRobot' => 'robot_sn_test',
        ];

        $xmlData = ArrayToXml::convert($data, 'OrderJobResult');
        $response = $this->call(
            'POST',
            route('api.robot.orderJobResult'),
            [],
            [],
            [],
            $this->setHeaders(),
            $xmlData
        );

        $response->assertStatus(200);
        // $response->assertStatus(500);
        // $response->assertSee('机器人 orderJobResult 回调异常：机器人不存在');
    }

    /**
     * orderJobResult TOTEINDUCT 料箱放置 - 料箱重复
     * @test
     * @group Unit/Controllers
     */
    // public function testToteInDuctDupTote()
    // {
    //     $batchOutboundOrder = $this->sortWithRobot();
    //     $this->newRobotCallback($batchOutboundOrder, false, true);

    //     $batchOutboundOrder->refresh();
    //     /** @var RobotOrderJob $orderJob */
    //     foreach ($batchOutboundOrder->robotOrderJobs as $orderJob) {
    //         // mock 不是 single_unit 的情况
    //         $orderJob->job_method = RobotOrderJob::JOB_METHOD_STANDARD;
    //         $orderJob->single_unit = false;
    //         $orderJob->save();

    //         $toteBin = \factory(RobotToteBin::class)->create();
    //         $toteBin->occupied = true;
    //         $toteBin->save();
    //         $robot = \factory(Robot::class)->create();
    //         $data = [
    //             'EventType' => 'TOTEINDUCT',
    //             'EventInfo' => '',
    //             'JobId' => $orderJob->id,
    //             'JobDate' => \now()->format('Y-m-d\TH:i:s'),
    //             'RequestId' => null,
    //             'ToteId' => $toteBin->label_sn,
    //             'JobRobot' => $robot->robot_sn,
    //         ];

    //         $xmlData = ArrayToXml::convert($data, 'OrderJobResult');

    //         $response = $this->call(
    //             'POST',
    //             route('api.robot.orderJobResult'),
    //             [],
    //             [],
    //             [],
    //             $this->setHeaders(),
    //             $xmlData
    //         );

    //         $response->assertStatus(200);
    //         $result = $response->getContent();
    //         $this->assertXmlStringEqualsXmlString($result, ArrayToXml::convert(['message' => 'Success'], 'OrderJobResult'));

    //         $orderJob->refresh();
    //         $this->assertEquals('放置料箱-异常', $orderJob->last_callback_event);
    //     }
    // }

    /**
     * orderJobResult PICK - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testPickSuccess()
    {
        $batchOutboundOrder = $this->sortWithRobot();
        $this->newRobotCallback($batchOutboundOrder, false, true);
        $this->toteInDuctSuccess($batchOutboundOrder);

        $batchOutboundOrder->refresh();
        /** @var RobotOrderJob $orderJob */
        foreach ($batchOutboundOrder->robotOrderJobs as $orderJob) {
            $data = [
                'EventType' => 'PICK',
                'EventInfo' => '',
                'JobId' => $orderJob->id,
                'JobStatus' => 'COMPLETED',
                'JobDate' => \now()->format('Y-m-d\TH:i:s'),
                'JobStation' => 'LOCUS',
                'ToteId' => $orderJob->label_sn,
                'JobRobot' => $orderJob->robot->robot_sn,
                'JobMethod' => $orderJob->job_method,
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
                    'ExecRobot' => $orderJob->robot->robot_sn,
                    'ItemNo' => $orderJobTask->item_no,
                    'ExceptionCode' => '',
                    'ExceptionReason' => '',
                    'LotNo' => '',
                    'SerialNo' => '',
                ];
            }
            $data['JobTasks']['OrderJobResultTask'] = $orderJobResultTasks;
            $xmlData = ArrayToXml::convert($data, 'OrderJobResult');

            $response = $this->call(
                'POST',
                route('api.robot.orderJobResult'),
                [],
                [],
                [],
                $this->setHeaders(),
                $xmlData
            );

            $response->assertStatus(200);
            $result = $response->getContent();
            $this->assertXmlStringEqualsXmlString($result, ArrayToXml::convert(['message' => 'Success'], 'OrderJobResult'));

            // 模拟重复 pick
            $response = $this->call(
                'POST',
                route('api.robot.orderJobResult'),
                [],
                [],
                [],
                $this->setHeaders(),
                $xmlData
            );

            $response->assertStatus(200);
            $result = $response->getContent();
            $this->assertXmlStringEqualsXmlString($result, ArrayToXml::convert(['message' => 'Success'], 'OrderJobResult'));

            $orderJob->refresh();

            foreach ($orderJob->tasks as $task) {
                $this->assertNotEquals(null, $task->exec_user);
                $this->assertNotEquals(null, $task->exec_date);
                $this->assertNotEquals(null, $task->exec_robot);
                $this->assertEquals(RobotOrderJobTask::STATE_PROCESSING, $task->state);
                $this->assertEquals($task->task_qty, $task->exec_qty);
            }
            $this->assertEquals('拣选', $orderJob->last_callback_event);
        }
    }

    /**
     * orderJobResult PICK - SHORT
     * @test
     * @group Unit/Controllers
     */
    public function testPickShort()
    {
        $batchOutboundOrder = $this->sortWithRobot();
        $this->newRobotCallback($batchOutboundOrder, false, true);
        $this->toteInDuctSuccess($batchOutboundOrder);

        $batchOutboundOrder->refresh();
        /** @var RobotOrderJob $orderJob */
        foreach ($batchOutboundOrder->robotOrderJobs as $orderJob) {
            $data = [
                'EventType' => 'PICK',
                'EventInfo' => '',
                'JobId' => $orderJob->id,
                'JobStatus' => 'COMPLETED',
                'JobDate' => \now()->format('Y-m-d\TH:i:s'),
                'JobStation' => 'LOCUS',
                'ToteId' => $orderJob->label_sn,
                'JobRobot' => $orderJob->robot->robot_sn,
                'JobMethod' => $orderJob->job_method,
                'RequestId' => null,
                'JobTasks' => [
                    'OrderJobResultTask' => []
                ]
            ];

            $orderJobResultTasks = [];
            foreach ($orderJob->tasks as $orderJobTask) {
                $this->assertNull($orderJobTask->orderable->robot_pick_failed_at);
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
                    'ExecRobot' => $orderJob->robot->robot_sn,
                    'ItemNo' => $orderJobTask->item_no,
                    'ExceptionCode' => 'SHORT',
                    'ExceptionReason' => 'MISSING',
                    'LotNo' => '',
                    'SerialNo' => '',
                ];
            }
            $data['JobTasks']['OrderJobResultTask'] = $orderJobResultTasks;
            $xmlData = ArrayToXml::convert($data, 'OrderJobResult');

            $response = $this->call(
                'POST',
                route('api.robot.orderJobResult'),
                [],
                [],
                [],
                $this->setHeaders(),
                $xmlData
            );

            $response->assertStatus(200);
            $result = $response->getContent();
            $this->assertXmlStringEqualsXmlString($result, ArrayToXml::convert(['message' => 'Success'], 'OrderJobResult'));

            $orderJob->refresh();

            foreach ($orderJob->tasks as $task) {
                $this->assertNotEquals(null, $task->exec_user);
                $this->assertNotEquals(null, $task->exec_date);
                $this->assertNotEquals(null, $task->exec_robot);
                $this->assertNotEquals(null, $task->orderable->robot_pick_failed_at);
                $this->assertEquals(RobotOrderJobTask::STATE_FAILED, $task->state);
                $this->assertEquals(1, $task->picks()->count());
            }
            $this->assertEquals('拣选-异常', $orderJob->last_callback_event);
        }
    }

    /**
     * orderJobResult PICKCOMPLETE - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testPickCompleteSuccess()
    {
        $batchOutboundOrder = $this->sortWithRobot();
        $this->newRobotCallback($batchOutboundOrder, false, true);
        $this->toteInDuctSuccess($batchOutboundOrder);

        $batchOutboundOrder->refresh();
        /** @var RobotOrderJob $orderJob */
        foreach ($batchOutboundOrder->robotOrderJobs as $key => $orderJob) {
            $data = [
                'EventType' => 'PICK',
                'EventInfo' => '',
                'JobId' => $orderJob->id,
                'JobStatus' => 'COMPLETED',
                'JobDate' => \now()->format('Y-m-d\TH:i:s'),
                'JobStation' => 'LOCUS',
                'ToteId' => $orderJob->label_sn,
                'JobRobot' => $orderJob->robot->robot_sn,
                'JobMethod' => $orderJob->job_method,
                'RequestId' => null,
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
                    'ExecRobot' => $orderJob->robot->robot_sn,
                    'ItemNo' => $orderJobTask->item_no,
                    'ExceptionCode' => '',
                    'ExceptionReason' => '',
                ];
            }
            $data['JobTasks']['OrderJobResultTask'] = $orderJobResultTasks;
            // 模拟一部分标准类型的作业
            if (0 == $key % 3) {
                $orderJob->single_unit = false;
                $orderJob->job_method = RobotOrderJob::JOB_METHOD_STANDARD;
                $orderJob->save();
            }

            $xmlData = ArrayToXml::convert($data, 'OrderJobResult');

            // pick 回调
            $response = $this->call(
                'POST',
                route('api.robot.orderJobResult'),
                [],
                [],
                [],
                $this->setHeaders(),
                $xmlData
            );

            $response->assertStatus(200);
            $result = $response->getContent();
            $this->assertXmlStringEqualsXmlString($result, ArrayToXml::convert(['message' => 'Success'], 'OrderJobResult'));

            // pickComplete 回调
            $data['EventType'] = 'PICKCOMPLETE';
            $xmlData = ArrayToXml::convert($data, 'OrderJobResult');
            $response = $this->call(
                'POST',
                route('api.robot.orderJobResult'),
                [],
                [],
                [],
                $this->setHeaders(),
                $xmlData
            );

            $response->assertStatus(200);
            $result = $response->getContent();
            $this->assertXmlStringEqualsXmlString($result, ArrayToXml::convert(['message' => 'Success'], 'OrderJobResult'));

            $orderJob->refresh();

            foreach ($orderJob->tasks as $task) {
                $this->assertNotEquals(null, $task->exec_user);
                $this->assertNotEquals(null, $task->exec_date);
                $this->assertNotEquals(null, $task->exec_robot);
                $this->assertEquals(RobotOrderJobTask::STATE_SORTED, $task->state);
                $this->assertEquals(1, $task->picks()->count());
                $this->assertEquals(OutboundOrder::STATE_SORTED, $task->orderable->state);
            }

            $this->assertEquals(RobotOrderJob::STATE_SORTED, $orderJob->state);
            $this->assertEquals('拣选完成', $orderJob->last_callback_event);
            $this->assertEquals(\false, $orderJob->bin->occupied);
        }

        // 批次下的拣货作业是否全部完成
        $batchOutboundOrder->refresh();
        $this->assertEquals(true, $batchOutboundOrder->robot_completed);
    }

    /**
     * orderJobResult PICKCOMPLETE - 重复 pick - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testPickCompleteWithRepeatPickSuccess()
    {
        $batchOutboundOrder = $this->sortWithRobot();
        $this->newRobotCallback($batchOutboundOrder, false, true);
        $this->toteInDuctSuccess($batchOutboundOrder);

        $batchOutboundOrder->refresh();
        /** @var RobotOrderJob $orderJob */
        foreach ($batchOutboundOrder->robotOrderJobs as $key => $orderJob) {
            $data = [
                'EventType' => 'PICK',
                'EventInfo' => '',
                'JobId' => $orderJob->id,
                'JobStatus' => 'COMPLETED',
                'JobDate' => \now()->format('Y-m-d\TH:i:s'),
                'JobStation' => 'LOCUS',
                'ToteId' => $orderJob->label_sn,
                'JobRobot' => $orderJob->robot->robot_sn,
                'JobMethod' => $orderJob->job_method,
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
                    'ExecRobot' => $orderJob->robot->robot_sn,
                    'ItemNo' => $orderJobTask->item_no,
                    'ExceptionCode' => '',
                    'ExceptionReason' => '',
                ];
            }
            $data['JobTasks']['OrderJobResultTask'] = $orderJobResultTasks;
            // 模拟一部分标准类型的作业
            if (0 == $key % 3) {
                $orderJob->single_unit = false;
                $orderJob->job_method = RobotOrderJob::JOB_METHOD_STANDARD;
                $orderJob->save();
            }

            $xmlData = ArrayToXml::convert($data, 'OrderJobResult');

            // pick 回调
            $response = $this->call(
                'POST',
                route('api.robot.orderJobResult'),
                [],
                [],
                [],
                $this->setHeaders(),
                $xmlData
            );

            $response->assertStatus(200);
            $result = $response->getContent();
            $this->assertXmlStringEqualsXmlString($result, ArrayToXml::convert(['message' => 'Success'], 'OrderJobResult'));

            // 重复 pick
            $response1 = $this->call(
                'POST',
                route('api.robot.orderJobResult'),
                [],
                [],
                [],
                $this->setHeaders(),
                $xmlData
            );

            $response1->assertStatus(200);
            $result1 = $response1->getContent();
            $this->assertXmlStringEqualsXmlString($result1, ArrayToXml::convert(['message' => 'Success'], 'OrderJobResult'));

            // pickComplete 回调
            $data['EventType'] = 'PICKCOMPLETE';
            $xmlData = ArrayToXml::convert($data, 'OrderJobResult');
            $response = $this->call(
                'POST',
                route('api.robot.orderJobResult'),
                [],
                [],
                [],
                $this->setHeaders(),
                $xmlData
            );

            $response->assertStatus(200);
            $result = $response->getContent();
            $this->assertXmlStringEqualsXmlString($result, ArrayToXml::convert(['message' => 'Success'], 'OrderJobResult'));

            $orderJob->refresh();

            foreach ($orderJob->tasks as $task) {
                $this->assertNotEquals(null, $task->exec_user);
                $this->assertNotEquals(null, $task->exec_date);
                $this->assertNotEquals(null, $task->exec_robot);
                $this->assertEquals(RobotOrderJobTask::STATE_SORTED, $task->state);
                $this->assertEquals(2, $task->picks()->count());
                $this->assertEquals(OutboundOrder::STATE_SORTED, $task->orderable->state);
            }

            $this->assertEquals(RobotOrderJob::STATE_SORTED, $orderJob->state);
            $this->assertEquals('拣选完成', $orderJob->last_callback_event);
            $this->assertEquals(\false, $orderJob->bin->occupied);
        }

        // 批次下的拣货作业是否全部完成
        $batchOutboundOrder->refresh();
        $this->assertEquals(true, $batchOutboundOrder->robot_completed);
    }

    /**
     * orderJobResult PICKCOMPLETE - 包含已删除订单 - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testPickCompleteHasDeletedOrderSuccess()
    {
        $batchOutboundOrder = $this->sortWithRobot(false, 'rack');
        $this->newRobotCallback($batchOutboundOrder, false, true);
        $this->toteInDuctSuccess($batchOutboundOrder);

        $batchOutboundOrder->refresh();
        /** @var RobotOrderJob $orderJob */
        foreach ($batchOutboundOrder->robotOrderJobs as $key => $orderJob) {
            $data = [
                'EventType' => 'PICK',
                'EventInfo' => '',
                'JobId' => $orderJob->id,
                'JobStatus' => 'COMPLETED',
                'JobDate' => \now()->format('Y-m-d\TH:i:s'),
                'JobStation' => 'LOCUS',
                'ToteId' => $orderJob->label_sn,
                'JobRobot' => $orderJob->robot->robot_sn,
                'JobMethod' => $orderJob->job_method,
                'RequestId' => null,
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
                    'ExecRobot' => $orderJob->robot->robot_sn,
                    'ItemNo' => $orderJobTask->item_no,
                    'ExceptionCode' => '',
                    'ExceptionReason' => '',
                ];
            }
            $data['JobTasks']['OrderJobResultTask'] = $orderJobResultTasks;
            // 模拟一部分标准类型的作业
            if (0 == $key % 3) {
                $orderJob->single_unit = false;
                $orderJob->job_method = RobotOrderJob::JOB_METHOD_STANDARD;
                $orderJob->save();
            }

            // mock 一半已删除的订单
            if (0 == $key % 2) {
                $orderJobTask->orderable->delete();
            }

            $xmlData = ArrayToXml::convert($data, 'OrderJobResult');

            // pick 回调
            $response = $this->call(
                'POST',
                route('api.robot.orderJobResult'),
                [],
                [],
                [],
                $this->setHeaders(),
                $xmlData
            );

            $response->assertStatus(200);
            $result = $response->getContent();
            $this->assertXmlStringEqualsXmlString($result, ArrayToXml::convert(['message' => 'Success'], 'OrderJobResult'));

            // pickComplete 回调
            $data['EventType'] = 'PICKCOMPLETE';
            $xmlData = ArrayToXml::convert($data, 'OrderJobResult');
            $response = $this->call(
                'POST',
                route('api.robot.orderJobResult'),
                [],
                [],
                [],
                $this->setHeaders(),
                $xmlData
            );

            $response->assertStatus(200);
            $result = $response->getContent();
            $this->assertXmlStringEqualsXmlString($result, ArrayToXml::convert(['message' => 'Success'], 'OrderJobResult'));

            $orderJob->refresh();
            foreach ($orderJob->tasks as $task) {
                $this->assertNotEquals(null, $task->exec_user);
                $this->assertNotEquals(null, $task->exec_date);
                $this->assertNotEquals(null, $task->exec_robot);
                $this->assertEquals(RobotOrderJobTask::STATE_SORTED, $task->state);
                $this->assertEquals(1, $task->picks()->count());
            }

            $this->assertEquals(RobotOrderJob::STATE_SORTED, $orderJob->state);
            $this->assertEquals('拣选完成', $orderJob->last_callback_event);
            $this->assertEquals(\false, $orderJob->bin->occupied);
        }

        // 批次下的拣货作业是否全部完成
        $batchOutboundOrder->refresh();
        $this->assertEquals(true, $batchOutboundOrder->robot_completed);
    }

    /**
     * orderJobResult PICKCOMPLETE - TOTEFULL
     * @test
     * @group Unit/Controllers
     */
    public function testPickCompleteToteFull()
    {
        $batchOutboundOrder = $this->sortWithRobot();
        $this->newRobotCallback($batchOutboundOrder, false, true);
        $this->toteInDuctSuccess($batchOutboundOrder);

        $batchOutboundOrder->refresh();
        /** @var RobotOrderJob $orderJob */
        foreach ($batchOutboundOrder->robotOrderJobs as $orderJob) {
            $data = [
                'EventType' => 'PICK',
                'EventInfo' => '',
                'JobId' => $orderJob->id,
                'JobStatus' => 'COMPLETED',
                'JobDate' => \now()->format('Y-m-d\TH:i:s'),
                'JobStation' => 'LOCUS',
                'ToteId' => $orderJob->label_sn,
                'JobRobot' => $orderJob->robot->robot_sn,
                'JobMethod' => $orderJob->job_method,
                'RequestId' => null,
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
                    'ExecRobot' => $orderJob->robot->robot_sn,
                    'ItemNo' => $orderJobTask->item_no,
                    'ExceptionCode' => 'TOTEFULL',
                    'ExceptionReason' => '',
                ];
            }
            $data['JobTasks']['OrderJobResultTask'] = $orderJobResultTasks;
            $xmlData = ArrayToXml::convert($data, 'OrderJobResult');

            // pick 回调
            $response = $this->call(
                'POST',
                route('api.robot.orderJobResult'),
                [],
                [],
                [],
                $this->setHeaders(),
                $xmlData
            );

            $response->assertStatus(200);
            $result = $response->getContent();
            $this->assertXmlStringEqualsXmlString($result, ArrayToXml::convert(['message' => 'Success'], 'OrderJobResult'));

            // pickComplete 回调
            $data['EventType'] = 'PICKCOMPLETE';
            $xmlData = ArrayToXml::convert($data, 'OrderJobResult');
            $response = $this->call(
                'POST',
                route('api.robot.orderJobResult'),
                [],
                [],
                [],
                $this->setHeaders(),
                $xmlData
            );

            $response->assertStatus(200);
            $result = $response->getContent();
            $this->assertXmlStringEqualsXmlString($result, ArrayToXml::convert(['message' => 'Success'], 'OrderJobResult'));

            $orderJob->refresh();

            foreach ($orderJob->tasks as $task) {
                $this->assertNotEquals(null, $task->exec_user);
                $this->assertNotEquals(null, $task->exec_date);
                $this->assertNotEquals(null, $task->exec_robot);
                $this->assertEquals(RobotOrderJobTask::STATE_PROCESSING, $task->state);
                $this->assertEquals(1, $task->picks()->count());
            }
            $this->assertEquals(RobotOrderJob::STATE_PROCESSING, $orderJob->state);
            $this->assertEquals(false, $orderJob->bin->occupied);
            $this->assertEquals('拣选完成', $orderJob->last_callback_event);
        }

        // 批次下的拣货作业是否全部完成
        $batchOutboundOrder->refresh();
        $this->assertEquals(false, $batchOutboundOrder->robot_completed);
    }

    /**
     * orderJobResult PICKCOMPLETE - UNKNOW EXCEPTION
     * @test
     * @group Unit/Controllers
     */
    public function testPickCompleteUnknownException()
    {
        $batchOutboundOrder = $this->sortWithRobot();
        $this->newRobotCallback($batchOutboundOrder, false, true);
        $this->toteInDuctSuccess($batchOutboundOrder);

        $batchOutboundOrder->refresh();
        /** @var RobotOrderJob $orderJob */
        foreach ($batchOutboundOrder->robotOrderJobs as $orderJob) {
            $data = [
                'EventType' => 'PICK',
                'EventInfo' => '',
                'JobId' => $orderJob->id,
                'JobStatus' => 'COMPLETED',
                'JobDate' => \now()->format('Y-m-d\TH:i:s'),
                'JobStation' => 'LOCUS',
                'ToteId' => $orderJob->label_sn,
                'JobRobot' => $orderJob->robot->robot_sn,
                'JobMethod' => $orderJob->job_method,
                'RequestId' => null,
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
                    'ExecRobot' => $orderJob->robot->robot_sn,
                    'ItemNo' => $orderJobTask->item_no,
                    'ExceptionCode' => 'UNKNOW',
                    'ExceptionReason' => '',
                ];
            }
            $data['JobTasks']['OrderJobResultTask'] = $orderJobResultTasks;
            $xmlData = ArrayToXml::convert($data, 'OrderJobResult');

            // pick 回调
            $response = $this->call(
                'POST',
                route('api.robot.orderJobResult'),
                [],
                [],
                [],
                $this->setHeaders(),
                $xmlData
            );

            $response->assertStatus(200);
            $result = $response->getContent();
            $this->assertXmlStringEqualsXmlString($result, ArrayToXml::convert(['message' => 'Success'], 'OrderJobResult'));

            // pickComplete 回调
            $data['EventType'] = 'PICKCOMPLETE';
            $xmlData = ArrayToXml::convert($data, 'OrderJobResult');
            $response = $this->call(
                'POST',
                route('api.robot.orderJobResult'),
                [],
                [],
                [],
                $this->setHeaders(),
                $xmlData
            );

            $response->assertStatus(200);
            $result = $response->getContent();
            $this->assertXmlStringEqualsXmlString($result, ArrayToXml::convert(['message' => 'Success'], 'OrderJobResult'));

            $orderJob->refresh();

            foreach ($orderJob->tasks as $task) {
                $this->assertNotEquals(null, $task->exec_user);
                $this->assertNotEquals(null, $task->exec_date);
                $this->assertNotEquals(null, $task->exec_robot);
                $this->assertEquals(RobotOrderJobTask::STATE_FAILED, $task->state);
                $this->assertEquals(1, $task->picks()->count());
            }
            $this->assertEquals(RobotOrderJob::STATE_CANCELED, $orderJob->state);
            $this->assertEquals(false, $orderJob->bin->occupied);
            $this->assertEquals('拣选完成', $orderJob->last_callback_event);
        }

        // 批次下的拣货作业是否全部完成
        $batchOutboundOrder->refresh();
        $this->assertEquals(true, $batchOutboundOrder->robot_completed);
    }

    /**
     * orderJobResult PICKCOMPLETE - SHORT
     * @test
     * @group Unit/Controllers
     */
    public function testPickCompleteOtherException()
    {
        $batchOutboundOrder = $this->sortWithRobot();
        $this->newRobotCallback($batchOutboundOrder, false, true);
        $this->toteInDuctSuccess($batchOutboundOrder);

        $batchOutboundOrder->refresh();
        /** @var RobotOrderJob $orderJob */
        foreach ($batchOutboundOrder->robotOrderJobs as $orderJob) {
            $data = [
                'EventType' => 'PICK',
                'EventInfo' => '',
                'JobId' => $orderJob->id,
                'JobStatus' => 'COMPLETED',
                'JobDate' => \now()->format('Y-m-d\TH:i:s'),
                'JobStation' => 'LOCUS',
                'ToteId' => $orderJob->label_sn,
                'JobRobot' => $orderJob->robot->robot_sn,
                'JobMethod' => $orderJob->job_method,
                'RequestId' => null,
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
                    'ExecRobot' => $orderJob->robot->robot_sn,
                    'ItemNo' => $orderJobTask->item_no,
                    'ExceptionCode' => 'SHORT',
                    'ExceptionReason' => '',
                ];
            }
            $data['JobTasks']['OrderJobResultTask'] = $orderJobResultTasks;
            $xmlData = ArrayToXml::convert($data, 'OrderJobResult');

            $response = $this->call(
                'POST',
                route('api.robot.orderJobResult'),
                [],
                [],
                [],
                $this->setHeaders(),
                $xmlData
            );

            $response->assertStatus(200);
            $result = $response->getContent();
            $this->assertXmlStringEqualsXmlString($result, ArrayToXml::convert(['message' => 'Success'], 'OrderJobResult'));

            // pickComplete 回调
            $data['EventType'] = 'PICKCOMPLETE';
            $xmlData = ArrayToXml::convert($data, 'OrderJobResult');
            $response = $this->call(
                'POST',
                route('api.robot.orderJobResult'),
                [],
                [],
                [],
                $this->setHeaders(),
                $xmlData
            );

            $response->assertStatus(200);
            $result = $response->getContent();
            $this->assertXmlStringEqualsXmlString($result, ArrayToXml::convert(['message' => 'Success'], 'OrderJobResult'));

            $orderJob->refresh();

            foreach ($orderJob->tasks()->withTrashed()->get() as $task) {
                $this->assertNotEquals(null, $task->exec_user);
                $this->assertNotEquals(null, $task->exec_date);
                $this->assertNotEquals(null, $task->exec_robot);
                $this->assertEquals(RobotOrderJobTask::STATE_FAILED, $task->state);
                $this->assertEquals(1, $task->picks()->count());
                $this->assertEquals(OutboundOrder::STATE_WAITING_FOR_SORT, $task->orderable->state);
            }
            $this->assertEquals(RobotOrderJob::STATE_CANCELED, $orderJob->state);
            $this->assertEquals(false, $orderJob->bin->occupied);
            $this->assertEquals('拣选完成', $orderJob->last_callback_event);
        }

        $batchOutboundOrder->refresh();
        $this->assertEquals(true, $batchOutboundOrder->robot_completed);
    }

    /**
     * orderJobResult PICKCOMPLETE - SOME - SHORT
     * @test
     * @group Unit/Controllers
     */
    public function testPickCompleteSomeShortException()
    {
        $batchOutboundOrder = $this->sortWithRobot();
        $this->newRobotCallback($batchOutboundOrder, false, true);
        $this->toteInDuctSuccess($batchOutboundOrder);

        $batchOutboundOrder->refresh();
        /** @var RobotOrderJob $orderJob */
        foreach ($batchOutboundOrder->robotOrderJobs as $orderJob) {
            $data = [
                'EventType' => 'PICK',
                'EventInfo' => '',
                'JobId' => $orderJob->id,
                'JobStatus' => 'COMPLETED',
                'JobDate' => \now()->format('Y-m-d\TH:i:s'),
                'JobStation' => 'LOCUS',
                'ToteId' => $orderJob->label_sn,
                'JobRobot' => $orderJob->robot->robot_sn,
                'JobMethod' => $orderJob->job_method,
                'RequestId' => null,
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
                    'ExecRobot' => $orderJob->robot->robot_sn,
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
            $xmlData = ArrayToXml::convert($data, 'OrderJobResult');

            $response = $this->call(
                'POST',
                route('api.robot.orderJobResult'),
                [],
                [],
                [],
                $this->setHeaders(),
                $xmlData
            );

            $response->assertStatus(200);
            $result = $response->getContent();
            $this->assertXmlStringEqualsXmlString($result, ArrayToXml::convert(['message' => 'Success'], 'OrderJobResult'));

            // pickComplete 回调
            $data['EventType'] = 'PICKCOMPLETE';
            $xmlData = ArrayToXml::convert($data, 'OrderJobResult');
            $response = $this->call(
                'POST',
                route('api.robot.orderJobResult'),
                [],
                [],
                [],
                $this->setHeaders(),
                $xmlData
            );

            $response->assertStatus(200);
            $result = $response->getContent();
            $this->assertXmlStringEqualsXmlString($result, ArrayToXml::convert(['message' => 'Success'], 'OrderJobResult'));

            $orderJob->refresh();

            foreach ($orderJob->tasks()->withTrashed()->get() as $key => $task) {
                $this->assertNotEquals(null, $task->exec_user);
                $this->assertNotEquals(null, $task->exec_date);
                $this->assertNotEquals(null, $task->exec_robot);
                $this->assertEquals(1, $task->picks()->count());
                $this->assertEquals(OutboundOrder::STATE_SORTING, $task->orderable->state);
            }
            $this->assertEquals(RobotOrderJob::STATE_FAILED, $orderJob->state);
            $this->assertEquals(false, $orderJob->bin->occupied);
            $this->assertEquals('拣选完成', $orderJob->last_callback_event);
        }

        $batchOutboundOrder->refresh();
        $this->assertEquals(true, $batchOutboundOrder->robot_completed);
    }

    /**
     * orderJobResult TOTEMOVE 料箱移动 - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testToteMoveSuccess()
    {
        $batchOutboundOrder = $this->sortWithRobot();
        $this->newRobotCallback($batchOutboundOrder, false, true);
        $this->toteInDuctSuccess($batchOutboundOrder);

        $batchOutboundOrder->refresh();
        /** @var RobotOrderJob $orderJob */
        foreach ($batchOutboundOrder->robotOrderJobs as $orderJob) {
            $robot = \factory(Robot::class)->create();
            $data = [
                'EventType' => 'TOTEMOVE',
                'EventInfo' => '',
                'JobId' => $orderJob->id,
                'JobDate' => \now()->format('Y-m-d\TH:i:s'),
                'RequestId' => null,
                'ToteId' => $orderJob->tote_sn,
                'JobRobot' => $robot->robot_sn,
            ];

            $xmlData = ArrayToXml::convert($data, 'OrderJobResult');

            $response = $this->call(
                'POST',
                route('api.robot.orderJobResult'),
                [],
                [],
                [],
                $this->setHeaders(),
                $xmlData
            );

            $response->assertStatus(200);
            $result = $response->getContent();
            $this->assertXmlStringEqualsXmlString($result, ArrayToXml::convert(['message' => 'Success'], 'OrderJobResult'));

            // 作业「机器人id」是否更新成功
            $orderJob->refresh();
            $this->assertEquals($robot->id, $orderJob->robot_id);
            $this->assertEquals('料箱移动', $orderJob->last_callback_event);
            $this->assertEquals($robot->robot_sn, $orderJob->robot_sn);
        }
    }

    /**
     * orderJobResult TOTEMOVE 料箱移动 - 机器人不存在
     * @test
     * @group Unit/Controllers
     */
    public function testToteMoveRobotNotFound()
    {
        $batchOutboundOrder = $this->sortWithRobot();
        $this->newRobotCallback($batchOutboundOrder, false, true);
        $this->toteInDuctSuccess($batchOutboundOrder);

        $batchOutboundOrder->refresh();
        /** @var RobotOrderJob $orderJob */
        foreach ($batchOutboundOrder->robotOrderJobs as $orderJob) {
            $data = [
                'EventType' => 'TOTEMOVE',
                'EventInfo' => '',
                'JobId' => $orderJob->id,
                'JobDate' => \now()->format('Y-m-d\TH:i:s'),
                'RequestId' => null,
                'ToteId' => $orderJob->tote_sn,
                'JobRobot' => 'zhegebucunzai',
            ];

            $xmlData = ArrayToXml::convert($data, 'OrderJobResult');

            $response = $this->call(
                'POST',
                route('api.robot.orderJobResult'),
                [],
                [],
                [],
                $this->setHeaders(),
                $xmlData
            );

            $response->assertStatus(200);
            // $response->assertStatus(500);
            // $response->assertSee('机器人 orderJobResult 回调异常：机器人不存在');
        }
    }

    /**
     * orderJobResult UNKNOWN 未知事件类型 - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testUnknownSuccess()
    {
        $batchOutboundOrder = $this->sortWithRobot();
        $this->newRobotCallback($batchOutboundOrder, false, true);
        $this->toteInDuctSuccess($batchOutboundOrder);

        $batchOutboundOrder->refresh();
        /** @var RobotOrderJob $orderJob */
        foreach ($batchOutboundOrder->robotOrderJobs as $orderJob) {
            $robot = \factory(Robot::class)->create();
            $data = [
                'EventType' => 'UNKNOWN',
                'EventInfo' => '',
                'JobId' => $orderJob->id,
                'JobDate' => \now()->format('Y-m-d\TH:i:s'),
                'RequestId' => null,
                'ToteId' => $orderJob->tote_sn,
                'JobRobot' => $robot->robot_sn,
            ];

            $xmlData = ArrayToXml::convert($data, 'OrderJobResult');

            $response = $this->call(
                'POST',
                route('api.robot.orderJobResult'),
                [],
                [],
                [],
                $this->setHeaders(),
                $xmlData
            );

            $response->assertStatus(200);
            $result = $response->getContent();
            $this->assertXmlStringEqualsXmlString($result, ArrayToXml::convert(['message' => 'Success'], 'OrderJobResult'));
        }
    }

    /**
     * orderJobResult MULT PICKCOMPLETE - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testMultPickCompleteSuccess()
    {
        $batchOutboundOrder = $this->sortWithRobot();
        $this->newRobotCallback($batchOutboundOrder, false, true);
        $this->toteInDuctSuccess($batchOutboundOrder);

        $batchOutboundOrder->refresh();
        /** @var RobotOrderJob $orderJob */
        foreach ($batchOutboundOrder->robotOrderJobs as $key => $orderJob) {
            $data = [
                'EventType' => 'PICK',
                'EventInfo' => '',
                'JobId' => $orderJob->id,
                'JobStatus' => 'COMPLETED',
                'JobDate' => \now()->format('Y-m-d\TH:i:s'),
                'JobStation' => 'LOCUS',
                'ToteId' => $orderJob->label_sn,
                'JobRobot' => $orderJob->robot->robot_sn,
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
                    'ExecRobot' => $orderJob->robot->robot_sn,
                    'ItemNo' => $orderJobTask->item_no,
                    'ExceptionCode' => '',
                    'ExceptionReason' => '',
                ];

                if ($key % 2 == 0) {
                    // 标记 totefull 的任务
                    $orderJobResultTotefullTasks[] = $orderJobResultTaskData;
                    $orderJobResultTaskData['ExceptionCode'] = 'TOTEFULL';
                    $orderJobResultTaskData['ExecQty'] = 0;
                }

                $orderJobResultTasks[] = $orderJobResultTaskData;
            }
            $data['JobTasks']['OrderJobResultTask'] = $orderJobResultTasks;
            // 模拟一部分标准类型的作业
            if (0 == $key % 3) {
                $orderJob->single_unit = false;
                $orderJob->job_method = RobotOrderJob::JOB_METHOD_STANDARD;
                $orderJob->save();
            };
            $xmlData = ArrayToXml::convert($data, 'OrderJobResult');

            // pick 回调
            $response = $this->call(
                'POST',
                route('api.robot.orderJobResult'),
                [],
                [],
                [],
                $this->setHeaders(),
                $xmlData
            );

            $response->assertStatus(200);
            $result = $response->getContent();
            $this->assertXmlStringEqualsXmlString($result, ArrayToXml::convert(['message' => 'Success'], 'OrderJobResult'));

            // totefull 的 task 重新 pick 回调
            $totefullData = $data;
            $totefullData['JobTasks']['OrderJobResultTask'] = $orderJobResultTotefullTasks;
            $totefullXmlData = ArrayToXml::convert($totefullData, 'OrderJobResult');
            $response = $this->call(
                'POST',
                route('api.robot.orderJobResult'),
                [],
                [],
                [],
                $this->setHeaders(),
                $totefullXmlData
            );

            $response->assertStatus(200);
            $result = $response->getContent();
            $this->assertXmlStringEqualsXmlString($result, ArrayToXml::convert(['message' => 'Success'], 'OrderJobResult'));

            // 先执行 totefull 重新 pick 以后对应的 pickComplete 回调
            $totefullData['EventType'] = 'PICKCOMPLETE';
            $totefullXmlData = ArrayToXml::convert($totefullData, 'OrderJobResult');
            $response = $this->call(
                'POST',
                route('api.robot.orderJobResult'),
                [],
                [],
                [],
                $this->setHeaders(),
                $totefullXmlData
            );

            $response->assertStatus(200);
            $result = $response->getContent();
            $this->assertXmlStringEqualsXmlString($result, ArrayToXml::convert(['message' => 'Success'], 'OrderJobResult'));

            // 再执行第一次 pick 对应的 pickComplete 回调
            $data['EventType'] = 'PICKCOMPLETE';
            $xmlData = ArrayToXml::convert($data, 'OrderJobResult');
            $response = $this->call(
                'POST',
                route('api.robot.orderJobResult'),
                [],
                [],
                [],
                $this->setHeaders(),
                $xmlData
            );

            $response->assertStatus(200);
            $result = $response->getContent();
            $this->assertXmlStringEqualsXmlString($result, ArrayToXml::convert(['message' => 'Success'], 'OrderJobResult'));

            $orderJob->refresh();

            foreach ($orderJob->tasks as $task) {
                $this->assertNotEquals(null, $task->exec_user);
                $this->assertNotEquals(null, $task->exec_date);
                $this->assertNotEquals(null, $task->exec_robot);
                $this->assertEquals(RobotOrderJobTask::STATE_SORTED, $task->state);
                $this->assertEquals($task->task_qty, $task->exec_qty);
                $this->assertEquals(OutboundOrder::STATE_SORTED, $task->orderable->state);
            }

            $this->assertEquals(RobotOrderJob::STATE_SORTED, $orderJob->state);
            $this->assertEquals('拣选完成', $orderJob->last_callback_event);
            $this->assertEquals(\false, $orderJob->bin->occupied);
        }

        // 批次下的拣货作业是否全部完成
        $batchOutboundOrder->refresh();
        $this->assertEquals(true, $batchOutboundOrder->robot_completed);
    }
}
