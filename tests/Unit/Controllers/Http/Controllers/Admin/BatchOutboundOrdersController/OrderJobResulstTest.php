<?php

namespace Tests\Unit\Controllers\Http\Controllers\Admin\BatchOutboundOrdersController;

use App\BatchOutboundOrder;
use App\Models\Robot;
use App\Models\RobotOrderJob;
use App\Models\RobotOrderJobTask;
use App\Models\RobotTote;
use InvalidArgumentException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Contracts\Container\BindingResolutionException;
use Psr\Container\NotFoundExceptionInterface;
use Psr\Container\ContainerExceptionInterface;
use LogicException;
use SebastianBergmann\RecursionContext\InvalidArgumentException as RecursionContextInvalidArgumentException;
use PHPUnit\Framework\ExpectationFailedException;
use PHPUnit\Util\Xml\Exception;
use Spatie\ArrayToXml\ArrayToXml;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;

class OrderJobResulstTest extends RobotTestCase
{
    public function setUp(): void
    {
        parent::setUp();
    }

    /**
     * ToteInDuct 回调 mock
     * @param BatchOutboundOrder $batchOutboundOrder
     * @return void
     * @throws InvalidArgumentException
     * @throws ModelNotFoundException
     * @throws BindingResolutionException
     * @throws NotFoundExceptionInterface
     * @throws ContainerExceptionInterface
     * @throws LogicException
     * @throws BadRequestException
     * @throws RecursionContextInvalidArgumentException
     * @throws ExpectationFailedException
     * @throws Exception
     */
    public function toteInDuctSuccess(BatchOutboundOrder $batchOutboundOrder)
    {
        $batchOutboundOrder->refresh();
        /** @var RobotOrderJob $orderJob */
        foreach ($batchOutboundOrder->robotOrderJobs as $key => $orderJob) {
            $tote = \factory(RobotTote::class)->create();
            $robot = \factory(Robot::class)->create();
            $data = [
                'EventType' => 'TOTEINDUCT',
                'EventInfo' => '',
                'JobId' => $orderJob->id,
                'JobDate' => \now()->format('Y-m-d\TH:i:s'),
                'RequestId' => $this->getRequestId(),
                'ToteId' => $tote->tote_sn,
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

            // 料箱是否占用成功
            $tote->refresh();
            $this->assertEquals(true, $tote->occupied);

            // 作业「机器人id」、「料箱id」、「料箱编号」是否更新成功
            $orderJob->refresh();
            $this->assertEquals($tote->id, $orderJob->tote_id);
            $this->assertEquals($tote->tote_sn, $orderJob->tote_sn);
            $this->assertEquals($robot->id, $orderJob->robot_id);
        }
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
     * orderJobResult TOTEINDUCT 料箱放置 - 料箱重复
     * @test
     * @group Unit/Controllers
     */
    public function testToteInDuctDupTote()
    {
        $batchOutboundOrder = $this->sortWithRobot();
        $this->newRobotCallback($batchOutboundOrder, false, true);

        $batchOutboundOrder->refresh();
        /** @var RobotOrderJob $orderJob */
        foreach ($batchOutboundOrder->robotOrderJobs as $orderJob) {
            // mock 不是 single_unit 的情况
            $orderJob->job_method = RobotOrderJob::JOB_METHOD_STANDARD;
            $orderJob->single_unit = false;
            $orderJob->save();

            $tote = \factory(RobotTote::class)->create();
            $tote->occupied = true;
            $tote->save();
            $robot = \factory(Robot::class)->create();
            $data = [
                'EventType' => 'TOTEINDUCT',
                'EventInfo' => '',
                'JobId' => $orderJob->id,
                'JobDate' => \now()->format('Y-m-d\TH:i:s'),
                'RequestId' => $this->getRequestId(),
                'ToteId' => $tote->tote_sn,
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
                'ToteId' => $orderJob->tote_sn,
                'JobRobot' => $orderJob->robot->robot_sn,
                'JobMethod' => $orderJob->job_method,
                'RequestId' => $this->getRequestId(),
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

            $orderJob->refresh();

            foreach ($orderJob->tasks as $task) {
                $this->assertNotEquals(null, $task->exec_user);
                $this->assertNotEquals(null, $task->exec_date);
                $this->assertNotEquals(null, $task->exec_robot);
                $this->assertEquals(RobotOrderJobTask::STATE_COMPLETED, $task->state);
            }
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
                'ToteId' => $orderJob->tote_sn,
                'JobRobot' => $orderJob->robot->robot_sn,
                'JobMethod' => $orderJob->job_method,
                'RequestId' => $this->getRequestId(),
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
                $this->assertEquals(RobotOrderJobTask::STATE_FAILED, $task->state);
            }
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
        foreach ($batchOutboundOrder->robotOrderJobs as $orderJob) {
            $data = [
                'EventType' => 'PICKCOMPLETE',
                'EventInfo' => '',
                'JobId' => $orderJob->id,
                'JobStatus' => 'COMPLETED',
                'JobDate' => \now()->format('Y-m-d\TH:i:s'),
                'JobStation' => 'LOCUS',
                'ToteId' => $orderJob->tote_sn,
                'JobRobot' => $orderJob->robot->robot_sn,
                'JobMethod' => $orderJob->job_method,
                'RequestId' => $this->getRequestId(),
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
                $this->assertEquals(RobotOrderJobTask::STATE_COMPLETED, $task->state);
            }
            $this->assertEquals(RobotOrderJob::STATE_COMPLETED, $orderJob->state);
        }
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
                'EventType' => 'PICKCOMPLETE',
                'EventInfo' => '',
                'JobId' => $orderJob->id,
                'JobStatus' => 'COMPLETED',
                'JobDate' => \now()->format('Y-m-d\TH:i:s'),
                'JobStation' => 'LOCUS',
                'ToteId' => $orderJob->tote_sn,
                'JobRobot' => $orderJob->robot->robot_sn,
                'JobMethod' => $orderJob->job_method,
                'RequestId' => $this->getRequestId(),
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
            }
            $this->assertEquals(RobotOrderJob::STATE_PROCESSING, $orderJob->state);
            $this->assertEquals(false, $orderJob->tote->occupied);
        }
    }

    /**
     * orderJobResult PICKCOMPLETE - TOTEFULL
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
                'EventType' => 'PICKCOMPLETE',
                'EventInfo' => '',
                'JobId' => $orderJob->id,
                'JobStatus' => 'COMPLETED',
                'JobDate' => \now()->format('Y-m-d\TH:i:s'),
                'JobStation' => 'LOCUS',
                'ToteId' => $orderJob->tote_sn,
                'JobRobot' => $orderJob->robot->robot_sn,
                'JobMethod' => $orderJob->job_method,
                'RequestId' => $this->getRequestId(),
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

            $orderJob->refresh();

            foreach ($orderJob->tasks as $task) {
                $this->assertNotEquals(null, $task->exec_user);
                $this->assertNotEquals(null, $task->exec_date);
                $this->assertNotEquals(null, $task->exec_robot);
                $this->assertEquals(RobotOrderJobTask::STATE_FAILED, $task->state);
            }
            $this->assertEquals(RobotOrderJob::STATE_FAILED, $orderJob->state);
            $this->assertEquals(false, $orderJob->tote->occupied);
        }
    }

    /**
     * orderJobResult TOTEINDUCT 料箱移动 - 成功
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
                'RequestId' => $this->getRequestId(),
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
        }
    }
}
