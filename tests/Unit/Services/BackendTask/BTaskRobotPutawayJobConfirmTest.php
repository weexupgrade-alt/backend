<?php

namespace Tests\Services\BackendTask;

use App\AdminUser;
use Tests\FeatureTestCase;
use Mockery\MockInterface;
use App\Models\RobotPutawayJob;
use App\Exceptions\LogicException;
use App\Models\RobotPutawayJobTask;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use App\Services\BackendTask\BTaskRobotPutawayJobConfirm;

class BTaskRobotPutawayJobConfirmTest extends FeatureTestCase
{
    use DatabaseTransactions;

    public function testvalidTargetsQuery()
    {
        $query = RobotPutawayJob::query();
        $result = BTaskRobotPutawayJobConfirm::validTargetsQuery($query);
        $this->assertEquals('', $result);
    }

    public function testDoJobFail()
    {
        $targetId = 0;
        $target = null;
        $btask = new FakeRobotPutawayJobConfirm();
        $this->expectExceptionMessage('未找到任务:' . $targetId);
        $btask->doJobTest($targetId, $target);
    }
    public function testDoJobSuccess()
    {
        $this->mockUserPanel([]);
        $this->mock('robotService', function (MockInterface $mock) {
            $mock->shouldReceive('putawayJob')->withAnyArgs()->andReturn([]);
        });
        $this->seed(AdminUserSeeder::class);
        $user = AdminUser::find(1);
        $task = factory(RobotPutawayJobTask::class)->create();
        $targetId = $task->job->id;
        $target = null;
        $btask = BTaskRobotPutawayJobConfirm::makeNew([$targetId], $user);
        $res = $this->invokePrivateMethod($btask, 'doJob', [$targetId, &$target]);
        $this->assertEquals(1, $res);
    }
    public function testDoJobFailWithException()
    {
        $this->mockUserPanel([]);
        $this->mock('robotService', function (MockInterface $mock) {
            $mock->shouldReceive('putawayJob')->withAnyArgs()->andThrowExceptions(
                [ new LogicException('测试异常')]
            );
        });
        $this->seed(AdminUserSeeder::class);
        $user = AdminUser::find(1);
        $job = factory(RobotPutawayJob::class)->create();
        $targetId = $job->id;
        $target = null;
        $btask = BTaskRobotPutawayJobConfirm::makeNew([$targetId], $user);
        $this->expectException(LogicException::class);
        $this->invokePrivateMethod($btask, 'doJob', [$targetId, &$target]);
    }
}
// @codingStandardsIgnoreStart
class FakeRobotPutawayJobConfirm extends BTaskRobotPutawayJobConfirm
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
