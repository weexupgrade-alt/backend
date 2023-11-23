<?php

namespace Tests\Services\BackendTask;

use App\AdminUser;
use Tests\FeatureTestCase;
use Mockery\MockInterface;
use App\Models\RobotEventLog;
use App\Models\RobotPutawayJob;
use App\Exceptions\LogicException;
use App\Models\RobotPutawayJobTask;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use App\Services\BackendTask\BTaskRobotWarehouseEntryPutawayJobConfirm;
use Illuminate\Foundation\Testing\WithFaker;

class BTaskRobotWarehouseEntryPutawayJobConfirmTest extends FeatureTestCase
{
    use WithFaker;
    use DatabaseTransactions;

    public function testvalidTargetsQuery()
    {
        $query = RobotPutawayJob::query();
        $result = BTaskRobotWarehouseEntryPutawayJobConfirm::validTargetsQuery($query);
        $this->assertEquals('', $result);
    }

    public function testDoJobFail()
    {
        $targetId = 0;
        $target = null;
        $btask = new FakeRobotWarehouseEntryPutawayJobConfirm();
        $this->expectExceptionMessage('未找到任务:' . $targetId);
        $btask->doJobTest($targetId, $target);
    }
    public function testDoJobSuccess()
    {
        $this->mockUserPanel([]);
        $requestId = $this->faker->randomNumber();
        $this->mock('robotService', function (MockInterface $mock) use ($requestId) {
            $mock->shouldReceive('putawayJob')->withAnyArgs()->andReturn([
                'RequestId' => $requestId
            ]);
        });
        $this->seed(AdminUserSeeder::class);
        $user = AdminUser::find(1);
        $task = factory(RobotPutawayJobTask::class)->create();
        $job = $task->job;
        factory(RobotEventLog::class)->create([
            'jobable_id' => $job->id,
            'jobable_type' => RobotPutawayJob::class,
            'event_name' => 'ACCEPT',
            'request_id' => $requestId
        ]);
        $targetId = $job->id;
        $target = null;
        $btask = BTaskRobotWarehouseEntryPutawayJobConfirm::makeNew([$targetId], $user);
        $this->setPrivateValue($btask, 'sleepTime', 0);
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
        $task = factory(RobotPutawayJobTask::class)->create();
        $job = $task->job;
        $targetId = $job->id;
        $target = null;
        $btask = BTaskRobotWarehouseEntryPutawayJobConfirm::makeNew([$targetId], $user);
        $this->expectExceptionMessage('测试异常');
        $this->invokePrivateMethod($btask, 'doJob', [$targetId, &$target]);
    }
    public function testDoJobFailWithRejectException()
    {
        $this->mockUserPanel([]);
        $requestId = $this->faker->randomNumber();
        $this->mock('robotService', function (MockInterface $mock) use ($requestId) {
            $mock->shouldReceive('putawayJob')->withAnyArgs()->andReturn([
                'RequestId' => $requestId
            ]);
        });
        $this->seed(AdminUserSeeder::class);
        $user = AdminUser::find(1);
        $task = factory(RobotPutawayJobTask::class)->create();
        $job = $task->job;
        factory(RobotEventLog::class)->create([
            'jobable_id' => $job->id,
            'jobable_type' => RobotPutawayJob::class,
            'event_name' => 'REJECT',
            'request_id' => $requestId
        ]);
        $targetId = $job->id;
        $target = null;
        $btask = BTaskRobotWarehouseEntryPutawayJobConfirm::makeNew([$targetId], $user);
        $this->setPrivateValue($btask, 'sleepTime', 0);
        $this->expectExceptionMessage('上架任务被拒绝');
        $this->invokePrivateMethod($btask, 'doJob', [$targetId, &$target]);
    }
    public function testDoJobFailWithTimeoutException()
    {
        $this->mockUserPanel([]);
        $this->mock('robotService', function (MockInterface $mock) {
            $mock->shouldReceive('putawayJob')->withAnyArgs()->andReturn([]);
        });
        $this->seed(AdminUserSeeder::class);
        $user = AdminUser::find(1);
        $task = factory(RobotPutawayJobTask::class)->create();
        $job = $task->job;
        $targetId = $job->id;
        $target = null;
        $btask = BTaskRobotWarehouseEntryPutawayJobConfirm::makeNew([$targetId], $user);
        $this->setPrivateValue($btask, 'retryTimes', 0);
        $this->expectExceptionMessage('任务超时');
        $this->invokePrivateMethod($btask, 'doJob', [$targetId, &$target]);
    }
}
// @codingStandardsIgnoreStart
class FakeRobotWarehouseEntryPutawayJobConfirm extends BTaskRobotWarehouseEntryPutawayJobConfirm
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
