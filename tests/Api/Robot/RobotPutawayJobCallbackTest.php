<?php

namespace Tests\Api\Robot;

use App\Commodity;
use App\InboundOrder;
use App\InboundOrderBox;
use App\InboundOrderBoxItem;
use App\InboundOrderStocktake;
use App\InboundOrderStocktakeItem;
use App\InventoryLog;
use App\Models\Robot;
use App\Models\RobotPutawayJob;
use App\Models\RobotPutawayJobTask;
use App\Models\RobotTote;
use App\Models\RobotToteBin;
use App\Models\RobotUser;
use App\Models\WarehouseStoragePutawayHoldLog;
use App\Models\WarehouseStorageRobotTask;
use App\OrderItem;
use App\OutboundOrder;
use App\Services\Business\Inventory\StorageManager\StorageManager;
use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBox;
use App\WarehouseStorageBoxCommodity;
use App\WarehouseStorageHistory;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Cache;
use Spatie\ArrayToXml\ArrayToXml;
use Tests\TestCase;
use Tests\Traits\SignIn;
use Tymon\JWTAuth\Facades\JWTAuth;

// @codingStandardsIgnoreStart
class RobotPutawayJobCallbackTest extends TestCase
{
    use DatabaseTransactions;
    use WithFaker;
    use SignIn;

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
        });
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
        $this->seed(TestingSeeder::class);
    }

    public function setHeaders()
    {
        $robotUserId = 'locusServer-1';
        $token = JWTAuth::fromUser(new RobotUser($robotUserId));
        Cache::put("robot_access_token:$robotUserId", $token, Carbon::now()->addHours(8));

        return [
            'HTTP_Authorization' => 'Bearer ' . $token,
            'CONTENT_TYPE' => 'application/xml'
        ];
    }

    /**
     * 测试机器人回调异常 - 作业不存在
     * @group Robots/PutawayJobs
     */
    public function testRobotPutawayJobAcceptFail()
    {
        $data = [
            'EventType' => 'ACCEPT',
            'JobId' => $this->faker->randomNumber(),
            'JobStatus' => 'COMPLETED',
            'JobDate' => Carbon::now()->format('Y-m-d\TH:i:s'),
            'RequestId' => $this->faker->uuid(),
        ];
        $xmlData = ArrayToXml::convert($data, 'PutawayJobResult');

        $this->call(
            'POST',
            route('api.robot.putawayJobResult'),
            [],
            [],
            [],
            $this->setHeaders(),
            $xmlData
        )->assertStatus(200);
    }

    /**
     * 测试机器人回调异常 - 类型错误
     * @group Robots/PutawayJobs
     */
    public function testRobotPutawayJobWithWrongTypeFail()
    {
        $data = [
            'EventType' => 'ACCEPT',
            'JobId' => $this->faker->randomNumber(),
            'JobStatus' => 'COMPLETED',
            'JobDate' => Carbon::now()->format('Y-m-d\TH:i:s'),
            'RequestId' => $this->faker->uuid(),
        ];
        $xmlData = ArrayToXml::convert($data, 'OrderJobResult');

        $this->call(
            'POST',
            route('api.robot.putawayJobResult'),
            [],
            [],
            [],
            $this->setHeaders(),
            $xmlData
        )->assertStatus(422)
            ->assertSee('RootElement not PutawayJobResult');
    }

    /**
     * 测试机器人回调接受上架作业成功
     * @group Robots/PutawayJobs
     */
    public function testRobotPutawayJobAcceptSuccess()
    {
        $task = factory(RobotPutawayJobTask::class)->create();
        $job = $task->job;
        $data = [
            'EventType' => 'ACCEPT',
            'JobId' => $job->id,
            'JobStatus' => 'COMPLETED',
            'JobDate' => Carbon::now()->format('Y-m-d\TH:i:s'),
            'RequestId' => $this->faker->uuid(),
        ];
        $xmlData = ArrayToXml::convert($data, 'PutawayJobResult');

        $this->call(
            'POST',
            route('api.robot.putawayJobResult'),
            [],
            [],
            [],
            $this->setHeaders(),
            $xmlData
        )->assertStatus(200);
        $this->assertEquals(RobotPutawayJob::STATE_ACCEPT, $job->refresh()->currentState());
        $this->assertEquals(RobotPutawayJobTask::STATE_ACCEPT, $task->refresh()->currentState());
    }

    /**
     * 测试机器人回调更新上架作业成功
     * @group Robots/PutawayJobs
     */
    public function testRobotPutawayJobUpdateCompleteSuccess()
    {
        $task = factory(RobotPutawayJobTask::class)->create();
        $job = $task->job;
        $data = [
            'EventType' => 'UPDATECOMPLETE',
            'JobId' => $job->id,
            'JobStatus' => 'COMPLETED',
            'JobDate' => Carbon::now()->format('Y-m-d\TH:i:s'),
            'RequestId' => $this->faker->uuid(),
        ];
        $xmlData = ArrayToXml::convert($data, 'PutawayJobResult');

        $this->call(
            'POST',
            route('api.robot.putawayJobResult'),
            [],
            [],
            [],
            $this->setHeaders(),
            $xmlData
        )->assertStatus(200);
        $this->assertEquals(RobotPutawayJob::STATE_ACCEPT, $job->refresh()->currentState());
        $this->assertEquals(RobotPutawayJobTask::STATE_ACCEPT, $task->refresh()->currentState());
    }

    /**
     * 测试机器人回调取消上架作业成功
     * @group Robots/PutawayJobs
     */
    public function testRobotPutawayJobCancelSuccess()
    {
        $container = factory(WarehouseStorage::class)->create([
            'warehouse_id' => 1,
            'storage_area' => Warehouse::AREA_RACK,
            'container_id' => mt_rand(79000, 89000),
        ]);

        factory(WarehouseStorageBox::class)->create([
            'container_id' => $container->id,
        ]);
        factory(WarehouseStorageHistory::class)->create([
            'user_id' => 80000,
            'type' => WarehouseStorage::TYPE_BOX,
            'source' => InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
            'container_id' => $container->id,
        ]);

        $stocktake = factory(InboundOrderStocktake::class)->create([
            'is_robot_job' => true,
        ]);
        factory(InboundOrderStocktakeItem::class)->create([
            'stocktake_id' => $stocktake->id,
            'put_item_count' => 0,
        ]);
        $robotTask = factory(WarehouseStorageRobotTask::class)->create();
        $job = factory(RobotPutawayJob::class)->create([
            'source_type' => RobotPutawayJob::SOURCE_TYPE_WAREHOUSE_ENTRY,
            'stocktake_id' => $stocktake->id,
            'warehouse_id' => $container->warehouse_id,
        ]);
        $task = factory(RobotPutawayJobTask::class)->create([
            'job_id' => $job->id,
            'orderable_id' => $robotTask->id,
            'orderable_type' => WarehouseStorageRobotTask::class,
            'container_id' => $container->container_id,
            'storage_area' => $container->storage_area
        ]);
        $job->state = RobotPutawayJob::STATE_CANCELING_FROM_PROCESSING;
        $job->save();
        $lock = WarehouseStoragePutawayHoldLog::create([
            'warehouse_id' => 1,
            'container_id' => $container->container_id,
            'storage_area' => $container->storage_area,
            'commodity_id' => $task->commodity_id,
            'source_type' => StorageManager::SOURCE_TYPE_ROBOT_PUTAWAY,
            'admin_id' => 1,
            'count' => 10,
            'held_at' => now(),
        ]);
        $data = [
            'EventType' => 'CANCELCOMPLETE',
            'JobId' => $job->id,
            'JobStatus' => 'COMPLETED',
            'JobDate' => Carbon::now()->format('Y-m-d\TH:i:s'),
            'RequestId' => $this->faker->uuid(),
        ];
        $xmlData = ArrayToXml::convert($data, 'PutawayJobResult');

        $this->call(
            'POST',
            route('api.robot.putawayJobResult'),
            [],
            [],
            [],
            $this->setHeaders(),
            $xmlData
        )->assertStatus(200);
        $this->assertEquals(RobotPutawayJob::STATE_CANCELED, $job->refresh()->currentState());
        $this->assertEquals(RobotPutawayJobTask::STATE_CANCELED, $task->refresh()->currentState());
        $this->assertEquals(WarehouseStorageRobotTask::STATUS_CANCELED, $robotTask->refresh()->currentState());
        $this->assertEquals(InboundOrderStocktake::STATUS_CANCELED, $stocktake->refresh()->currentState());
        $this->assertNotNull($lock->refresh()->released_at);
        $this->assertNull($container->refresh()->commodity_id);
    }

    /**
     * 测试机器人回调开始上架作业成功
     * @group Robots/PutawayJobs
     */
    public function testRobotPutawayJobPutInductSuccess()
    {
        $robotTask = factory(WarehouseStorageRobotTask::class)->create();
        $task = factory(RobotPutawayJobTask::class)->create([
            'orderable_id' => $robotTask->id,
            'orderable_type' => WarehouseStorageRobotTask::class
        ]);
        $job = $task->job;
        $job->jobUpdated('accept');
        $robotTask->status = WarehouseStorageRobotTask::STATUS_STOCKING;
        $robotTask->save();
        $data = [
            'EventType' => 'PUTINDUCT',
            'JobId' => $job->id,
            'JobStatus' => 'COMPLETED',
            'JobStation' => 'LOCUS',
            'JobRobot' => 'P3-1000',
            'JobDate' => Carbon::now()->format('Y-m-d\TH:i:s'),
            'RequestId' => $this->faker->uuid(),
        ];
        $xmlData = ArrayToXml::convert($data, 'PutawayJobResult');

        $this->call(
            'POST',
            route('api.robot.putawayJobResult'),
            [],
            [],
            [],
            $this->setHeaders(),
            $xmlData
        )->assertStatus(200);
        $this->assertEquals(RobotPutawayJob::STATE_PROCESSING, $job->refresh()->currentState());
        $this->assertEquals(RobotPutawayJobTask::STATE_PROCESSING, $task->refresh()->currentState());
        $this->assertEquals(WarehouseStorageRobotTask::STATUS_ON_SHELF, $robotTask->refresh()->currentState());
    }

    /**
     * 测试机器人回调开始上架作业失败 - 内部逻辑异常转为失败状态
     * @group Robots/PutawayJobs
     */
    public function testRobotPutawayJobPutInductFail()
    {
        $task = factory(RobotPutawayJobTask::class)->create();
        $job = $task->job;
        $data = [
            'EventType' => 'PUTINDUCT',
            'JobId' => $job->id,
            'JobStatus' => 'COMPLETED',
            'JobDate' => Carbon::now()->format('Y-m-d\TH:i:s'),
            'RequestId' => $this->faker->uuid(),
        ];
        $xmlData = ArrayToXml::convert($data, 'PutawayJobResult');

        $this->call(
            'POST',
            route('api.robot.putawayJobResult'),
            [],
            [],
            [],
            $this->setHeaders(),
            $xmlData
        );
        $this->assertEquals(RobotPutawayJob::STATE_FAILED, $job->refresh()->currentState());
        $this->assertEquals(RobotPutawayJobTask::STATE_FAILED, $task->refresh()->currentState());
    }

    /**
     * 测试机器人回调完成单个上架子任务成功 - 无异常信息
     * @group Robots/PutawayJobs
     */
    public function testRobotPutawayJobPutTaskSuccess()
    {
        $task = factory(RobotPutawayJobTask::class)->create([
            'task_qty' => $this->faker->numberBetween(1, 100)
        ]);
        $job = $task->job;
        // 标记任务已确认
        $job->jobUpdated('accept');
        // 标记任务执行中
        $job->jobUpdated('process');
        $data = [
            'EventType' => 'PUT',
            'JobId' => $job->id,
            'JobStatus' => 'COMPLETED',
            'JobDate' => Carbon::now()->format('Y-m-d\TH:i:s'),
            'JobTasks' => [
                'PutawayJobResultTask' => [
                    [
                        'JobTaskId' => $task->id,
                        'TaskType' => $task->task_type,
                        'ExecQty' => $task->task_qty,
                        'ExecUser' => $this->faker->word(),
                        'ExecDate' => Carbon::now()->format('Y-m-d\TH:i:s'),
                        'ExecRobot' => $this->faker->word(),
                    ]
                ]
            ]
        ];
        $xmlData = ArrayToXml::convert($data, 'PutawayJobResult');

        $this->call(
            'POST',
            route('api.robot.putawayJobResult'),
            [],
            [],
            [],
            $this->setHeaders(),
            $xmlData
        )->assertStatus(200);
        $this->assertEquals(RobotPutawayJob::STATE_PROCESSING, $job->refresh()->currentState());
        $this->assertEquals(RobotPutawayJobTask::STATE_COMPLETED, $task->refresh()->currentState());
    }

    /**
     * 测试机器人回调完成单个上架子任务成功 - 任务数量与实际数量不一致(会推送飞书)
     * @group Robots/PutawayJobs
     */
    public function testRobotPutawayJobPutTaskWithDifferentQtySuccess()
    {
        $task = factory(RobotPutawayJobTask::class)->create([
            'task_qty' => $this->faker->numberBetween(1, 100)
        ]);
        $job = $task->job;
        // 标记任务已确认
        $job->jobUpdated('accept');
        // 标记任务执行中
        $job->jobUpdated('process');
        $data = [
            'EventType' => 'PUT',
            'JobId' => $job->id,
            'JobStatus' => 'COMPLETED',
            'JobDate' => Carbon::now()->format('Y-m-d\TH:i:s'),
            'JobTasks' => [
                'PutawayJobResultTask' => [
                    [
                        'JobTaskId' => $task->id,
                        'TaskType' => $task->task_type,
                        'ExecQty' => $task->task_qty + 1,
                        'ExecUser' => $this->faker->word(),
                        'ExecDate' => Carbon::now()->format('Y-m-d\TH:i:s'),
                        'ExecRobot' => $this->faker->word(),
                        "ExceptionCode" => "SHORT",
                        "ExceptionReason" => "BLOCKED",
                    ],
                ]
            ]
        ];
        $xmlData = ArrayToXml::convert($data, 'PutawayJobResult');

        $this->call(
            'POST',
            route('api.robot.putawayJobResult'),
            [],
            [],
            [],
            $this->setHeaders(),
            $xmlData
        )->assertStatus(200);
        $this->assertEquals(RobotPutawayJob::STATE_PROCESSING, $job->refresh()->currentState());
        $this->assertEquals(RobotPutawayJobTask::STATE_COMPLETED, $task->refresh()->currentState());
    }

    /**
     * 测试机器人回调完成单个上架子任务失败 - 任务数量为零
     * @group Robots/PutawayJobs
     */
    public function testRobotPutawayJobPutTaskWithZeroQtyFail()
    {
        $task = factory(RobotPutawayJobTask::class)->create([
            'task_qty' => $this->faker->numberBetween(1, 100)
        ]);
        $job = $task->job;
        // 标记任务已确认
        $job->jobUpdated('accept');
        // 标记任务执行中
        $job->jobUpdated('process');
        $data = [
            'EventType' => 'PUT',
            'JobId' => $job->id,
            'JobStatus' => 'COMPLETED',
            'JobDate' => Carbon::now()->format('Y-m-d\TH:i:s'),
            'RequestId' => $this->faker->uuid(),
            'JobTasks' => [
                'PutawayJobResultTask' => [
                    [
                        'JobTaskId' => $task->id,
                        'TaskType' => $task->task_type,
                        'ExecQty' => 0,
                        'ExecUser' => $this->faker->word(),
                        'ExecDate' => Carbon::now()->format('Y-m-d\TH:i:s'),
                        'ExecRobot' => $this->faker->word(),
                        "ExceptionCode" => "SHORT",
                        "ExceptionReason" => "BLOCKED",
                    ]
                ]
            ]
        ];
        $xmlData = ArrayToXml::convert($data, 'PutawayJobResult');

        $this->call(
            'POST',
            route('api.robot.putawayJobResult'),
            [],
            [],
            [],
            $this->setHeaders(),
            $xmlData
        )->assertStatus(200);
        $this->assertEquals(RobotPutawayJob::STATE_PROCESSING, $job->refresh()->currentState());
        $this->assertEquals(RobotPutawayJobTask::STATE_FAILED, $task->refresh()->currentState());
    }

    /**
     * 测试机器人回调拒绝更新上架作业成功
     * @group Robots/PutawayJobs
     */
    public function testRobotPutawayJobUpdateRejectSuccess()
    {
        $job = factory(RobotPutawayJob::class)->create();
        $data = [
            'EventType' => 'UPDATEREJECT',
            'JobId' => $job->id,
            'JobStatus' => 'COMPLETED',
            'JobDate' => Carbon::now()->format('Y-m-d\TH:i:s'),
            'RequestId' => $this->faker->uuid(),
            'EventInfo' => $this->faker->word(),
        ];
        $xmlData = ArrayToXml::convert($data, 'PutawayJobResult');

        $this->call(
            'POST',
            route('api.robot.putawayJobResult'),
            [],
            [],
            [],
            $this->setHeaders(),
            $xmlData
        )->assertStatus(200);
        $this->assertEquals($data['EventInfo'], $job->refresh()->event_info);
    }

    /**
     * 测试机器人回调拒绝取消上架作业成功
     * @group Robots/PutawayJobs
     */
    public function testRobotPutawayJobRejectCancelFromAcceptSuccess()
    {
        $job = factory(RobotPutawayJob::class)->create();
        $job->state = RobotPutawayJob::STATE_CANCELING_FROM_ACCEPT;
        $job->save();
        $data = [
            'EventType' => 'CANCELREJECT',
            'JobId' => $job->id,
            'JobStatus' => 'COMPLETED',
            'JobDate' => Carbon::now()->format('Y-m-d\TH:i:s'),
            'RequestId' => $this->faker->uuid(),
            'EventInfo' => $this->faker->word(),
        ];
        $xmlData = ArrayToXml::convert($data, 'PutawayJobResult');

        $this->call(
            'POST',
            route('api.robot.putawayJobResult'),
            [],
            [],
            [],
            $this->setHeaders(),
            $xmlData
        )->assertStatus(200);
        $this->assertEquals($data['EventInfo'], $job->refresh()->event_info);
        $this->assertEquals(RobotPutawayJob::STATE_ACCEPT, $job->refresh()->currentState());
    }

    /**
     * 测试机器人回调拒绝取消上架作业成功
     * @group Robots/PutawayJobs
     */
    public function testRobotPutawayJobRejectCancelFromProcessSuccess()
    {
        $order = factory(InboundOrder::class)->create();
        $task = factory(RobotPutawayJobTask::class)->create([
            'orderable_id' => $order->id,
            'orderable_type' => InboundOrder::class
        ]);
        $job = $task->job;
        $job->state = RobotPutawayJob::STATE_CANCELING_FROM_PROCESSING;
        $job->save();
        $data = [
            'EventType' => 'CANCELREJECT',
            'JobId' => $job->id,
            'JobStatus' => 'COMPLETED',
            'JobDate' => Carbon::now()->format('Y-m-d\TH:i:s'),
            'RequestId' => $this->faker->uuid(),
            'EventInfo' => $this->faker->word(),
        ];
        $xmlData = ArrayToXml::convert($data, 'PutawayJobResult');

        $this->call(
            'POST',
            route('api.robot.putawayJobResult'),
            [],
            [],
            [],
            $this->setHeaders(),
            $xmlData
        )->assertStatus(200);
        $this->assertEquals($data['EventInfo'], $job->refresh()->event_info);
        $this->assertEquals(RobotPutawayJob::STATE_PROCESSING, $job->refresh()->currentState());
    }

    /**
     * 测试机器人回调上架作业转移机器人成功
     * @group Robots/PutawayJobs
     */
    public function testRobotPutawayJobPutMoveSuccess()
    {
        $job = factory(RobotPutawayJob::class)->create();
        $robot = factory(Robot::class)->create();
        $data = [
            'EventType' => 'PUTMOVE',
            'JobId' => $job->id,
            'JobStatus' => 'COMPLETED',
            'JobDate' => Carbon::now()->format('Y-m-d\TH:i:s'),
            'RequestId' => $this->faker->uuid(),
            'JobRobot' => $robot->robot_sn,
        ];
        $xmlData = ArrayToXml::convert($data, 'PutawayJobResult');

        $this->call(
            'POST',
            route('api.robot.putawayJobResult'),
            [],
            [],
            [],
            $this->setHeaders(),
            $xmlData
        )->assertStatus(200);
        $this->assertEquals($robot->id, $job->refresh()->robot_id);
        $this->assertEquals($robot->robot_sn, $job->refresh()->job_robot);
    }

    /**
     * 测试机器人回调拒绝上架作业成功
     * @group Robots/PutawayJobs
     */
    public function testRobotPutawayJobRejectSuccess()
    {
        $stocktake = factory(InboundOrderStocktake::class)->create([
            'is_robot_job' => true,
        ]);
        factory(InboundOrderStocktakeItem::class)->create([
            'stocktake_id' => $stocktake->id,
            'put_item_count' => 0,
        ]);
        $robotTask = factory(WarehouseStorageRobotTask::class)->create();
        $job = factory(RobotPutawayJob::class)->create([
            'source_type' => RobotPutawayJob::SOURCE_TYPE_WAREHOUSE_ENTRY,
            'stocktake_id' => $stocktake->id
        ]);
        $task = factory(RobotPutawayJobTask::class)->create([
            'job_id' => $job->id,
            'orderable_id' => $robotTask->id,
            'orderable_type' => WarehouseStorageRobotTask::class
        ]);
        $data = [
            'EventType' => 'REJECT',
            'JobId' => $job->id,
            'JobStatus' => 'COMPLETED',
            'JobDate' => Carbon::now()->format('Y-m-d\TH:i:s'),
            'RequestId' => $this->faker->uuid(),
            'EventInfo' => $this->faker->word(),
        ];
        $xmlData = ArrayToXml::convert($data, 'PutawayJobResult');

        $this->call(
            'POST',
            route('api.robot.putawayJobResult'),
            [],
            [],
            [],
            $this->setHeaders(),
            $xmlData
        )->assertStatus(200);
        $this->assertEquals($data['EventInfo'], $job->refresh()->event_info);
        $this->assertEquals(RobotPutawayJob::STATE_REJECT, $job->refresh()->currentState());
        $this->assertEquals(RobotPutawayJobTask::STATE_REJECT, $task->refresh()->currentState());
        $this->assertEquals(WarehouseStorageRobotTask::STATUS_REJECTED, $robotTask->refresh()->currentState());
        $this->assertEquals(InboundOrderStocktake::STATUS_REJECTED, $stocktake->refresh()->currentState());
    }

    /**
     * 测试机器人回调完成头程上架作业成功
     * @group Robots/PutawayJobs
     */
    public function testRobotWarehouseEntryPutawayJobCompleteSuccess()
    {
        $userId = 80000;
        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId
        ]);
        $entry = factory(InboundOrder::class)->create([
            'user_id' => $userId,
            'warehouse_id' => 1,
            'container_standard' => '20GP',
        ]);
        $entryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
        ]);
        $entryBoxItem = factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $entryBox->id,
            'count' => 10,
        ]);
        $stocktake = factory(InboundOrderStocktake::class)->create([
            'is_robot_job' => true,
            'source_id' => $entry->id,
            'user_id' => $userId,
        ]);
        $stocktakeItem = factory(InboundOrderStocktakeItem::class)->create([
            'stocktake_id' => $stocktake->id,
            'commodity_id' => $commodity->id,
            'warehouse_id' => $entry->warehouse_id,
            'count' => 5,
            'unqualified_count' => 0,
            'entry_max_count' => $entryBoxItem->count,
            'put_item_count' => 0,
        ]);
        $stocktakeItem2 = factory(InboundOrderStocktakeItem::class)->create([
            'stocktake_id' => $stocktake->id,
            'commodity_id' => $commodity->id,
            'warehouse_id' => $entry->warehouse_id,
            'count' => 5,
            'unqualified_count' => 0,
            'entry_max_count' => $entryBoxItem->count,
            'put_item_count' => 0,
        ]);

        // 构建储位信息
        $storage = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $entry->warehouse_id,
            'storage_area' => Warehouse::AREA_RACK,
            'release_at' => null,
            'container_id' => 1000,
        ]);
        $box = factory(WarehouseStorageBox::class)->create([
            'container_id' => $storage->id,
        ]);
        factory(WarehouseStorageHistory::class)->create([
            'user_id' => $commodity->user_id,
            'type' => WarehouseStorage::TYPE_BOX,
            'source' => InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
            'container_id' => $storage->id,
        ]);
        $storageCommodity = factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 10,
            'mounted_count' => 10,
            'user_id' => $commodity->user_id,
            'commodity_id' => $commodity->id,
            'container_id' => $storage->container_id,
            'warehouse_id' => $storage->warehouse_id,
            'storage_area' => $storage->storage_area,
            'released_at' => null,
            'box_id' => $box->id,
        ]);
        // 构建料箱
        $bin = factory(RobotToteBin::class)->create([
            'warehouse_id' => $entry->warehouse_id,
        ]);
        // 构建机器人上架任务
        $job = factory(RobotPutawayJob::class)->create([
            'tote_id' => $bin->tote->id,
            'warehouse_id' => $entry->warehouse_id,
            'stocktake_id' => $stocktake->id,
        ]);
        // 相同商品，通过两个子任务上架
        $task = factory(RobotPutawayJobTask::class)->create([
            'job_id' => $job->id,
            'commodity_id' => $commodity->id,
            'stocktake_item_id' => $stocktakeItem->id,
            'warehouse_id' => $entry->warehouse_id,
            'container_id' => $storage->container_id,
            'storage_area' => $storage->storage_area,
            'user_id' => $userId,
            'orderable_id' => $entry->id,
            'orderable_type' => InboundOrder::class,
            'order_sn' => $entry->entryId,
            'exec_qty' => $stocktakeItem->count,
        ]);
        $task2 = factory(RobotPutawayJobTask::class)->create([
            'job_id' => $job->id,
            'commodity_id' => $commodity->id,
            'stocktake_item_id' => $stocktakeItem2->id,
            'warehouse_id' => $entry->warehouse_id,
            'container_id' => $storage->container_id,
            'storage_area' => $storage->storage_area,
            'user_id' => $userId,
            'orderable_id' => $entry->id,
            'orderable_type' => InboundOrder::class,
            'order_sn' => $entry->entryId,
            'exec_qty' => $stocktakeItem2->count,
        ]);

        // 可重复上架，但不扣费
        $entry->state = InboundOrder::STATE_ON_SHELVES;
        $entry->save();
        // Stocktake 待上架状态
        $stocktake->status = InboundOrderStocktake::STATUS_WAIT_PUT;
        $stocktake->save();
        // Job 和 Task 处理中状态
        $job->state = RobotPutawayJob::STATE_PROCESSING;
        $job->save();
        $task->state = RobotPutawayJobTask::STATE_COMPLETED;
        $task->save();
        $task2->state = RobotPutawayJobTask::STATE_COMPLETED;
        $task2->save();
        // 占用料箱
        RobotTote::occupy($job->tote->id, $entry->warehouse_id);
        // 上架前已有数量
        $this->assertEquals($storageCommodity->count, $commodity->totalCountByWarehouse($entry->warehouse_id));
        $this->assertEquals(true, $job->tote->refresh()->occupied);
        // 上架完成后
        $data = [
            'EventType' => 'PUTCOMPLETE',
            'JobId' => $job->id,
            'JobStatus' => 'COMPLETED',
            'JobDate' => Carbon::now()->format('Y-m-d\TH:i:s'),
            'RequestId' => $this->faker->uuid(),
        ];
        $xmlData = ArrayToXml::convert($data, 'PutawayJobResult');

        $this->call(
            'POST',
            route('api.robot.putawayJobResult'),
            [],
            [],
            [],
            $this->setHeaders(),
            $xmlData
        )->assertStatus(200);

        $this->assertEquals(RobotPutawayJob::STATE_COMPLETED, $job->refresh()->currentState());
        $this->assertEquals(RobotPutawayJobTask::STATE_COMPLETED, $task->refresh()->currentState());
        $this->assertEquals(InboundOrderStocktake::STATUS_FINISHED, $stocktake->refresh()->currentState());
        $this->assertEquals(false, $job->tote->refresh()->occupied);
        // 上架后总数量
        $exepctCount = $storageCommodity->count + $entryBoxItem->count;
        $this->assertEquals($exepctCount, $commodity->totalCountByWarehouse($entry->warehouse_id));
    }

    /**
     * 测试机器人回调完成头程上架作业失败，转为上架失败
     * @group Robots/PutawayJobs
     */
    public function testRobotWarehouseEntryPutawayJobCompleteFailUncharged()
    {
        $userId = 80000;
        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId
        ]);
        $entry = factory(InboundOrder::class)->create([
            'user_id' => $userId,
            'warehouse_id' => 1,
            'container_standard' => '20GP',
        ]);
        $entryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
        ]);
        // 上架数量超过最大数量
        $entryBoxItem = factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $commodity->id,
            'box_id' => $entryBox->id,
            'count' => 1000,
        ]);
        $stocktake = factory(InboundOrderStocktake::class)->create([
            'is_robot_job' => true,
            'source_id' => $entry->id,
            'user_id' => $userId,
        ]);
        factory(InboundOrderStocktakeItem::class)->create([
            'stocktake_id' => $stocktake->id,
            'commodity_id' => $commodity->id,
            'warehouse_id' => $entry->warehouse_id,
            'count' => $entryBoxItem->count,
            'unqualified_count' => 0,
            'put_item_count' => $entryBoxItem->count,
            'entry_max_count' => $entryBoxItem->count,
        ]);

        // 构建储位信息
        $storage = factory(WarehouseStorage::class)->create([
            'commodity_id' => $commodity->id,
            'warehouse_id' => $entry->warehouse_id,
            'storage_area' => Warehouse::AREA_RACK,
            'release_at' => null,
        ]);
        $box = factory(WarehouseStorageBox::class)->create([
            'container_id' => $storage->id,
        ]);
        $storageCommodity = factory(WarehouseStorageBoxCommodity::class)->create([
            'count' => 10,
            'mounted_count' => 10,
            'user_id' => $commodity->user_id,
            'commodity_id' => $commodity->id,
            'container_id' => $storage->container_id,
            'warehouse_id' => $storage->warehouse_id,
            'storage_area' => $storage->storage_area,
            'released_at' => null,
            'box_id' => $box->id,
        ]);
        // 构建料箱
        $bin = factory(RobotToteBin::class)->create([
            'warehouse_id' => $entry->warehouse_id,
        ]);
        // 构建机器人上架任务
        $job = factory(RobotPutawayJob::class)->create([
            'tote_id' => $bin->tote->id,
            'warehouse_id' => $entry->warehouse_id,
            'stocktake_id' => $stocktake->id,
        ]);
        $task = factory(RobotPutawayJobTask::class)->create([
            'job_id' => $job->id,
            'commodity_id' => $commodity->id,
            'warehouse_id' => $entry->warehouse_id,
            'container_id' => $storage->container_id,
            'storage_area' => $storage->storage_area,
            'user_id' => $userId,
            'orderable_id' => $entry->id,
            'orderable_type' => InboundOrder::class,
            'order_sn' => $entry->entryId,
            'exec_qty' => $entryBoxItem->count,
        ]);

        // Job 和 Task 处理中状态
        $job->state = RobotPutawayJob::STATE_PROCESSING;
        $job->save();
        $task->state = RobotPutawayJobTask::STATE_COMPLETED;
        $task->save();
        $this->assertEmpty($job->refresh()->error_message);

        // 上架完成后
        $data = [
            'EventType' => 'PUTCOMPLETE',
            'JobId' => $job->id,
            'JobStatus' => 'COMPLETED',
            'JobDate' => Carbon::now()->format('Y-m-d\TH:i:s'),
            'RequestId' => $this->faker->uuid(),
        ];
        $xmlData = ArrayToXml::convert($data, 'PutawayJobResult');

        $this->call(
            'POST',
            route('api.robot.putawayJobResult'),
            [],
            [],
            [],
            $this->setHeaders(),
            $xmlData
        );

        // 上架失败，转为上架失败状态
        $this->assertEquals(RobotPutawayJob::STATE_SYSTEM_PUTAWAY_FAILED, $job->refresh()->currentState());
        $this->assertNotEmpty($job->refresh()->error_message);
    }

    /**
     * 测试机器人回调完成补货上架作业成功
     * @group Robots/PutawayJobs
     * @deprecated 补货任务已下线
     */
