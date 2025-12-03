<?php

namespace Tests\old\Unit\Controllers\Http\Controllers\Admin\BatchOutboundOrdersController;

use App\Models\RobotOrderJob;
use App\Models\RobotOrderJobPicking;
use App\Models\RobotOrderJobTask;
use App\OutboundOrder;
use App\OutboundOrderPickingBatch;
use Illuminate\Contracts\Container\BindingResolutionException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use InvalidArgumentException as GlobalInvalidArgumentException;
use LogicException;
use PHPUnit\Framework\ExpectationFailedException;
use PHPUnit\Util\Xml\Exception;
use Psr\Container\ContainerExceptionInterface;
use Psr\Container\NotFoundExceptionInterface;
use SebastianBergmann\RecursionContext\InvalidArgumentException;
use Spatie\ArrayToXml\ArrayToXml;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;

class CancelRobotSortTest extends RobotTestCase
{
    public function setUp(): void
    {
        parent::setUp();
    }

    /**
     * 取消作业回调
     * @param OutboundOrderPickingBatch $batchOutboundOrder
     * @return void
     * @throws BindingResolutionException
     * @throws NotFoundExceptionInterface
     * @throws ContainerExceptionInterface
     * @throws LogicException
     * @throws BadRequestException
     * @throws InvalidArgumentException
     * @throws ExpectationFailedException
     * @throws Exception
     * @throws GlobalInvalidArgumentException
     * @throws ModelNotFoundException
     */
    public function cancelRobotSortCallBack(OutboundOrderPickingBatch $batchOutboundOrder)
    {
        $batchOutboundOrder->refresh();
        /** @var RobotOrderJob $orderJob */
        foreach ($batchOutboundOrder->robotOrderJobs()->withTrashed()->get() as $key => $orderJob) {
            $data = [
                'EventType' => '',
                'JobId' => $orderJob->id,
                'JobStatus' => 'COMPLETED',
                'JobDate' => \now()->format('Y-m-d\TH:i:s'),
                'RequestId' => $this->getRequestId(),
            ];
            $eventType = 'CANCELCOMPLETE';

            if (0 == $key % 2) {
                $eventType = 'CANCELREJECT';
                $data['EventInfo'] = 'Job has already been completed';
            }

            $data['EventType'] = $eventType;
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

            // 断言 orderJob 状态
            $orderJob->refresh();
            if ('CANCELCOMPLETE' == $eventType) {
                $this->assertContains($orderJob->state, [RobotOrderJob::STATE_CANCELED]);
            } else {
                $this->assertContains($orderJob->state, [
                    RobotOrderJob::STATE_HOLD,
                    RobotOrderJob::STATE_PROCESSING,
                    RobotOrderJob::STATE_ACCEPT
                ]);
            }

            // 如果有料格则判断料格是否释放成功
            if ($orderJob->label_sn) {
                $this->assertEquals(false, $orderJob->bin->occupied);
            }

            // 断言 orderJObTask 状态
            if ('CANCELCOMPLETE' == $eventType) {
                $this->assertEquals(
                    $orderJob->tasks()->count(),
                    $orderJob->tasks()
                        ->where('state', RobotOrderJobTask::STATE_CANCELED)
                        ->count()
                );
                // 回调取消完成后，订单是否退回到「等待分拣状态」
                $this->assertEquals(OutboundOrder::STATE_WAITING_FOR_SORT, $orderJob->tasks[0]->orderable->state);
            }
        }
    }

