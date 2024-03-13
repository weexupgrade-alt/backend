<?php

namespace Tests\Unit\Controllers\Http\Controllers\Admin\BatchOutboundOrdersController;

use App\BatchOutboundOrder;
use App\Commodity;
use App\CommodityWarehouse;
use App\Models\Robot;
use App\Models\RobotOrderJob;
use App\Models\RobotOrderJobTask;
use App\Models\RobotTote;
use App\Models\RobotToteBin;
use App\Models\RobotUser;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\OrderItem;
use App\OutboundOrder;
use App\User;
use App\Warehouse;
use App\WarehouseCommoditiesArea;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Tests\FeatureTestCase;
use Database\Seeders\TestingSeeder;
use Illuminate\Contracts\Container\BindingResolutionException;
use Exception;
use Godruoyi\Snowflake\LaravelSequenceResolver;
use Godruoyi\Snowflake\Snowflake;
use InvalidArgumentException;
use Illuminate\Database\Eloquent\InvalidCastException;
use LogicException;
use Symfony\Component\HttpFoundation\Exception\BadRequestException;
use SebastianBergmann\RecursionContext\InvalidArgumentException as RecursionContextInvalidArgumentException;
use PHPUnit\Framework\ExpectationFailedException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Cache;
use PHPUnit\Util\Xml\Exception as XmlException;
use Psr\Container\NotFoundExceptionInterface;
use Psr\Container\ContainerExceptionInterface;
use Spatie\ArrayToXml\ArrayToXml;
use Tymon\JWTAuth\Facades\JWTAuth;

