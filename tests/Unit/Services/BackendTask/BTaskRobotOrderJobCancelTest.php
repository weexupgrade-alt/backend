<?php

namespace Tests\Services\BackendTask;

use App\AdminUser;
use App\Models\RobotEventLog;
use Tests\FeatureTestCase;
use Mockery\MockInterface;
use App\Models\RobotOrderJob;
use App\Services\BackendTask\BTaskRobotOrderJobCancel;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Config;

class BTaskRobotOrderJobCancelTest extends FeatureTestCase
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
        $btask = new FakeRobotOrderJobCancel();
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
        $btask = BTaskRobotOrderJobCancel::makeNew([$job->id], $user, [
            'robotJobs' => [$job->id => 2304898230498230]
        ]);
        $this->expectExceptionMessage('未找到 robotEventLog：2304898230498230');
        $this->invokePrivateMethod($btask, 'doJob', [$job->id, &$target]);
    }

    /**
     * CANCELCOMPLETE 成功
     * @test
     * @group Unit/Services
     */
    // public function testDoJobCancelCompleteSuccess()
    // {
    //     $this->mockUserPanel([]);
    //     $this->mock('robotService', function (MockInterface $mock) {
    //         $mock->shouldReceive('orderJob')->withAnyArgs()->andReturn([]);
    //     });

    //     $this->seed(TestingSeeder::class);
    //     $user = AdminUser::find(1);

    //     Config::set('app.env', 'local');
    //     $job = factory(RobotOrderJob::class)->create();
    //     $job->state = RobotOrderJob::STATE_CANCELED;
    //     $job->save();

    //     $requestEventLog = RobotEventLog::query()->find($job->cancelEvent());
    //     \factory(RobotEventLog::class)->create([
    //         'jobable_type' => RobotOrderJob::class,
    //         'jobable_id' => $job->id,
    //         'originator' => 'LOCUS',
    //         'request_id' => $requestEventLog->request_id,
    //         'event_name' => 'CANCELCOMPLETE',
    //     ]);

    //     $btask = BTaskRobotOrderJobCancel::makeNew([$job->id], $user, [
    //         'robotJobs' => [$job->id => $requestEventLog->id]
    //     ]);
    //     $target = null;
    //     $res = $this->invokePrivateMethod($btask, 'doJob', [$job->id, &$target]);
    //     $this->assertEquals(1, $res);

    //     $job->refresh();
    //     $this->assertEquals('作业取消完成', $job->last_request_event);
    // }

    /**
     * CANCELREJECT from Accept 失败
     * @test
     * @group Unit/Services
     */
    // public function testDoJobCancelRejectFromAcceptFail()
    // {
    //     $this->mockUserPanel([]);
    //     $this->mock('robotService', function (MockInterface $mock) {
    //         $mock->shouldReceive('orderJob')->withAnyArgs()->andReturn([]);
    //     });

    //     $this->seed(TestingSeeder::class);
    //     $user = AdminUser::find(1);

    //     Config::set('app.env', 'local');
    //     $job = factory(RobotOrderJob::class)->create();
    //     $job->state = RobotOrderJob::STATE_ACCEPT;
    //     $job->save();

    //     $requestEventLog = RobotEventLog::query()->find($job->cancelEvent());
    //     \factory(RobotEventLog::class)->create([
    //         'jobable_type' => RobotOrderJob::class,
    //         'jobable_id' => $job->id,
    //         'originator' => 'LOCUS',
    //         'request_id' => $requestEventLog->request_id,
    //         'event_name' => 'CANCELREJECT',
    //     ]);

    //     $btask = BTaskRobotOrderJobCancel::makeNew([$job->id], $user, [
    //         'robotJobs' => [$job->id => $requestEventLog->id]
    //     ]);
    //     $target = null;
    //     $this->expectExceptionMessage('作业取消被拒绝：' . $job->id);
    //     $this->invokePrivateMethod($btask, 'doJob', [$job->id, &$target]);

    //     $job->refresh();
    //     $this->assertEquals('作业取消被拒绝', $job->last_request_event);
    // }

    /**
     * 超时 失败
     * @test
     * @group Unit/Services
     */
    // public function testDoJobTimeOutFail()
    // {
    //     $this->mockUserPanel([]);
    //     $this->mock('robotService', function (MockInterface $mock) {
    //         $mock->shouldReceive('orderJob')->withAnyArgs()->andReturn([]);
    //     });

    //     $this->seed(TestingSeeder::class);
    //     $user = AdminUser::find(1);

    //     Config::set('app.env', 'local');
    //     $job = factory(RobotOrderJob::class)->create();
    //     $job->state = RobotOrderJob::STATE_CANCELING_FROM_ACCEPT;
    //     $job->save();

    //     $requestEventLog = RobotEventLog::query()->find($job->cancelEvent());
    //     $btask = BTaskRobotOrderJobCancel::makeNew([$job->id], $user, [
    //         'robotJobs' => [$job->id => $requestEventLog->id]
    //     ]);
    //     $target = null;
    //     $this->expectExceptionMessage('作业取消超时失败：' . $job->id);
    //     $this->invokePrivateMethod($btask, 'doJob', [$job->id, &$target]);

    //     $job->refresh();
    //     $this->assertEquals('作业取消超时失败', $job->last_request_event);
    // }
}


// @codingStandardsIgnoreStart
class FakeRobotOrderJobCancel extends BTaskRobotOrderJobCancel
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