    /**
     * cancelRobotSort - 指定作业 - 从 PROCESSING 取消 - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testCancelRobotSortSuccess()
    {
        $batchOutboundOrder = $this->sortWithRobot();
        $this->newRobotCallback($batchOutboundOrder, false, true);
        $this->toteInDuctSuccess($batchOutboundOrder);

        $batchOutboundOrder->refresh();

        $response = $this->adminSignIn()->patchJson(
            route('admin.batch-outbound-orders.cancel-robot-sort', [
                'id' => $batchOutboundOrder->id
            ]),
            [
                'robotJobIds' => $batchOutboundOrder->robotOrderJobs()->pluck('id')
            ]
        );

        $response->assertOk();

        // 模拟回调
        $this->cancelRobotSortCallBack($batchOutboundOrder);
    }

    /**
     * cancelRobotSort - 指定作业 - 从 HOLD 取消 - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testCancelRobotSortFromHoldSuccess()
    {
        $batchOutboundOrder = $this->sortWithRobot(true);
        $this->newRobotCallback($batchOutboundOrder, true, true);

        $batchOutboundOrder->refresh();

        $response = $this->adminSignIn()->patchJson(
            route('admin.batch-outbound-orders.cancel-robot-sort', [
                'id' => $batchOutboundOrder->id
            ]),
            [
                'robotJobIds' => $batchOutboundOrder->robotOrderJobs()->pluck('id')
            ]
        );

        $response->assertOk();

        // 模拟回调
        $this->cancelRobotSortCallBack($batchOutboundOrder);
    }

    /**
     * cancelRobotSort - 指定作业 - 从 ACCEPT 取消 - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testCancelRobotSortFromAcceptSuccess()
    {
        $batchOutboundOrder = $this->sortWithRobot();
        $this->newRobotCallback($batchOutboundOrder, false, true);
        $batchOutboundOrder->refresh();

        $response = $this->adminSignIn()->patchJson(
            route('admin.batch-outbound-orders.cancel-robot-sort', [
                'id' => $batchOutboundOrder->id
            ]),
            [
                'robotJobIds' => $batchOutboundOrder->robotOrderJobs()->pluck('id')
            ]
        );

        $response->assertOk();

        // 模拟回调
        $this->cancelRobotSortCallBack($batchOutboundOrder);
    }

    /**
     * cancelRobotSort - 不指定作业 - 从 PROCESSING - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testCancelRobotSortNotSpecifyJobSuccess()
    {
        $batchOutboundOrder = $this->sortWithRobot();
        $this->newRobotCallback($batchOutboundOrder, false, true);
        $this->toteInDuctSuccess($batchOutboundOrder);

        $batchOutboundOrder->refresh();

        $response = $this->adminSignIn()->patchJson(
            route('admin.batch-outbound-orders.cancel-robot-sort', [
                'id' => $batchOutboundOrder->id
            ]),
            [
                'robotJobIds' => []
            ]
        );

        $response->assertOk();

        // 模拟回调
        $this->cancelRobotSortCallBack($batchOutboundOrder);
    }

    /**
     * cancelRobotSort - 不指定作业 - 从 PROCESSING - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testCancelRobotSortWhenNotSpecifyJobAndHaveNoCanCancelJobsFailed()
    {
        $batchOutboundOrder = $this->sortWithRobot();
        $this->newRobotCallback($batchOutboundOrder, false, true);
        $this->toteInDuctSuccess($batchOutboundOrder);

        $batchOutboundOrder->refresh();
        $batchOutboundOrder->robotOrderJobs()->update([
            'state' => RobotOrderJob::STATE_CANCELED,
        ]);

        $response = $this->adminSignIn()->patchJson(
            route('admin.batch-outbound-orders.cancel-robot-sort', [
                'id' => $batchOutboundOrder->id
            ]),
            [
                'robotJobIds' => []
            ]
        );

        $response->assertExactJson([
            'message' => '该批次没有可取消的作业',
            'code' => 400,
        ]);
    }

    /**
     * cancelRobotSort - 批次状态不是 sorting
     * @test
     * @group Unit/Controllers
     */
    public function testCancelRobotSortStateNotSorting()
    {
        $batchOutboundOrder = \factory(OutboundOrderPickingBatch::class)->create();
        $batchOutboundOrder->state = OutboundOrderPickingBatch::STATE_SORTED;
        $batchOutboundOrder->sort_with = OutboundOrderPickingBatch::SORT_WITH_ROBOT;
        $batchOutboundOrder->save();
        $response = $this->adminSignIn()->patch(
            route('admin.batch-outbound-orders.cancel-robot-sort', [
                'id' => $batchOutboundOrder->id
            ])
        );

        $response->assertExactJson([
            'message' => '拣货批次不是「分拣中状态」不支持取消',
            'code' => 400,
        ]);
    }

