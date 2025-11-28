<?php

namespace Tests\Services\BackendTask;

use App\AdminUser;
use App\Models\RobotEventLog;
use App\Models\RobotOrderJob;
use App\Services\Business\BackendTask\BTaskRobotOrderJobHold;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Config;
use Mockery\MockInterface;
use Tests\old\FeatureTestCase;

class BTaskRobotOrderJobHoldTest extends FeatureTestCase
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
        $btask = new FakeRobotOrderJobHold();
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
        $btask = BTaskRobotOrderJobHold::makeNew([$job->id], $user, [
            'robotJobs' => [$job->id => 2304898230498230]
        ]);
        $this->expectExceptionMessage('未找到 robotEventLog：2304898230498230');
        $this->invokePrivateMethod($btask, 'doJob', [$job->id, &$target]);
    }

    /**
     * HOLDCOMPLETE 成功
     * @test
     * @group Unit/Services
     */
    public function testDoJobHoldCompleteSuccess()
    {
        $this->mockUserPanel([]);
        $this->mock('robotService', function (MockInterface $mock) {
            $mock->shouldReceive('orderJob')->withAnyArgs()->andReturn([]);
        });

        $this->seed(TestingSeeder::class);
        $user = AdminUser::find(1);

        Config::set('app.env', 'local');
        $job = factory(RobotOrderJob::class)->create();
        $job->state = RobotOrderJob::STATE_HOLD;
        $job->save();

        $requestEventLog = RobotEventLog::query()->find($job->holdEvent());
        \factory(RobotEventLog::class)->create([
            'jobable_type' => RobotOrderJob::class,
            'jobable_id' => $job->id,
            'originator' => 'LOCUS',
            'request_id' => $requestEventLog->request_id,
            'event_name' => 'HOLDCOMPLETE',
        ]);

        $btask = BTaskRobotOrderJobHold::makeNew([$job->id], $user, [
            'robotJobs' => [$job->id => $requestEventLog->id]
        ]);
        $target = null;
        $res = $this->invokePrivateMethod($btask, 'doJob', [$job->id, &$target]);
        $this->assertEquals(1, $res);

        $job->refresh();
        $this->assertEquals('作业暂停完成', $job->last_request_event);
    }

    /**
     * HOLDREJECT 失败
     * @test
     * @group Unit/Services
     */
    public function testDoJobHoldRejectFail()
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

        $requestEventLog = RobotEventLog::query()->find($job->holdEvent());
        \factory(RobotEventLog::class)->create([
            'jobable_type' => RobotOrderJob::class,
            'jobable_id' => $job->id,
            'originator' => 'LOCUS',
            'request_id' => $requestEventLog->request_id,
            'event_name' => 'HOLDREJECT',
        ]);

        $btask = BTaskRobotOrderJobHold::makeNew([$job->id], $user, [
            'robotJobs' => [$job->id => $requestEventLog->id]
        ]);
        $target = null;
        $this->expectExceptionMessage('作业暂停被拒绝：' . $job->id);
        $this->invokePrivateMethod($btask, 'doJob', [$job->id, &$target]);

        $job->refresh();
        $this->assertEquals('作业暂停被拒绝', $job->last_request_event);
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
        $job->state = RobotOrderJob::STATE_HOLDING;
        $job->save();

        $requestEventLog = RobotEventLog::query()->find($job->holdEvent());
        $btask = BTaskRobotOrderJobHold::makeNew([$job->id], $user, [
            'robotJobs' => [$job->id => $requestEventLog->id]
        ]);
        $target = null;
        $this->expectExceptionMessage('作业暂停超时失败：' . $job->id);
        $this->invokePrivateMethod($btask, 'doJob', [$job->id, &$target]);

        $job->refresh();
        $this->assertEquals('作业暂停超时失败', $job->last_request_event);
    }
}


// @codingStandardsIgnoreStart
class FakeRobotOrderJobHold extends BTaskRobotOrderJobHold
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
