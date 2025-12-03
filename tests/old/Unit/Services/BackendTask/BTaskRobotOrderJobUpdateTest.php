<?php

namespace Tests\old\Unit\Services\BackendTask;

use App\AdminUser;
use App\Models\RobotEventLog;
use App\Models\RobotOrderJob;
use App\Services\Business\BackendTask\BTaskRobotOrderJobUpdate;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Config;
use Mockery\MockInterface;
use Tests\old\FeatureTestCase;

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
     * 未找到 eventLog
     * @test
     * @group Unit/Services
     */
    public function testDoJobNotFindEventLogFail()
    {
        $this->seed(TestingSeeder::class);
        $user = AdminUser::find(1);

        Config::set('app.env', 'local');
        $job = factory(RobotOrderJob::class)->create();
        $job->state = RobotOrderJob::STATE_HOLD;
        $job->save();

        $target = null;
        $btask = BTaskRobotOrderJobUpdate::makeNew([$job->id], $user, [
            'robotJobs' => [$job->id => 2304898230498230]
        ]);
        $this->expectExceptionMessage('未找到 robotEventLog：2304898230498230');
        $this->invokePrivateMethod($btask, 'doJob', [$job->id, &$target]);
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

        $this->seed(TestingSeeder::class);
        $user = AdminUser::find(1);

        Config::set('app.env', 'local');
        $job = factory(RobotOrderJob::class)->create();
        $job->state = RobotOrderJob::STATE_PROCESSING;
        $job->save();

        $requestEventLog = RobotEventLog::query()->find($job->updateEvent());
        \factory(RobotEventLog::class)->create([
            'jobable_type' => RobotOrderJob::class,
            'jobable_id' => $job->id,
            'originator' => 'LOCUS',
            'request_id' => $requestEventLog->request_id,
            'event_name' => 'UPDATECOMPLETE',
        ]);

        $btask = BTaskRobotOrderJobUpdate::makeNew([$job->id], $user, [
            'robotJobs' => [$job->id => $requestEventLog->id]
        ]);
        $target = null;
        $res = $this->invokePrivateMethod($btask, 'doJob', [$job->id, &$target]);
        $this->assertEquals(1, $res);

        $job->refresh();
        $this->assertEquals('作业更新完成', $job->last_request_event);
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

        $this->seed(TestingSeeder::class);
        $user = AdminUser::find(1);

        Config::set('app.env', 'local');
        $job = factory(RobotOrderJob::class)->create();
        $job->state = RobotOrderJob::STATE_PROCESSING;
        $job->save();

        $requestEventLog = RobotEventLog::query()->find($job->updateEvent());
        \factory(RobotEventLog::class)->create([
            'jobable_type' => RobotOrderJob::class,
            'jobable_id' => $job->id,
            'originator' => 'LOCUS',
            'request_id' => $requestEventLog->request_id,
            'event_name' => 'UPDATEREJECT',
        ]);

        $btask = BTaskRobotOrderJobUpdate::makeNew([$job->id], $user, [
            'robotJobs' => [$job->id => $requestEventLog->id]
        ]);
        $target = null;
        $this->expectExceptionMessage('作业更新被拒绝：' . $job->id);
        $this->invokePrivateMethod($btask, 'doJob', [$job->id, &$target]);

        $job->refresh();
        $this->assertEquals('作业更新被拒绝', $job->last_request_event);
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

        $this->seed(TestingSeeder::class);
        $user = AdminUser::find(1);

        Config::set('app.env', 'local');
        $job = factory(RobotOrderJob::class)->create();
        $job->state = RobotOrderJob::STATE_UPDATING;
        $job->save();

        $requestEventLog = RobotEventLog::query()->find($job->updateEvent());
        $btask = BTaskRobotOrderJobUpdate::makeNew([$job->id], $user, [
            'robotJobs' => [$job->id => $requestEventLog->id]
        ]);
        $target = null;
        $this->expectExceptionMessage('作业更新超时失败：' . $job->id);
        $this->invokePrivateMethod($btask, 'doJob', [$job->id, &$target]);

        $job->refresh();
        $this->assertEquals('作业更新超时失败', $job->last_request_event);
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