    /**
     * cancelRobotSort - 批次不存在
     * @test
     * @group Unit/Controllers
     */
    public function testCancelRobotSortBatchOutboundOrderNotFound()
    {
        $response = $this->adminSignIn()->patch(
            route('admin.batch-outbound-orders.cancel-robot-sort', [
                'id' => \random_int(1, 100)
            ])
        );

        $response->assertExactJson([
            'message' => '拣货批次不存在',
            'code' => 400,
        ]);
    }

    /**
     * cancelRobotSort - 不是「机器人拣货」不支持取消
     * @test
     * @group Unit/Controllers
     */
    public function testCancelRobotSortBatchOutboundOrderNotSortWithRobot()
    {
        $batchOutboundOrder = \factory(OutboundOrderPickingBatch::class)->create();
        $batchOutboundOrder->state = OutboundOrderPickingBatch::STATE_SORTING;
        $batchOutboundOrder->sort_with = OutboundOrderPickingBatch::SORT_WITH_MANUAL;
        $batchOutboundOrder->save();
        $response = $this->adminSignIn()->patch(
            route('admin.batch-outbound-orders.cancel-robot-sort', [
                'id' => $batchOutboundOrder->id
            ])
        );

        $response->assertExactJson([
            'message' => '拣货批次不是「机器人拣货」不支持取消',
            'code' => 400,
        ]);
    }

    /**
     * cancelRobotSort - 作业不是 HOLD  或 PROCESSING 状态
     * @test
     * @group Unit/Controllers
     */
    public function testCancelRobotSortOrderJobNotHoldOrProcessing()
    {
        $batchOutboundOrder = $this->sortWithRobot();

        $batchOutboundOrder->refresh();
        $orderJobIds = $batchOutboundOrder->robotOrderJobs()
            ->orderBy('id')
            ->pluck('id');

        $response = $this->adminSignIn()->patchJson(
            route('admin.batch-outbound-orders.cancel-robot-sort', [
                'id' => $batchOutboundOrder->id
            ]),
            [
                'robotJobIds' => $orderJobIds
            ]
        );

        $response->assertExactJson([
            'message' => '机器人作业-' . $orderJobIds[0] . '-不是「暂停」、「处理中」或「已接受」状态不支持取消',
            'code' => 400,
        ]);
    }

    /**
     * cancelRobotSort - 已收到 pick,pickcomplete 回调的作业不支持取消
     * @test
     * @group Unit/Controllers
     */
    public function testCancelRobotSortOrderJobHadPicked()
    {
        $batchOutboundOrder = $this->sortWithRobot();
        $this->toteInDuctSuccess($batchOutboundOrder);

        $batchOutboundOrder->refresh();
        $orderJobIds = $batchOutboundOrder->robotOrderJobs()
            ->orderBy('id')
            ->pluck('id');

            \factory(RobotOrderJobPicking::class)->create([
                'job_id' => $orderJobIds[0]
            ]);

        $response = $this->adminSignIn()->patchJson(
            route('admin.batch-outbound-orders.cancel-robot-sort', [
                'id' => $batchOutboundOrder->id
            ]),
            [
                'robotJobIds' => $orderJobIds
            ]
        );

        $response->assertExactJson([
            'message' => '机器人作业-' . $orderJobIds[0] . '-已收到 PICK 回调，不支持取消',
            'code' => 400,
        ]);
    }
}