class RobotTestCase extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);

        $this->mock("robotService", function ($mock) {
            $mock->shouldReceive('orderJob')->withAnyArgs()->andReturn([
                'Code' => 200,
                'Message' => 'JobID 0887660517_KP1016 Successfully sent to Locus',
                'RequestId' => null,
            ]);
            $mock->shouldReceive('getAccessToken')->withAnyArgs()->andReturn([
                'Token' => 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.eyJ1bmlxdWVfbmFtZSI6IlVMSU5DTlhUSU9OIiwibmJmIjoxNTc4NTE0MjIwLCJleHAiOjE1Nzg1NDMwMjAsImlhdCI6MTU3ODUxNDIyMH0.BXJ9UKPybHoyKovsw-WcTiXKC_El9c2Kew8kFh2sMU0',
                'Expiry' => 480,
            ]);
        });
    }

    /**
     * 设置请求 headers
     * @return string[]
     * @throws BindingResolutionException
     * @throws NotFoundExceptionInterface
     * @throws ContainerExceptionInterface
     */
    public function setHeaders()
    {
        $robotUserId = 'locusServer-1';
        $token = JWTAuth::fromUser(new RobotUser($robotUserId));
        Cache::put("robot_access_token:$robotUserId", $token, \now()->addHours(8));

        return [
            'HTTP_Authorization' => 'Bearer ' . $token,
            'CONTENT_TYPE' => 'application/xml'
        ];
    }

    /**
     * 构造请求id
     * @return string
     * @throws BindingResolutionException
     * @throws NotFoundExceptionInterface
     * @throws ContainerExceptionInterface
     */
    public function getRequestId(): string
    {
        // 构造请求ID
        $snowflake = new Snowflake(config('snowflake.datacenter_id'), config('snowflake.worker_id'));
        $snowflake->setSequenceResolver(new LaravelSequenceResolver(Cache::store('redis')));
        return $snowflake->id();
    }

    /**
     * 模拟出库单
     * @param mixed $batchId
     * @param mixed $warehouseId
     * @param mixed $storageArea
     * @return \App\OutboundOrder
     * @throws BindingResolutionException
     * @throws Exception
     */
    public function factoryOrder($batchId, $warehouseId, $storageArea)
    {
        $user = \factory(User::class)->create();
        $order = factory(OutboundOrder::class)->create([
            'user_id' => $user->id,
            'batch_id' => $batchId,
            'warehouse_id' => $warehouseId,
        ]);
        $order->state = OutboundOrder::STATE_SORTING;
        $order->save();

        for ($i = 0; $i < 2; $i++) {
            $commodity = factory(Commodity::class)->create([
                'user_id' => $user->id,
            ]);

            $orderItem = factory(OrderItem::class)->create([
                'orderable_id' => $order->id,
                'orderable_type' => OutboundOrder::class,
                'commodity_id' => $commodity->id,
                'count' => 3,
            ]);
            $orderItem->lock_status = OrderItem::SKU_SUFFINCIENCY;
            $orderItem->save();

            $container = factory(WarehousesStorage::class)->create([
                'commodity_id' => $commodity->id,
                'storage_area' => $storageArea,
                'warehouse_id' => $order->warehouse->id,
            ]);
            for ($i = 0; $i < 3; $i++) {
                // mock 两个相同储位的下架方案
                if (0 == $i % 2) {
                    $this->factoryWarehouseStorage($commodity, $order, $storageArea, $container);
                    continue;
                }
                $this->factoryWarehouseStorage($commodity, $order, $storageArea);
            }
        }
        return $order;
    }

    /**
     * 模拟库存
     * @param mixed $commodity
     * @param mixed $order
     * @param mixed $storageArea
     * @param mixed $container 是否指定储位
     * @return void
     * @throws BindingResolutionException
     * @throws InvalidArgumentException
     * @throws InvalidCastException
     */
    public function factoryWarehouseStorage($commodity, $order, $storageArea, $container = null)
    {
        // 构造仓储货物
        if (null === $container) {
            $container = factory(WarehousesStorage::class)->create([
                'commodity_id' => $commodity->id,
                'storage_area' => $storageArea,
                'warehouse_id' => $order->warehouse->id,
            ]);
        }

        $batch = factory(WarehousesStorageCommodity::class)->create([
            'count' => 1,
            'mounted_count' => 1,
            'user_id' => $order->user->id,
            'commodity_id' => $commodity->id,
            'container_id' => $container->container_id,
            'warehouse_id' => $order->warehouse->id,
            'released_at' => null,
            'storage_area' => $storageArea,
        ]);
        $container->take_batch_id = $batch->id;
        $container->take_batch_time = $batch->put_on_at;
        $container->save();

        factory(CommodityWarehouse::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $order->warehouse->id,
            'sorting_count' => 0
        ]);

        factory(WarehouseCommoditiesArea::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $order->warehouse->id,
            'storage_area' => $storageArea,
        ]);

        $backlog = new WarehousesStorageCommoditiesBacklog([
            'source_id' => $order->id,
            'source' => WarehousesStorageCommoditiesBacklog::SOURCE_ORDER,
            'commodity_id' => $commodity->id,
            'warehouse_id' => $order->warehouse_id,
            'count' => 1,
            'container_id' => $container->container_id,
            'batch_id' => 1,
            'warehouses_storages_id' => $container->id,
            'is_location_last_storage' => false,
            'put_on_at' => now(),
            'serial_number' => 1,
        ]);
        $backlog->save();
    }

    /**
     * 机器人拣货
     * @param bool $isHold
     * @param string $sortArea
     * @param bool $hasDeletedOrder
     * @return BatchOutboundOrder
     * @throws BindingResolutionException
     * @throws Exception
     * @throws LogicException
     * @throws InvalidArgumentException
     * @throws InvalidCastException
     * @throws RecursionContextInvalidArgumentException
     * @throws ExpectationFailedException
     * @throws ModelNotFoundException
     */
    public function sortWithRobot(bool $isHold = false, string $sortArea = 'rack', bool $hasDeletedOrder = false)
    {
        $warehouseId = 1;
        /** @var BatchOutboundOrder $batchOutboundOrder */
        $batchOutboundOrder = \factory(BatchOutboundOrder::class)->create([
            'warehouse_id' => $warehouseId,
            'state' => BatchOutboundOrder::STATE_SORTING,
            'robot_completed' => false,
            'robot_job_created' => false,
            'batchable_type' => OutboundOrder::class,
        ]);
        $batchOutboundOrder->sort_with = BatchOutboundOrder::SORT_WITH_ROBOT;

        switch ($sortArea) {
            case BatchOutboundOrder::SORT_AREA_MIX:
                $batchOutboundOrder->sort_area = BatchOutboundOrder::SORT_AREA_MIX;
                for ($i = 0; $i < 10; $i++) {
                    // 流通区
                    if ($i % 2 == 0) {
                        $this->factoryOrder($batchOutboundOrder->id, $warehouseId, Warehouse::AREA_RACK);
                    // 密集区
                    } else {
                        $this->factoryOrder($batchOutboundOrder->id, $warehouseId, Warehouse::AREA_STACK);
                    }
                }
                break;
            case BatchOutboundOrder::SORT_AREA_RACK:
                $batchOutboundOrder->sort_area = BatchOutboundOrder::SORT_AREA_RACK;
                for ($i = 0; $i < 10; $i++) {
                    $outboundOrder = $this->factoryOrder($batchOutboundOrder->id, $warehouseId, Warehouse::AREA_RACK);
                    // mock 一个已删除的订单
                    if ($hasDeletedOrder && 0 == $i) {
                        $outboundOrder->delete();
                    }
                }
                break;
            case BatchOutboundOrder::SORT_AREA_STACK:
                $batchOutboundOrder->sort_area = BatchOutboundOrder::SORT_AREA_STACK;
                for ($i = 0; $i < 10; $i++) {
                    $this->factoryOrder($batchOutboundOrder->id, $warehouseId, Warehouse::AREA_STACK);
                }
                break;
            default:
                break;
        }
        $batchOutboundOrder->save();

        $response = $this->adminSignIn()->post(
            route('admin.batch-outbound-orders.sort-with-robot', [
                'id' => $batchOutboundOrder->id
            ]),
            [
                'isHold' => $isHold,
            ]
        );
        $response->assertOk();
        $batchOutboundOrder->refresh();
        $this->assertEquals(BatchOutboundOrder::SORT_WITH_ROBOT, $batchOutboundOrder->sort_with);
        $this->assertEquals(\true, $batchOutboundOrder->robot_job_created);

        foreach ($batchOutboundOrder->robotOrderJobs as $orderJob) {
            $this->assertGreaterThan(
                0,
                RobotOrderJobTask::query()->where('job_id', $orderJob->id)->count()
            );
            // 验证 task 中的任务数量
            foreach ($orderJob->tasks as $key => $task) {
                if (0 == $key % 2) {
                    $this->assertEquals(1, $task->task_qty);
                } else {
                    $this->assertEquals(2, $task->task_qty);
                }
            }
        }

        $totalJobsCount = $hasDeletedOrder ? 9 : 10;

        $this->assertEquals(
            $totalJobsCount,
            RobotOrderJob::query()
                ->where('batch_id', $batchOutboundOrder->id)
                ->where('state', RobotOrderJob::STATE_SENDING)
                ->count()
        );
        $this->assertNull(Cache::get('batch_create_robot_job_' . $batchOutboundOrder->id));

        return $batchOutboundOrder;
    }

    /**
     * 新建机器人作业回调
     * @param BatchOutboundOrder $batchOutboundOrder
     * @param bool $isHold 是暂停状态
     * @param bool $allAccept 是否全部 Accept，默认否
     * @return void
     * @throws BindingResolutionException
     * @throws NotFoundExceptionInterface
     * @throws ContainerExceptionInterface
     * @throws LogicException
     * @throws BadRequestException
     * @throws RecursionContextInvalidArgumentException
     * @throws ExpectationFailedException
     * @throws XmlException
     * @throws InvalidArgumentException
     * @throws ModelNotFoundException
     */
    public function newRobotCallback(BatchOutboundOrder $batchOutboundOrder, bool $isHold = false, bool $allAccept = false)
    {
        // 模拟回调
        /** @var RobotOrderJob $orderJob */
        foreach ($batchOutboundOrder->robotOrderJobs as $key => $orderJob) {
            $data = [
                'EventType' => '',
                'JobId' => $orderJob->id,
                'JobStatus' => 'COMPLETED',
                'JobDate' => \now()->format('Y-m-d\TH:i:s'),
                'RequestId' => $this->getRequestId(),
            ];
            $eventType = 'ACCEPT';
            $expectedState = $isHold ? RobotOrderJob::STATE_HOLD : RobotOrderJob::STATE_ACCEPT;

            if (!$allAccept && 0 == $key % 2) {
                $eventType = 'REJECT';
                $data['EventInfo'] = 'Job with this JobId already exists';
                $expectedState = RobotOrderJob::STATE_REJECT;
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
            if ('ACCEPT' == $eventType) {
                $this->assertEquals(
                    $orderJob->tasks()->count(),
                    $orderJob->tasks()
                        ->where('state', $isHold ? RobotOrderJobTask::STATE_HOLD : RobotOrderJobTask::STATE_CREATED)
                        ->count()
                );
            }
        }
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
     * @throws XmlException
     */
    public function toteInDuctSuccess(BatchOutboundOrder $batchOutboundOrder)
    {
        $batchOutboundOrder->refresh();
        /** @var RobotOrderJob $orderJob */
        foreach ($batchOutboundOrder->robotOrderJobs as $key => $orderJob) {
            $toteBin = \factory(RobotToteBin::class)->create();
            $robot = \factory(Robot::class)->create();
            $data = [
                'EventType' => 'TOTEINDUCT',
                'EventInfo' => '',
                'JobId' => $orderJob->id,
                'JobDate' => \now()->format('Y-m-d\TH:i:s'),
                'ToteId' => $toteBin->label_sn,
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
            $toteBin->refresh();
            $this->assertEquals(true, $toteBin->occupied);

            // 作业「机器人id」、「料箱id」、「料箱编号」是否更新成功
            $orderJob->refresh();
            $this->assertEquals(RobotOrderJob::STATE_PROCESSING, $orderJob->state);
            $this->assertEquals($toteBin->tote->id, $orderJob->tote_id);
            $this->assertEquals($toteBin->tote->tote_sn, $orderJob->tote_sn);
            $this->assertEquals($toteBin->id, $orderJob->bin_id);
            $this->assertEquals($toteBin->label_sn, $orderJob->label_sn);
            $this->assertEquals($robot->id, $orderJob->robot_id);
            $this->assertEquals('放置料箱', $orderJob->last_callback_event);
            $this->assertEquals($robot->robot_sn, $orderJob->robot_sn);
        }
    }
}
