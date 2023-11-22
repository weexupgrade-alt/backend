<?php

namespace Tests\Services\BackendTask;

use App\AdminUser;
use Tests\FeatureTestCase;
use Mockery\MockInterface;
use App\Models\RobotPutawayJob;
use App\Exceptions\LogicException;
use App\Models\RobotEventLog;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use App\Services\BackendTask\BTaskRobotWarehouseEntryPutawayJobCancel;

class BTaskRobotWarehouseEntryPutawayJobCancelTest extends FeatureTestCase
{
    use WithFaker;
    use DatabaseTransactions;

    public function testvalidTargetsQuery()
    {
        $query = RobotPutawayJob::query();
        $result = BTaskRobotWarehouseEntryPutawayJobCancel::validTargetsQuery($query);
        $this->assertEquals('', $result);
    }

    public function testDoJobFail()
    {
        $targetId = 0;
        $target = null;
        $btask = new FakeRobotWarehouseEntryPutawayJobCancel();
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
        $job = factory(RobotPutawayJob::class)->create();
        factory(RobotEventLog::class)->create([
            'jobable_id' => $job->id,
            'jobable_type' => RobotPutawayJob::class,
            'event_name' => 'CANCELCOMPLETE',
            'request_id' => $requestId
        ]);
        $targetId = $job->id;
        $target = null;
        $btask = BTaskRobotWarehouseEntryPutawayJobCancel::makeNew([$targetId], $user);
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
        $job = factory(RobotPutawayJob::class)->create();
        $targetId = $job->id;
        $target = null;
        $btask = BTaskRobotWarehouseEntryPutawayJobCancel::makeNew([$targetId], $user);
        $this->expectExceptionMessage('测试异常');
        $this->invokePrivateMethod($btask, 'doJob', [$targetId, &$target]);
    }
    public function testDoJobFailWithRejectedException()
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
        $job = factory(RobotPutawayJob::class)->create();
        factory(RobotEventLog::class)->create([
            'jobable_id' => $job->id,
            'jobable_type' => RobotPutawayJob::class,
            'event_name' => 'CANCELREJECT',
            'request_id' => $requestId
        ]);
        $targetId = $job->id;
        $target = null;
        $btask = BTaskRobotWarehouseEntryPutawayJobCancel::makeNew([$targetId], $user);
        $this->setPrivateValue($btask, 'sleepTime', 0);
        $this->expectExceptionMessage('取消任务被拒绝');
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
        $job = factory(RobotPutawayJob::class)->create();
        $targetId = $job->id;
        $target = null;
        $btask = BTaskRobotWarehouseEntryPutawayJobCancel::makeNew([$targetId], $user);
        $this->setPrivateValue($btask, 'retryTimes', 0);
        $this->expectExceptionMessage('任务超时');
        $this->invokePrivateMethod($btask, 'doJob', [$targetId, &$target]);
    }
}
// @codingStandardsIgnoreStart
class FakeRobotWarehouseEntryPutawayJobCancel extends BTaskRobotWarehouseEntryPutawayJobCancel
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
