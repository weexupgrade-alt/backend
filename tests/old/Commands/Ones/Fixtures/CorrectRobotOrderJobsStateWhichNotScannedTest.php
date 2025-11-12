<?php

namespace Tests\Commands\Ones\Fixtures;

use App\Models\RobotOrderJob;
use App\Models\RobotOrderJobTask;
use App\OutboundOrder;
use App\OutboundOrderPickingBatch;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Console\Command;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\old\FeatureTestCase;

class CorrectRobotOrderJobsStateWhichNotScannedTest extends FeatureTestCase
{
    use RefreshDatabase;

    protected $user;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $user = User::query()->first();
        $this->user = $user;
    }

    /** @test */
    public function itExecutesTheCommandAndSavesData()
    {
        $tasks = [];
        for ($i = 0; $i < 11; $i++) {
            $task = factory(RobotOrderJobTask::class)->create([
                'state' => RobotOrderJobTask::STATE_SORTED,
            ]);

            $task->orderable->state = OutboundOrder::STATE_FINISHED;
            $task->orderable->save();
            $task->job->state = RobotOrderJob::STATE_SORTED;
            $task->job->save();

            $batchOutboundOrder = OutboundOrderPickingBatch::query()->find($task->job->batch_id);
            $batchOutboundOrder->robot_completed = false;
            $batchOutboundOrder->sort_with = OutboundOrderPickingBatch::SORT_WITH_ROBOT;
            $batchOutboundOrder->save();

            $tasks[] = $task;
        }

        // 运行命令
        $this->artisan('ones:fixtures:correct-robot-order-jobs-state-which-not-scanned')
            ->assertExitCode(Command::SUCCESS);


        foreach ($tasks as $task) {
            $task->refresh();
            $this->assertEquals(RobotOrderJobTask::STATE_COMPLETED, $task->state);
            $this->assertEquals(RobotOrderJob::STATE_COMPLETED, $task->job->state);

            $batchOutboundOrder = OutboundOrderPickingBatch::query()->find($task->job->batch_id);
            $this->assertEquals(true, $batchOutboundOrder->robot_completed);
        }
    }
}