//    public function testRobotTransferPutawayJobCompleteSuccess()
//    {
//        $userId = 80000;
//        $commodity = factory(Commodity::class)->create([
//            'user_id' => $userId
//        ]);
//        $order = factory(OutboundOrder::class)->create([
//            'user_id' => $commodity->user_id,
//            'warehouse_id' => 1
//        ]);
//        $orderItem = factory(OrderItem::class)->create([
//            'orderable_id' => $order->id,
//            'commodity_id' => $commodity->id,
//            'count' => 10
//        ]);
//        // 构建储位信息
//        // 流通区储位 只剩 1 个
//        $storage = factory(WarehouseStorage::class)->create([
//            'commodity_id' => $commodity->id,
//            'warehouse_id' => 1,
//            'storage_area' => Warehouse::AREA_RACK,
//            'release_at' => null,
//        ]);
//        $box = factory(WarehouseStorageBox::class)->create([
//            'container_id' => $storage->id,
//        ]);
//        factory(WarehouseStorageHistory::class)->create([
//            'user_id' => 80000,
//            'type' => WarehouseStorage::TYPE_BOX,
//            'source' => InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
//            'container_id' => $storage->id,
//        ]);
//        $storageBatch = factory(WarehouseStorageBoxCommodity::class)->create([
//            'count' => 1,
//            'mounted_count' => 1,
//            'user_id' => $commodity->user_id,
//            'commodity_id' => $commodity->id,
//            'container_id' => $storage->container_id,
//            'warehouse_id' => $storage->warehouse_id,
//            'storage_area' => $storage->storage_area,
//            'released_at' => null,
//            'box_id' => $box->id,
//        ]);
//        $storage->take_batch_id = $storageBatch->id;
//        $storage->take_batch_time = $storageBatch->put_on_at;
//        $storage->save();
//        // 密集区储位
//        $stack = factory(WarehouseStorage::class)->create([
//            'commodity_id' => $commodity->id,
//            'warehouse_id' => 1,
//            'storage_area' => Warehouse::AREA_STACK,
//            'release_at' => null,
//        ]);
//        $box = factory(WarehouseStorageBox::class)->create([
//            'container_id' => $stack->id,
//        ]);
//        factory(WarehouseStorageHistory::class)->create([
//            'user_id' => 80000,
//            'type' => WarehouseStorage::TYPE_BOX,
//            'source' => InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
//            'container_id' => $stack->id,
//        ]);
//        $stackBatch = factory(WarehouseStorageBoxCommodity::class)->create([
//            'count' => 100,
//            'mounted_count' => 100,
//            'user_id' => $commodity->user_id,
//            'commodity_id' => $commodity->id,
//            'container_id' => $stack->container_id,
//            'warehouse_id' => $stack->warehouse_id,
//            'storage_area' => $stack->storage_area,
//            'put_on_at' => Carbon::now(),
//            'released_at' => null,
//            'box_id' => $box->id,
//        ]);
//        $stack->take_batch_id = $stackBatch->id;
//        $stack->take_batch_time = $stackBatch->put_on_at;
//        $stack->save();
//        // 补货任务，需要补 9 个
//        $robotTask = factory(WarehouseStorageRobotTask::class)->create([
//            'source_type' => WarehouseStorageRobotTask::SOURCE_ROBOT_OUTBOUND_RACK_COMMODITIES_TRANSFER,
//            'source_id' => $order->id,
//            'commodity_id' => $commodity->id,
//            'count' => 9,
//            'user_id' => $commodity->user_id
//        ]);
//        $stocktake = factory(InboundOrderStocktake::class)->create([
//            'is_robot_job' => true,
//            'source_id' => $robotTask->id,
//            'user_id' => $userId,
//            'source' => InboundOrderStocktake::SOURCE_TYPE_ROBOTTRANSFER
//        ]);
//        factory(InboundOrderStocktakeItem::class)->create([
//            'stocktake_id' => $stocktake->id,
//            'commodity_id' => $commodity->id,
//            'warehouse_id' => $order->warehouse_id,
//            'count' => $robotTask->count,
//            'unqualified_count' => 0,
//            'put_item_count' => $robotTask->count,
//            'entry_max_count' => $robotTask->count,
//        ]);
//        // 构建机器人上架任务
//        $bin = factory(RobotToteBin::class)->create([
//            'warehouse_id' => $order->warehouse_id,
//        ]);
//        $job = factory(RobotPutawayJob::class)->create([
//            'tote_id' => $bin->tote->id,
//            'warehouse_id' => $order->warehouse_id,
//            'stocktake_id' => $stocktake->id,
//            'source_type' => RobotPutawayJob::SOURCE_TYPE_TRANSFER
//        ]);
//        $task = factory(RobotPutawayJobTask::class)->create([
//            'job_id' => $job->id,
//            'commodity_id' => $commodity->id,
//            'warehouse_id' => $order->warehouse_id,
//            'container_id' => $storage->container_id,
//            'storage_area' => $storage->storage_area,
//            'user_id' => $userId,
//            'orderable_id' => $robotTask->id,
//            'orderable_type' => WarehouseStorageRobotTask::class,
//            'order_sn' => $order->orderId,
//            'exec_qty' => $robotTask->count,
//        ]);
//
//        // Stocktake 待上架状态
//        $stocktake->status = InboundOrderStocktake::STATUS_WAIT_PUT;
//        $stocktake->save();
//        // 生成下架方案(backlogs)
//        $robotTask->startGenerateBackLog();
//        // robotTask 上架状态
//        $robotTask->status = WarehouseStorageRobotTask::STATUS_ON_SHELF;
//        $robotTask->save();
//        // Job 和 Task 处理中状态
//        $job->state = RobotPutawayJob::STATE_PROCESSING;
//        $job->save();
//        $task->state = RobotPutawayJobTask::STATE_COMPLETED;
//        $task->save();
//        // 占用料箱
//        RobotTote::occupy($job->tote->id, $order->warehouse_id);
//        $this->assertEquals(true, $job->tote->refresh()->occupied);
//        // 上架完成后
//
//        $data = [
//            'EventType' => 'PUTCOMPLETE',
//            'JobId' => $job->id,
//            'JobStatus' => 'COMPLETED',
//            'JobDate' => Carbon::now()->format('Y-m-d\TH:i:s'),
//            'RequestId' => $this->faker->uuid(),
//        ];
//        $xmlData = ArrayToXml::convert($data, 'PutawayJobResult');
//
//        $this->call(
//            'POST',
//            route('api.robot.putawayJobResult'),
//            [],
//            [],
//            [],
//            $this->setHeaders(),
//            $xmlData
//        )->assertStatus(200);
//
//        // 上架后数量会推送库存修改的后台任务,此处无法校验上架后数量
//        $this->assertEquals(RobotPutawayJob::STATE_COMPLETED, $job->refresh()->currentState());
//        $this->assertEquals(RobotPutawayJobTask::STATE_COMPLETED, $task->refresh()->currentState());
//        $this->assertEquals(InboundOrderStocktake::STATUS_FINISHED, $stocktake->refresh()->currentState());
//        $this->assertEquals(WarehouseStorageRobotTask::STATUS_FINISHED, $robotTask->refresh()->currentState());
//        $this->assertEquals(false, $job->tote->refresh()->occupied);
//    }

    /**
     * 测试机器人回调完成大宗非转运头程上架作业成功
     * @group Robots/PutawayJobs
     */
    public function testRobotBulkWarehouseEntryNonTransferPutawayJobCompleteSuccess()
    {
        $userId = 80000;
        $bulkCommodity = factory(Commodity::class)->create([
            'user_id' => $userId
        ]);
        $entry = factory(InboundOrder::class)->create([
            'user_id' => $userId,
            'warehouse_id' => 1,
        ]);
        $entryBox = factory(InboundOrderBox::class)->create([
            'entry_id' => $entry->id,
        ]);
        $entryBoxItem = factory(InboundOrderBoxItem::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $entryBox->id,
            'count' => 10,
            'unqualified_count' => 0
        ]);
        $stocktake = factory(InboundOrderStocktake::class)->create([
            'is_robot_job' => true,
            'source_id' => $entry->id,
            'user_id' => $userId,
            'source' => InboundOrderStocktake::SOURCE_TYPE_BULK_ENTRIES_NON_TRANSPORT
        ]);
        $stocktakeItem = factory(InboundOrderStocktakeItem::class)->create([
            'stocktake_id' => $stocktake->id,
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => $entry->warehouse_id,
            'count' => 5,
            'unqualified_count' => 0,
            'entry_max_count' => $entryBoxItem->count,
            'put_item_count' => 0,
        ]);
        $stocktakeItem2 = factory(InboundOrderStocktakeItem::class)->create([
            'stocktake_id' => $stocktake->id,
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => $entry->warehouse_id,
            'count' => 5,
            'unqualified_count' => 0,
            'entry_max_count' => $entryBoxItem->count,
            'put_item_count' => 0,
        ]);

        // 构建储位信息
        $storage = factory(WarehouseStorage::class)->create([
            'is_transport' => false,
            'commodity_id' => $bulkCommodity->id,
            'warehouse_id' => $entry->warehouse_id,
            'storage_area' => Warehouse::AREA_RACK,
            'maxcount' => 100,
            'release_at' => null,
        ]);
        $bulkBox = factory(WarehouseStorageBox::class)->create([
            'container_id' => $storage->id,
        ]);
        factory(WarehouseStorageBoxCommodity::class)->create([
            'commodity_id' => $bulkCommodity->id,
            'box_id' => $bulkBox->id,
            'warehouse_id' => $storage->warehouse_id,
            'storage_area' => $storage->storage_area,
            'container_id' => $storage->container_id,
            'mounted_count' => 10,
        ]);
        // 构建料箱
        $bin = factory(RobotToteBin::class)->create([
            'warehouse_id' => $entry->warehouse_id,
        ]);
        // 构建机器人上架任务
        $job = factory(RobotPutawayJob::class)->create([
            'tote_id' => $bin->tote->id,
            'warehouse_id' => $entry->warehouse_id,
            'stocktake_id' => $stocktake->id,
            'source_type' => RobotPutawayJob::SOURCE_TYPE_BULK_ENTRIES_NON_TRANSPORT
        ]);
        // 相同商品，通过两个子任务上架
        $task = factory(RobotPutawayJobTask::class)->create([
            'job_id' => $job->id,
            'commodity_id' => $bulkCommodity->id,
            'stocktake_item_id' => $stocktakeItem->id,
            'warehouse_id' => $entry->warehouse_id,
            'container_id' => $storage->container_id,
            'storage_area' => $storage->storage_area,
            'user_id' => $userId,
            'orderable_id' => $entry->id,
            'orderable_type' => InboundOrder::class,
            'order_sn' => $entry->entryId,
            'exec_qty' => $stocktakeItem->count,
        ]);
        $task2 = factory(RobotPutawayJobTask::class)->create([
            'job_id' => $job->id,
            'commodity_id' => $bulkCommodity->id,
            'stocktake_item_id' => $stocktakeItem2->id,
            'warehouse_id' => $entry->warehouse_id,
            'container_id' => $storage->container_id,
            'storage_area' => $storage->storage_area,
            'user_id' => $userId,
            'orderable_id' => $entry->id,
            'orderable_type' => InboundOrder::class,
            'order_sn' => $entry->entryId,
            'exec_qty' => $stocktakeItem2->count,
        ]);

        // 可重复上架，但不扣费
        $entry->state = InboundOrder::STATE_ON_SHELVES;
        $entry->save();
        // Stocktake 待上架状态
        $stocktake->status = InboundOrderStocktake::STATUS_WAIT_PUT;
        $stocktake->save();
        // Job 和 Task 处理中状态
        $job->state = RobotPutawayJob::STATE_PROCESSING;
        $job->save();
        $task->state = RobotPutawayJobTask::STATE_COMPLETED;
        $task->save();
        $task2->state = RobotPutawayJobTask::STATE_COMPLETED;
        $task2->save();
        // 占用料箱
        RobotTote::occupy($job->tote->id, $entry->warehouse_id);

        // 上架前数量
        $this->assertEquals(true, $job->tote->refresh()->occupied);
        $this->assertEquals(10, $storage->refresh()->total_mounted_count);
        // 上架完成后
        $data = [
            'EventType' => 'PUTCOMPLETE',
            'JobId' => $job->id,
            'JobStatus' => 'COMPLETED',
            'JobDate' => Carbon::now()->format('Y-m-d\TH:i:s'),
            'RequestId' => $this->faker->uuid(),
        ];
        $xmlData = ArrayToXml::convert($data, 'PutawayJobResult');

        $this->call(
            'POST',
            route('api.robot.putawayJobResult'),
            [],
            [],
            [],
            $this->setHeaders(),
            $xmlData
        )->assertStatus(200);

        $this->assertEquals(RobotPutawayJob::STATE_COMPLETED, $job->refresh()->currentState());
        $this->assertEquals(RobotPutawayJobTask::STATE_COMPLETED, $task->refresh()->currentState());
        $this->assertEquals(InboundOrderStocktake::STATUS_FINISHED, $stocktake->refresh()->currentState());
        $this->assertEquals(false, $job->tote->refresh()->occupied);
        // 上架后总数量
        $this->assertEquals(20, $storage->refresh()->total_mounted_count);
    }
}
// @codingStandardsIgnoreEnd
