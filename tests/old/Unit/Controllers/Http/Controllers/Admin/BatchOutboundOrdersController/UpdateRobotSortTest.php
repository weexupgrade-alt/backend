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

class UpdateRobotSortTest extends RobotTestCase
{
    public function setUp(): void
    {
        parent::setUp();
    }

    /**
     * 更新作业回调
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
    public function updateRobotSortCallBack(OutboundOrderPickingBatch $batchOutboundOrder)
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

            $eventType = 'UPDATECOMPLETE';
            $expectedState = RobotOrderJob::STATE_PROCESSING;

            if (0 == $key % 2) {
                $eventType = 'UPDATEREJECT';
                $data['EventInfo'] = 'Job has already been completed';
                $expectedState = RobotOrderJob::STATE_PROCESSING;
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
            if ('UPDATECOMPLETE' == $eventType) {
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
     * updateRobotSort - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testUpdateRobotSortSuccess()
    {
        $batchOutboundOrder = $this->sortWithRobot();
        $this->newRobotCallback($batchOutboundOrder, false, true);
        $this->toteInDuctSuccess($batchOutboundOrder);

        $batchOutboundOrder->refresh();
        $robotJobs = $batchOutboundOrder->robotOrderJobs()
            ->get(['id', 'job_priority', 'job_priority_group', 'single_unit'])
            ->toArray();

        // mock standard
        $robotJobs[0]['single_unit'] = false;

        $response = $this->adminSignIn()->patchJson(
            route('admin.batch-outbound-orders.update-robot-sort', [
                'id' => $batchOutboundOrder->id
            ]),
            [
                'robotJobs' => $robotJobs
            ]
        );

        $response->assertOk();

        // 模拟回调
        $this->updateRobotSortCallBack($batchOutboundOrder);
    }

    /**
     * updateRobotSort - 批次状态不是 sorting
     * @test
     * @group Unit/Controllers
     */
    public function testUpdateRobotSortStateNotSorting()
    {
        $batchOutboundOrder = \factory(OutboundOrderPickingBatch::class)->create();
        $batchOutboundOrder->state = OutboundOrderPickingBatch::STATE_SORTED;
        $batchOutboundOrder->sort_with = OutboundOrderPickingBatch::SORT_WITH_ROBOT;
        $batchOutboundOrder->save();
        $response = $this->adminSignIn()->patch(
            route('admin.batch-outbound-orders.update-robot-sort', [
                'id' => $batchOutboundOrder->id
            ])
        );

        $response->assertExactJson([
            'message' => '拣货批次不是「分拣中状态」不支持更新',
            'code' => 400,
        ]);
    }

    /**
     * updateRobotSort - 批次不存在
     * @test
     * @group Unit/Controllers
     */
    public function testUpdateRobotSortBatchOutboundOrderNotFound()
    {
        $response = $this->adminSignIn()->patch(
            route('admin.batch-outbound-orders.update-robot-sort', [
                'id' => \random_int(1, 100)
            ])
        );

        $response->assertExactJson([
            'message' => '拣货批次不存在',
            'code' => 400,
        ]);
    }

    /**
     * updateRobotSort - 不是「机器人拣货」不支持更新
     * @test
     * @group Unit/Controllers
     */
    public function testUpdateRobotSortBatchOutboundOrderNotSortWithRobot()
    {
        $batchOutboundOrder = \factory(OutboundOrderPickingBatch::class)->create();
        $batchOutboundOrder->state = OutboundOrderPickingBatch::STATE_SORTING;
        $batchOutboundOrder->sort_with = OutboundOrderPickingBatch::SORT_WITH_MANUAL;
        $batchOutboundOrder->save();
        $response = $this->adminSignIn()->patch(
            route('admin.batch-outbound-orders.update-robot-sort', [
                'id' => $batchOutboundOrder->id
            ])
        );

        $response->assertExactJson([
            'message' => '拣货批次不是「机器人拣货」不支持更新',
            'code' => 400,
        ]);
    }

