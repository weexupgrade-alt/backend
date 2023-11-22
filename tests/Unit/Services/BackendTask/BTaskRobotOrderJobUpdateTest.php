<?php

namespace Tests\Services\BackendTask;

use App\AdminUser;
use App\Models\RobotEventLog;
use Tests\FeatureTestCase;
use Mockery\MockInterface;
use App\Models\RobotOrderJob;
use App\Services\BackendTask\BTaskRobotOrderJobUpdate;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Config;

class BTaskRobotOrderJobUpdateTest extends FeatureTestCase
{
    use DatabaseTransactions;

    /**
     * 未找到作业
     * @test
     * @group Unit/Services
     */
    public function testDoJobFail()
    {
        $targetId = 0;
        $target = null;
        $btask = new FakeRobotOrderJobUpdate();
        $this->expectExceptionMessage('未找到拣货作业：' . $targetId);
        $btask->doJobTest($targetId, $target);
    }

    /**
     * UPDATECOMPLETE 成功
     * @test
     * @group Unit/Services
     */
    public function testDoJobUpdateCompleteSuccess()
    {
        $this->mockUserPanel([]);
        $this->mock('robotService', function (MockInterface $mock) {
            $mock->shouldReceive('orderJob')->withAnyArgs()->andReturn([]);
        });

        $this->seed(AdminUserSeeder::class);
        $user = AdminUser::find(1);

        Config::set('app.env', 'local');
        $job = factory(RobotOrderJob::class)->create();
        $job->state = RobotOrderJob::STATE_PROCESSING;
        $job->save();

        \factory(RobotEventLog::class)->create([
            'jobable_type' => RobotOrderJob::class,
            'jobable_id' => $job->id,
            'request_id' => null,
            'event_name' => 'UPDATECOMPLETE',
        ]);

        $btask = BTaskRobotOrderJobUpdate::makeNew([$job->id], $user, [
            'robotJobs' => [
                [
                    'id' => $job->id,
                    'job_priority' => $job->job_priority,
                    'job_priority_group' => $job->job_priority_group,
                    'single_unit' => $job->single_unit,
                ]
            ]
        ]);
        $target = null;
        $res = $this->invokePrivateMethod($btask, 'doJob', [$job->id, &$target]);
        $this->assertEquals(1, $res);
    }

    /**
     * UPDATEREJECT 失败
     * @test
     * @group Unit/Services
     */
    public function testDoJobUpdateRejectFail()
    {
        $this->mockUserPanel([]);
        $this->mock('robotService', function (MockInterface $mock) {
            $mock->shouldReceive('orderJob')->withAnyArgs()->andReturn([]);
        });

        $this->seed(AdminUserSeeder::class);
        $user = AdminUser::find(1);

        Config::set('app.env', 'local');
        $job = factory(RobotOrderJob::class)->create();
        $job->state = RobotOrderJob::STATE_PROCESSING;
        $job->save();

        \factory(RobotEventLog::class)->create([
            'jobable_type' => RobotOrderJob::class,
            'jobable_id' => $job->id,
            'request_id' => null,
            'event_name' => 'UPDATEREJECT',
        ]);

        $btask = BTaskRobotOrderJobUpdate::makeNew([$job->id], $user, [
            'robotJobs' => [
                [
                    'id' => $job->id,
                    'job_priority' => $job->job_priority,
                    'job_priority_group' => $job->job_priority_group,
                    'single_unit' => $job->single_unit,
                ]
            ]
        ]);
        $target = null;
        $this->expectExceptionMessage('作业更新被拒绝：' . $job->id);
        $this->invokePrivateMethod($btask, 'doJob', [$job->id, &$target]);
    }

    /**
     * 超时 失败
     * @test
     * @group Unit/Services
     */
    public function testDoJobTimeOutFail()
    {
        $this->mockUserPanel([]);
        $this->mock('robotService', function (MockInterface $mock) {
            $mock->shouldReceive('orderJob')->withAnyArgs()->andReturn([]);
        });

        $this->seed(AdminUserSeeder::class);
        $user = AdminUser::find(1);

        Config::set('app.env', 'local');
        $job = factory(RobotOrderJob::class)->create();
        $job->state = RobotOrderJob::STATE_UPDATING;
        $job->save();

        $btask = BTaskRobotOrderJobUpdate::makeNew([$job->id], $user, [
            'robotJobs' => [
                [
                    'id' => $job->id,
                    'job_priority' => $job->job_priority,
                    'job_priority_group' => $job->job_priority_group,
                    'single_unit' => $job->single_unit,
                ]
            ]
        ]);
        $target = null;
        $this->expectExceptionMessage('作业更新超时失败：' . $job->id);
        $this->invokePrivateMethod($btask, 'doJob', [$job->id, &$target]);
    }
}


// @codingStandardsIgnoreStart
class FakeRobotOrderJobUpdate extends BTaskRobotOrderJobUpdate
{
    public function __construct()
    {
        parent::__construct([]);
    }

    public function doJobTest($targetId, $target)
    {
        return parent::doJob($targetId, $target);
    }

    public function validAndInitData(array $originTargets, $user, array $originParams):array
    {
        return parent::validAndInitData($originTargets, $user, $originParams);
    }

}
// @codingStandardsIgnoreEnd
