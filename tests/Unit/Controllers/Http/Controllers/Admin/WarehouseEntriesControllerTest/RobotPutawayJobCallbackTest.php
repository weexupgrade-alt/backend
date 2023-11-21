<?php

namespace Http\Controllers\Admin\WarehouseEntriesControllerTest;

use Carbon\Carbon;
use Tests\TestCase;
use App\BackendTask;
use App\Models\Robot;
use Tests\Traits\SignIn;
use App\Models\RobotUser;
use App\Models\RobotPutawayJob;
use Spatie\ArrayToXml\ArrayToXml;
use Tymon\JWTAuth\Facades\JWTAuth;
use App\Models\RobotPutawayJobTask;
use App\Jobs\BackendTaskProcessJob;
use Database\Seeders\TestingSeeder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use App\Services\BackendTask\BTaskRobotTransferPutawayJobComplete;
use App\Services\BackendTask\BTaskRobotWarehouseEntryPutawayJobComplete;

class RobotPutawayJobCallbackTest extends TestCase
{
    use DatabaseTransactions;
    use WithFaker;
    use SignIn;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
        });
        if (!defined('LARAVEL_START')) {
            define('LARAVEL_START', microtime(true));
        }
        $this->artisan('migrate');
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
     * 测试机器人回调接受上架作业成功
     * @group Robots/PutawayJobs
     */
    public function testRobotPutawayJobAcceptSuccess()
    {
        $task = factory(RobotPutawayJobTask::class)->create();
        $job = $task->job;
        $job->runEvent('confirm');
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
        $job->runEvent('confirm');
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
        $task = factory(RobotPutawayJobTask::class)->create();
        $job = $task->job;
        $job->state = RobotPutawayJob::STATE_CANCELING_FROM_PROCESSING;
        $job->save();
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
    }
    /**
     * 测试机器人回调开始上架作业成功
     * @group Robots/PutawayJobs
     */
    public function testRobotPutawayJobPutInductSuccess()
    {
        $task = factory(RobotPutawayJobTask::class)->create();
        $job = $task->job;
        $job->runEvent("confirm");
        RobotPutawayJob::jobUpdated($job->id, 'accept');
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
        )->assertStatus(200);
        $this->assertEquals(RobotPutawayJob::STATE_PROCESSING, $job->refresh()->currentState());
        $this->assertEquals(RobotPutawayJobTask::STATE_PROCESSING, $task->refresh()->currentState());
    }
    /**
     * 测试机器人回调完成单个上架子任务成功
     * @group Robots/PutawayJobs
     */
    public function testRobotPutawayJobPutTaskSuccess()
    {
        $task = factory(RobotPutawayJobTask::class)->create();
        $job = $task->job;
        $job->runEvent('confirm');
        // 标记任务已确认
        RobotPutawayJob::jobUpdated($job->id, 'accept');
        // 标记任务执行中
        RobotPutawayJob::jobUpdated($job->id, 'process');
        $data = [
            'EventType' => 'PUT',
            'JobId' => $job->id,
            'JobStatus' => 'COMPLETED',
            'JobDate' => Carbon::now()->format('Y-m-d\TH:i:s'),
            'RequestId' => $this->faker->uuid(),
            'JobTasks' => [
                'PutawayJobTask' => [
                    'JobTaskId' => $task->id,
                    'TaskType' => $task->task_type,
                    'ExecQty' => $this->faker->numberBetween(1, 100),
                    'ExecUser' => $this->faker->word(),
                    'ExecDate' => Carbon::now()->format('Y-m-d\TH:i:s'),
                    'ExecRobot' => $this->faker->word(),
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
    public function testRobotPutawayJobCancelRejectSuccess()
    {
        $job = factory(RobotPutawayJob::class)->create();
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
        $task = factory(RobotPutawayJobTask::class)->create();
        $job = $task->job;
        $job->runEvent('confirm');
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
    }
    /**
     * 测试机器人回调完成头程上架作业成功
     * @group Robots/PutawayJobs
     */
    public function testRobotWarehouseEntryPutawayJobCompleteSuccess()
    {
        Queue::fake();
        $job = factory(RobotPutawayJob::class)->create([
            'source_type' => RobotPutawayJob::SOURCE_TYPE_WAREHOUSE_ENTRY
        ]);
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

        Queue::assertPushedOn('robot', BackendTaskProcessJob::class);
        $btask = BackendTask::first();
        $this->assertEquals(BTaskRobotWarehouseEntryPutawayJobComplete::TYPE, $btask->type);
    }
    /**
     * 测试机器人回调完成补货上架作业成功
     * @group Robots/PutawayJobs
     */
    public function testRobotTransferPutawayJobCompleteSuccess()
    {
        Queue::fake();
        $job = factory(RobotPutawayJob::class)->create([
            'source_type' => RobotPutawayJob::SOURCE_TYPE_TRANSFER
        ]);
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

        Queue::assertPushedOn('robot', BackendTaskProcessJob::class);
        $btask = BackendTask::first();
        $this->assertEquals(BTaskRobotTransferPutawayJobComplete::TYPE, $btask->type);
    }
}
