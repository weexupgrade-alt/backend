<?php

namespace Tests\Commands\Sys\Robot;

use App\Jobs\BackendTaskProcessJob;
use App\Models\RobotEventLog;
use App\Models\RobotOrderJob;
use App\Models\RobotOrderJobTask;
use App\Models\RobotPutawayJob;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\old\TestCase;

class AutoCancelRobotJobsTest extends TestCase
{
    use DatabaseTransactions;
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
        });
        $this->seed(TestingSeeder::class);
    }

    public function forgeEventLog($job, $created = null)
    {
        if (!$created) {
            $created = Carbon::now();
        }
        factory(RobotEventLog::class)->create([
            'jobable_id' => $job->id,
            'jobable_type' => get_class($job),
            'event_name' => 'NEW',
            'originator' => 'ZIPTO',
            'created_at' => $created
        ]);
        factory(RobotEventLog::class)->create([
            'jobable_id' => $job->id,
            'jobable_type' => get_class($job),
            'event_name' => 'ACCEPT',
            'originator' => 'LOCUS',
            'created_at' => $created
        ]);
    }

    /**
     * 测试机器人作业超时自动回滚
     * @group Robots/Commands
     */
    public function testAutoCancelJobSuccess()
    {
        Queue::fake();
        $deletedJob = factory(RobotPutawayJob::class)->create([
            'created_at' => Carbon::yesterday()->addHours(1),
        ]);
        $deletedJob->delete();
        $this->forgeEventLog($deletedJob);
        $shouldNotCancelJob = factory(RobotPutawayJob::class)->create([
            'created_at' => Carbon::yesterday()->addHours(1),
        ]);
        $shouldNotCancelJob->changeState(RobotPutawayJob::STATE_ACCEPT);
        $this->forgeEventLog($shouldNotCancelJob, Carbon::now()->subHours(5));
        $entryJob = factory(RobotPutawayJob::class)->create([
            'source_type' => RobotPutawayJob::SOURCE_TYPE_WAREHOUSE_ENTRY,
            'created_at' => Carbon::yesterday()->addHours(1),
        ]);
        $entryJob->changeState(RobotPutawayJob::STATE_ACCEPT);
        $this->forgeEventLog($entryJob, Carbon::now()->subHours(10));
        $transferJob = factory(RobotPutawayJob::class)->create([
            'source_type' => RobotPutawayJob::SOURCE_TYPE_TRANSFER,
            'created_at' => Carbon::yesterday()->addHours(1),
        ]);
        $transferJob->changeState(RobotPutawayJob::STATE_ACCEPT);
        $this->forgeEventLog($transferJob, Carbon::now()->subHours(10));

        // 拣货作业测试chunk
        $orderJobs = [];
        for ($i = 0; $i < 200; $i++) {
            $orderJob = factory(RobotOrderJob::class)->create([
                'created_at' => Carbon::yesterday()->addHours(1),
            ]);
            $orderJob->state = RobotOrderJob::STATE_ACCEPT;
            $orderJob->save();
            factory(RobotOrderJobTask::class)->create([
                'job_id' => $orderJob->id,
            ]);
            $this->forgeEventLog($orderJob, Carbon::now()->subHours(10));
            $orderJobs[] = $orderJob;
        }

        $this->artisan('robot:auto-cancel-jobs')
        ->assertSuccessful();
        Queue::assertPushedOn('robot', BackendTaskProcessJob::class);
        $this->assertEquals(RobotPutawayJob::STATE_CREATED, $deletedJob->refresh()->state);
        $this->assertEquals(RobotPutawayJob::STATE_ACCEPT, $shouldNotCancelJob->refresh()->state);
        $this->assertEquals(RobotPutawayJob::STATE_CANCELING_FROM_ACCEPT, $entryJob->refresh()->state);
        $this->assertEquals(RobotPutawayJob::STATE_CANCELING_FROM_ACCEPT, $transferJob->refresh()->state);

        foreach ($orderJobs as $orderJob) {
            $this->assertEquals(RobotOrderJob::STATE_CANCELING_FROM_ACCEPT, $orderJob->refresh()->state);
        }
    }
    /**
     * 测试机器人未检测到超时作业
     * @group Robots/Commands
     */
    public function testAutoCancelNoneJobSuccess()
    {
        Queue::fake();
        $orderJob = factory(RobotOrderJob::class)->create();
        $orderJob->state = RobotOrderJob::STATE_PROCESSING;
        $orderJob->save();
        factory(RobotEventLog::class)->create([
            'jobable_id' => $orderJob->id,
            'jobable_type' => get_class($orderJob),
            'event_name' => 'NEW',
            'originator' => 'ZIPTO',
            'created_at' => Carbon::now()->subDay()
        ]);
        factory(RobotEventLog::class)->create([
            'jobable_id' => $orderJob->id,
            'jobable_type' => get_class($orderJob),
            'event_name' => 'ACCEPT',
            'originator' => 'LOCUS',
            'created_at' => Carbon::now()->subDay()
        ]);
        factory(RobotEventLog::class)->create([
            'jobable_id' => $orderJob->id,
            'jobable_type' => get_class($orderJob),
            'event_name' => 'TOTEINDUCT',
            'originator' => 'LOCUS',
            'created_at' => Carbon::now()->subDay()
        ]);
        Queue::assertNothingPushed();
        $this->artisan('robot:auto-cancel-jobs')
        ->assertSuccessful();
        $this->assertEquals(RobotPutawayJob::STATE_PROCESSING, $orderJob->refresh()->state);
    }

    /**
     * 测试机器人作业超时自动回滚扣费时跳过
     * @group Robots/Commands
     */
    public function testSkipAutoCancelJobSuccess()
    {
        // 扣费时的大锁
        $this->artisan("sys:charge:lock-for-schedules-making --lockSeconds=100 --lockType='Small'")->assertSuccessful();
        Queue::fake();
        // 应该取消的作业
        $orderJob = factory(RobotOrderJob::class)->create();
        $orderJob->state = RobotOrderJob::STATE_ACCEPT;
        $orderJob->save();
        factory(RobotOrderJobTask::class)->create([
            'job_id' => $orderJob->id,
        ]);
        $this->forgeEventLog($orderJob, Carbon::now()->subHours(7));
        $this->artisan('robot:auto-cancel-jobs')
        ->assertSuccessful();
        // 因为扣费锁而没有执行自动取消
        Queue::assertNotPushed(BackendTaskProcessJob::class);
        //主动解锁
        $this->artisan("manuals:charge:delete-lock-for-schedules-making --lockType='Small'")->assertSuccessful();
    }
}
