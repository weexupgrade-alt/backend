<?php

namespace Tests\Services\BackendTask;

use App\AdminUser;
use Tests\FeatureTestCase;
use Mockery\MockInterface;
use App\Models\RobotOrderJob;
use App\Services\BackendTask\BTaskRobotOrderJobCancel;
use Database\Seeders\AdminUserSeeder;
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
     * CANCELCOMPLETE 成功
     * @test
     * @group Unit/Services
     */
    public function testDoJobCancelCompleteSuccess()
    {
        $this->mockUserPanel([]);
        $this->mock('robotService', function (MockInterface $mock) {
            $mock->shouldReceive('orderJob')->withAnyArgs()->andReturn([]);
        });

        $this->seed(AdminUserSeeder::class);
        $user = AdminUser::find(1);

        Config::set('app.env', 'local');
        $job = factory(RobotOrderJob::class)->create();
        $job->state = RobotOrderJob::STATE_CANCELED;
        $job->save();

        $btask = BTaskRobotOrderJobCancel::makeNew([$job->id], $user, ['isHold' => false]);
        $target = null;
        $res = $this->invokePrivateMethod($btask, 'doJob', [$job->id, &$target]);
        $this->assertEquals(1, $res);
    }

    /**
     * CANCELREJECT from Accept 失败
     * @test
     * @group Unit/Services
     */
    public function testDoJobCancelRejectFromAcceptFail()
    {
        $this->mockUserPanel([]);
        $this->mock('robotService', function (MockInterface $mock) {
            $mock->shouldReceive('orderJob')->withAnyArgs()->andReturn([]);
        });

        $this->seed(AdminUserSeeder::class);
        $user = AdminUser::find(1);

        Config::set('app.env', 'local');
        $job = factory(RobotOrderJob::class)->create();
        $job->state = RobotOrderJob::STATE_ACCEPT;
        $job->save();

        $btask = BTaskRobotOrderJobCancel::makeNew([$job->id], $user, ['isHold' => false]);
        $target = null;
        $this->expectExceptionMessage('作业取消被拒绝：' . $job->id);
        $this->invokePrivateMethod($btask, 'doJob', [$job->id, &$target]);
    }

    /**
     * CANCELREJECT from Hold 失败
     * @test
     * @group Unit/Services
     */
    public function testDoJobCancelRejectFromHoldFail()
    {
        $this->mockUserPanel([]);
        $this->mock('robotService', function (MockInterface $mock) {
            $mock->shouldReceive('orderJob')->withAnyArgs()->andReturn([]);
        });

        $this->seed(AdminUserSeeder::class);
        $user = AdminUser::find(1);

        Config::set('app.env', 'local');
        $job = factory(RobotOrderJob::class)->create();
        $job->state = RobotOrderJob::STATE_HOLD;
        $job->save();

        $btask = BTaskRobotOrderJobCancel::makeNew([$job->id], $user, ['isHold' => false]);
        $target = null;
        $this->expectExceptionMessage('作业取消被拒绝：' . $job->id);
        $this->invokePrivateMethod($btask, 'doJob', [$job->id, &$target]);
    }

    /**
     * CANCELREJECT from Processing 失败
     * @test
     * @group Unit/Services
     */
    public function testDoJobCancelRejectFromProcessingFail()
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

        $btask = BTaskRobotOrderJobCancel::makeNew([$job->id], $user, ['isHold' => false]);
        $target = null;
        $this->expectExceptionMessage('作业取消被拒绝：' . $job->id);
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
        $job->state = RobotOrderJob::STATE_CANCELING_FROM_ACCEPT;
        $job->save();

        $btask = BTaskRobotOrderJobCancel::makeNew([$job->id], $user, ['isHold' => false]);
        $target = null;
        $this->expectExceptionMessage('作业取消超时失败：' . $job->id);
        $this->invokePrivateMethod($btask, 'doJob', [$job->id, &$target]);
    }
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
