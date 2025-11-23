<?php

namespace Tests\old\Unit\Controllers\Http\Controllers\Admin\BatchOutboundOrdersController;

use App\Models\RobotOrderJob;
use App\Models\RobotOrderJobTask;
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

class HeldRobotSortReleaseTest extends RobotTestCase
{
    public function setUp(): void
    {
        parent::setUp();
    }

    /**
     * 释放暂停作业回调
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
    public function heldRobotReleaseCallBack(OutboundOrderPickingBatch $batchOutboundOrder)
    {
        $batchOutboundOrder->refresh();
        /** @var RobotOrderJob $orderJob */
        foreach ($batchOutboundOrder->robotOrderJobs as $key => $orderJob) {
            $data = [
                'EventType' => '',
                'JobId' => $orderJob->id,
                'JobStatus' => 'COMPLETED',
                'JobDate' => \now()->format('Y-m-d\TH:i:s'),
                'RequestId' => $this->getRequestId(),
            ];

            $eventType = 'HOLDRELEASECOMPLETE';
            $expectedState = RobotOrderJob::STATE_PROCESSING;

            if (0 == $key % 2) {
                $eventType = 'HOLDRELEASEREJECT';
                $data['EventInfo'] = 'Job has already been cancelled and cannot be released from hold';
                $expectedState = RobotOrderJob::STATE_HOLD;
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
            $this->assertEquals($expectedState, $orderJob->state);

            // 断言 orderJObTask 状态
            if ('HOLDRELEASECOMPLETE' == $eventType) {
                $this->assertEquals(
                    $orderJob->tasks()->count(),
                    $orderJob->tasks()
                        ->where('state', RobotOrderJobTask::STATE_PROCESSING)
                        ->count()
                );
            }
        }
    }

    /**
     * heldRobotSortRelease - 指定作业 - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testHeldRobotSortReleaseSuccess()
    {
        $batchOutboundOrder = $this->sortWithRobot(true);
        $this->newRobotCallback($batchOutboundOrder, true, true);

        $batchOutboundOrder->refresh();

        $response = $this->adminSignIn()->patchJson(
            route('admin.batch-outbound-orders.held-robot-sort-release', [
                'id' => $batchOutboundOrder->id
            ]),
            [
                'robotJobIds' => $batchOutboundOrder->robotOrderJobs()->pluck('id')
            ]
        );

        $response->assertOk();

        // 模拟回调
        $this->heldRobotReleaseCallBack($batchOutboundOrder);
    }

    /**
     * heldRobotSortRelease - 不指定作业 - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testHeldRobotSortReleaseNotSpecifyJobSuccess()
    {
        $batchOutboundOrder = $this->sortWithRobot(true);
        $this->newRobotCallback($batchOutboundOrder, true, true);

        $batchOutboundOrder->refresh();

        $response = $this->adminSignIn()->patchJson(
            route('admin.batch-outbound-orders.held-robot-sort-release', [
                'id' => $batchOutboundOrder->id
            ]),
            [
                'robotJobIds' => []
            ]
        );

        $response->assertOk();

        // 模拟回调
        $this->heldRobotReleaseCallBack($batchOutboundOrder);
    }

    /**
     * heldRobotSortRelease - 批次状态不是 sorting
     * @test
     * @group Unit/Controllers
     */
    public function testHeldRobotSortReleaseStateNotSorting()
    {
        $batchOutboundOrder = \factory(OutboundOrderPickingBatch::class)->create();
        $batchOutboundOrder->state = OutboundOrderPickingBatch::STATE_SORTED;
        $batchOutboundOrder->sort_with = OutboundOrderPickingBatch::SORT_WITH_ROBOT;
        $batchOutboundOrder->save();
        $response = $this->adminSignIn()->patch(
            route('admin.batch-outbound-orders.held-robot-sort-release', [
                'id' => $batchOutboundOrder->id
            ])
        );

        $response->assertExactJson([
            'message' => '拣货批次不是「分拣中状态」不支持释放暂停',
            'code' => 400,
        ]);
    }

    /**
     * heldRobotSortRelease - 批次不存在
     * @test
     * @group Unit/Controllers
     */
    public function testHeldRobotSortReleaseBatchOutboundOrderNotFound()
    {
        $response = $this->adminSignIn()->patch(
            route('admin.batch-outbound-orders.held-robot-sort-release', [
                'id' => \random_int(1, 100)
            ])
        );

        $response->assertExactJson([
            'message' => '拣货批次不存在',
            'code' => 400,
        ]);
    }

    /**
     * heldRobotSortRelease - robotJobIds 不传
     * @test
     * @group Unit/Controllers
     */
    public function testHeldRobotSortReleaseNotSendRobotJobIds()
    {
        $batchOutboundOrder = \factory(OutboundOrderPickingBatch::class)->create();
        $batchOutboundOrder->state = OutboundOrderPickingBatch::STATE_SORTING;
        $batchOutboundOrder->sort_with = OutboundOrderPickingBatch::SORT_WITH_ROBOT;
        $batchOutboundOrder->save();
        $response = $this->adminSignIn()->patch(
            route('admin.batch-outbound-orders.held-robot-sort-release', [
                'id' => $batchOutboundOrder->id
            ])
        );

        $response->assertExactJson([
            'message' => '机器人作业ids必须是数组或者空数组。',
            'code' => 400,
        ]);
    }

    /**
     * heldRobotSortRelease - 不是「机器人拣货」不支持释放暂停
     * @test
     * @group Unit/Controllers
     */
    public function testHeldRobotSortReleaseBatchOutboundOrderNotSortWithRobot()
    {
        $batchOutboundOrder = \factory(OutboundOrderPickingBatch::class)->create();
        $batchOutboundOrder->state = OutboundOrderPickingBatch::STATE_SORTING;
        $batchOutboundOrder->sort_with = OutboundOrderPickingBatch::SORT_WITH_MANUAL;
        $batchOutboundOrder->save();
        $response = $this->adminSignIn()->patch(
            route('admin.batch-outbound-orders.held-robot-sort-release', [
                'id' => $batchOutboundOrder->id
            ])
        );

        $response->assertExactJson([
            'message' => '拣货批次不是「机器人拣货」不支持释放暂停',
            'code' => 400,
        ]);
    }

    /**
     * heldRobotSortRelease - 作业不是 HOLD 状态
     * @test
     * @group Unit/Controllers
     */
    public function testHeldRobotSortReleaseOrderJobNotHold()
    {
        $batchOutboundOrder = $this->sortWithRobot();
        $this->newRobotCallback($batchOutboundOrder, false, true);

        $batchOutboundOrder->refresh();

        $orderJobIds = $batchOutboundOrder->robotOrderJobs()
            ->orderBy('id')
            ->pluck('id');

        $response = $this->adminSignIn()->patchJson(
            route('admin.batch-outbound-orders.held-robot-sort-release', [
                'id' => $batchOutboundOrder->id
            ]),
            [
                'robotJobIds' => $orderJobIds
            ]
        );

        $response->assertExactJson([
            'message' => '机器人作业-' . $orderJobIds[0] . '-不是「暂停」状态不支持释放',
            'code' => 400,
        ]);
    }
}
