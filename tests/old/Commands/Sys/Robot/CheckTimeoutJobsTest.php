<?php

namespace Tests\Commands\Sys\Robot;

use App\Models\RobotEventLog;
use App\Models\RobotOrderJob;
use App\Models\RobotPutawayJob;
use App\Services\Business\Notify\NotifyServer;
use App\Services\Internal\Notify\Feishu;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Mockery;
use Tests\old\TestCase;

class CheckTimeoutJobsTest extends TestCase
{
    use DatabaseTransactions;
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
        });
        $this->seed(TestingSeeder::class);
    }

    /**
     * 测试检测机器人超时作业成功，没有超时作业
     * @group Robots/Commands
     */
    public function testRobotCheckTimeoutJobSuccess()
    {
        $this->mock(NotifyServer::class, function ($mock) {
            $mock->expects()->sendInfo('脚本未检测到长时间未收到回调的机器人作业', [Feishu::TAG_ROBOT], Feishu::LEVEL_INFO);
        });
        $cancelJob = factory(RobotPutawayJob::class)->create();
        factory(RobotEventLog::class)->create([
            'jobable_id' => $cancelJob->id,
            'jobable_type' => RobotPutawayJob::class,
            'event_name' => 'CANCELCOMPLETE',
            'created_at' => Carbon::now()->subDay()
        ]);
        $putJob = factory(RobotPutawayJob::class)->create();
        factory(RobotEventLog::class)->create([
            'jobable_id' => $putJob->id,
            'jobable_type' => RobotPutawayJob::class,
            'event_name' => 'PUTCOMPLETE',
            'created_at' => Carbon::now()->subDay()
        ]);
        $orderJob = factory(RobotOrderJob::class)->create();
        factory(RobotEventLog::class)->create([
            'jobable_id' => $orderJob->id,
            'jobable_type' => RobotOrderJob::class,
            'event_name' => 'PICKCOMPLETE',
            'created_at' => Carbon::now()->subDay()
        ]);
        $this->artisan('robot:check-timeout-jobs')
        ->assertSuccessful();
    }
    /**
     * 测试检测机器人超时作业成功，查到的超时作业推送飞书
     * @group Robots/Commands
     */
    public function testRobotCheckTimeoutJobAndSentMessageSuccess()
    {
        $putJob = factory(RobotPutawayJob::class)->create();
        factory(RobotEventLog::class)->create([
            'jobable_id' => $putJob->id,
            'jobable_type' => RobotPutawayJob::class,
            'event_name' => 'ACCEPT',
            'created_at' => Carbon::now()->subDay()
        ]);
        $orderJob = factory(RobotOrderJob::class)->create();
        factory(RobotEventLog::class)->create([
            'jobable_id' => $orderJob->id,
            'jobable_type' => RobotOrderJob::class,
            'event_name' => 'ACCEPT',
            'created_at' => Carbon::now()->subDay()
        ]);
        $this->mock(NotifyServer::class, function ($mock) use ($putJob, $orderJob) {
            $mock->expects()->sendInfo(
                Mockery::on(function ($callString) use ($putJob, $orderJob) {
                    // 推送信息中包含上架作业ID，上架作业类型
                    if (strpos($callString, $putJob->id) === false || strpos($callString, 'putawayJob') === false) {
                        return false;
                    }
                    // 推送信息中包含拣货作业ID，拣货作业类型
                    if (strpos($callString, $orderJob->id) === false || strpos($callString, 'orderJob') === false) {
                        return false;
                    }
                    return true;
                }),
                [Feishu::TAG_ROBOT],
                Feishu::LEVEL_ERROR
            );
        });
        $this->artisan('robot:check-timeout-jobs')
        ->assertSuccessful();
    }
    /**
     * 测试检测时跳过已删除的Job
     * @group Robots/Commands
     */
    public function testRobotCheckTimeoutSkipDeletedJobSuccess()
    {
        $putJob = factory(RobotPutawayJob::class)->create();
        factory(RobotEventLog::class)->create([
            'jobable_id' => $putJob->id,
            'jobable_type' => RobotPutawayJob::class,
            'event_name' => 'ACCEPT',
            'created_at' => Carbon::now()->subDay()
        ]);
        $orderJob = factory(RobotOrderJob::class)->create();
        factory(RobotEventLog::class)->create([
            'jobable_id' => $orderJob->id,
            'jobable_type' => RobotOrderJob::class,
            'event_name' => 'ACCEPT',
            'created_at' => Carbon::now()->subDay()
        ]);
        $putJob->delete();
        $orderJob->delete();
        $this->artisan('robot:check-timeout-jobs')
        ->assertSuccessful();
    }
}
