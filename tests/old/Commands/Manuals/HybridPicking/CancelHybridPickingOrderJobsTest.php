<?php

namespace Tests\Commands\Manuals\HybridPicking;

use App\Models\HybridPickingOrderJob;
use App\Models\HybridPickingOrderJobEventLog;
use App\Models\HybridPickingOrderJobTask;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Queue;
use Tests\old\TestCase;

class CancelHybridPickingOrderJobsTest extends TestCase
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
        factory(HybridPickingOrderJobEventLog::class)->create([
            'jobable_id' => $job->id,
            'jobable_type' => get_class($job),
            'event_name' => 'NEW',
            'originator' => 'ZIPTO',
            'created_at' => $created
        ]);
    }

    /**
     * 测试混合拣货作业超时自动回滚
     * @group Robots/Commands
     */
    public function testCancelHybridPickingOrderJobsSuccess()
    {
        // 拣货作业测试chunk
        $orderJobs = [];
        for ($i = 0; $i < 200; $i++) {
            $orderJob = factory(HybridPickingOrderJob::class)->create([
                'created_at' => Carbon::yesterday()->addHours(1),
            ]);
            $orderJob->state = HybridPickingOrderJob::STATE_CREATED;
            $orderJob->save();
            factory(HybridPickingOrderJobTask::class)->create([
                'job_id' => $orderJob->id,
            ]);
            $this->forgeEventLog($orderJob, Carbon::now()->subHours(10));
            $orderJobs[] = $orderJob;
        }

        $this->artisan('manuals:hybrid-picking:cancel-order-jobs')
        ->assertSuccessful();

        foreach ($orderJobs as $orderJob) {
            $this->assertEquals(HybridPickingOrderJob::STATE_CANCELED, $orderJob->refresh()->state);
            // 断言日志是否存在
            $this->assertTrue(HybridPickingOrderJobEventLog::query()
                ->where('jobable_id', $orderJob->id)
                ->where('jobable_type', HybridPickingOrderJob::class)
                ->where('event_name', 'CANCEL')
                ->exists());
        }
    }


    /**
     * 测试混合拣货未检测到超时作业
     * @group Robots/Commands
     */
    public function testCancelNoneHybridPickingOrderJobSuccess()
    {
        Queue::fake();
        $orderJob = factory(HybridPickingOrderJob::class)->create();
        $orderJob->state = HybridPickingOrderJob::STATE_PROCESSING;
        $orderJob->save();
        factory(HybridPickingOrderJobEventLog::class)->create([
            'jobable_id' => $orderJob->id,
            'jobable_type' => get_class($orderJob),
            'event_name' => 'NEW',
            'originator' => 'ZIPTO',
            'created_at' => Carbon::now()->subDay()
        ]);

        factory(HybridPickingOrderJobEventLog::class)->create([
            'jobable_id' => $orderJob->id,
            'jobable_type' => get_class($orderJob),
            'event_name' => 'TOTEINDUCT',
            'originator' => 'WAREHOUSE',
            'created_at' => Carbon::now()->subDay()
        ]);
        Queue::assertNothingPushed();
        $this->artisan('manuals:hybrid-picking:cancel-order-jobs')
        ->assertSuccessful();
        $this->assertEquals(HybridPickingOrderJob::STATE_PROCESSING, $orderJob->refresh()->state);
    }

    /**
     * 测试混合拣货作业超时自动回滚扣费时跳过
     * @group Robots/Commands
     */
    public function testSkipCancelHybridPickingOrderJobsSuccess()
    {
        // 扣费时的大锁
        $this->artisan("sys:charge:lock-for-schedules-making --lockSeconds=100 --lockType='Small'")->assertSuccessful();
        Queue::fake();
        // 应该取消的作业
        $orderJob = factory(HybridPickingOrderJob::class)->create();
        $orderJob->state = HybridPickingOrderJob::STATE_CREATED;
        $orderJob->save();
        factory(HybridPickingOrderJobTask::class)->create([
            'job_id' => $orderJob->id,
        ]);
        $this->forgeEventLog($orderJob, Carbon::now()->subHours(7));
        $this->artisan('manuals:hybrid-picking:cancel-order-jobs')
        ->assertSuccessful();

        //主动解锁
        $this->artisan("manuals:charge:delete-lock-for-schedules-making --lockType='Small'")->assertSuccessful();
    }
}