    /**
     * updateRobotSort - 作业不是 PROCESSING 状态
     * @test
     * @group Unit/Controllers
     */
    public function testUpdateRobotSortOrderJobNotProcessing()
    {
        $batchOutboundOrder = $this->sortWithRobot(true);
        $this->newRobotCallback($batchOutboundOrder, true, true);

        $batchOutboundOrder->refresh();
        $robotJobs = $batchOutboundOrder->robotOrderJobs()
            ->get(['id', 'job_priority', 'job_priority_group', 'single_unit'])
            ->toArray();

        $response = $this->adminSignIn()->patchJson(
            route('admin.batch-outbound-orders.update-robot-sort', [
                'id' => $batchOutboundOrder->id
            ]),
            [
                'robotJobs' => $robotJobs
            ]
        );

        $response->assertExactJson([
            'message' => '机器人作业-' . $robotJobs[0]['id'] . '-不是「处理中」状态不支持更新',
            'code' => 400,
        ]);
    }

    /**
     * updateRobotSort - robotJobs 参数不完整
     * @test
     * @group Unit/Controllers
     */
    public function testUpdateRobotSortRobotJobsNotComplete()
    {
        $batchOutboundOrder = \factory(OutboundOrderPickingBatch::class)->create();
        $batchOutboundOrder->state = OutboundOrderPickingBatch::STATE_SORTING;
        $batchOutboundOrder->sort_with = OutboundOrderPickingBatch::SORT_WITH_ROBOT;
        $batchOutboundOrder->save();

        $response = $this->adminSignIn()->patchJson(
            route('admin.batch-outbound-orders.update-robot-sort', [
                'id' => $batchOutboundOrder->id
            ]),
            [
                'robotJobs' => [
                    [
                        'id' => \random_int(0, 10)
                    ]
                ]
            ]
        );

        $response->assertExactJson([
            'message' => '机器人作业列表-参数不完整',
            'code' => 400,
        ]);
    }

    /**
     * updateRobotSort - robotJobs 作业不存在
     * @test
     * @group Unit/Controllers
     */
    public function testUpdateRobotSortRobotJobNotFound()
    {
        $batchOutboundOrder = \factory(OutboundOrderPickingBatch::class)->create();
        $batchOutboundOrder->state = OutboundOrderPickingBatch::STATE_SORTING;
        $batchOutboundOrder->sort_with = OutboundOrderPickingBatch::SORT_WITH_ROBOT;
        $batchOutboundOrder->save();

        $response = $this->adminSignIn()->patchJson(
            route('admin.batch-outbound-orders.update-robot-sort', [
                'id' => $batchOutboundOrder->id
            ]),
            [
                'robotJobs' => [
                    [
                        'id' => 10086,
                        'single_unit' => true,
                    ]
                ]
            ]
        );

        $response->assertExactJson([
            'message' => '机器人作业-10086-不存在',
            'code' => 400,
        ]);
    }

    /**
     * updateRobotSort - robotJobs 参数为空
     * @test
     * @group Unit/Controllers
     */
    public function testUpdateRobotSortRobotJobsEmpty()
    {
        $batchOutboundOrder = \factory(OutboundOrderPickingBatch::class)->create();
        $batchOutboundOrder->state = OutboundOrderPickingBatch::STATE_SORTING;
        $batchOutboundOrder->sort_with = OutboundOrderPickingBatch::SORT_WITH_ROBOT;
        $batchOutboundOrder->save();

        $response = $this->adminSignIn()->patchJson(
            route('admin.batch-outbound-orders.update-robot-sort', [
                'id' => $batchOutboundOrder->id
            ]),
            [
                'robotJobs' => []
            ]
        );

        $response->assertExactJson([
            'message' => '机器人作业列表 字段必须填写',
            'code' => 400,
        ]);
    }
}
