<?php

namespace Tests\old\Unit\Services\BackendTask;

use App\AdminUser;
use App\Models\RobotEventLog;
use App\Models\RobotPutawayJob;
use App\Models\RobotPutawayJobTask;
use App\Services\Business\BackendTask\BTaskRobotWarehouseEntryPutawayJobConfirm;
use Database\Seeders\TestingSeeder;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Mockery\MockInterface;
use Tests\old\FeatureTestCase;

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

    public function testDoJobSuccess()
    {
        $this->mockUserPanel([]);
        $this->mock('robotService', function (MockInterface $mock) {
            $mock->shouldReceive('putawayJob')->withAnyArgs()->andReturn([]);
        });
        $this->seed(TestingSeeder::class);
        $user = AdminUser::find(1);
        $task = factory(RobotPutawayJobTask::class)->create();
        $job = $task->job;
        $eventId = $job->confirmJob();
        $event = RobotEventLog::find($eventId);
        factory(RobotEventLog::class)->create([
            'jobable_id' => $job->id,
            'jobable_type' => RobotPutawayJob::class,
            'event_name' => 'ACCEPT',
            'request_id' => $event->request_id,
            'originator' => 'LOCUS'
        ]);
        $targetId = $job->id;
        $target = null;
        $btask = BTaskRobotWarehouseEntryPutawayJobConfirm::makeNew(
            [$targetId],
            $user,
            ['eventlogs' => [$job->id => $eventId] ]
        );
        $this->setPrivateValue($btask, 'sleepTime', 0);
        $res = $this->invokePrivateMethod($btask, 'doJob', [$targetId, &$target]);
        $this->assertEquals(1, $res);
    }
    public function testDoJobFailWithException()
    {
        $this->mockUserPanel([]);
        $this->mock('robotService', function (MockInterface $mock) {
            $mock->shouldReceive('putawayJob')->withAnyArgs()->andThrowExceptions([
                new ConnectException('连接超时', new Request('GET', 'http://uri.to.locus'))
            ]);
        });
        $this->seed(TestingSeeder::class);
        $user = AdminUser::find(1);
        $task = factory(RobotPutawayJobTask::class)->create();
        $job = $task->job;
        $targetId = $job->id;
        $target = null;
        $eventId = $job->confirmJob();
        $btask = BTaskRobotWarehouseEntryPutawayJobConfirm::makeNew(
            [$targetId],
            $user,
            ['eventlogs' => [$job->id => $eventId] ]
        );
        $this->expectExceptionMessage('连接超时');
        $this->invokePrivateMethod($btask, 'doJob', [$targetId, &$target]);
    }
    public function testDoJobFailWithRejectException()
    {
        $this->mockUserPanel([]);
        $this->mock('robotService', function (MockInterface $mock) {
            $mock->shouldReceive('putawayJob')->withAnyArgs()->andReturn([]);
        });
        $this->seed(TestingSeeder::class);
        $user = AdminUser::find(1);
        $task = factory(RobotPutawayJobTask::class)->create();
        $job = $task->job;
        $eventId = $job->confirmJob();
        $event = RobotEventLog::find($eventId);
        factory(RobotEventLog::class)->create([
            'jobable_id' => $job->id,
            'jobable_type' => RobotPutawayJob::class,
            'event_name' => 'REJECT',
            'request_id' => $event->request_id,
            'originator' => 'LOCUS'
        ]);
        $targetId = $job->id;
        $target = null;
        $btask = BTaskRobotWarehouseEntryPutawayJobConfirm::makeNew(
            [$targetId],
            $user,
            ['eventlogs' => [$job->id => $eventId] ]
        );
        $this->setPrivateValue($btask, 'sleepTime', 0);
        $this->expectExceptionMessage('作业被拒绝');
        $this->invokePrivateMethod($btask, 'doJob', [$targetId, &$target]);
    }
    public function testDoJobFailWithTimeoutException()
    {
        $this->mockUserPanel([]);
        $this->mock('robotService', function (MockInterface $mock) {
            $mock->shouldReceive('putawayJob')->withAnyArgs()->andReturn([]);
        });
        $this->seed(TestingSeeder::class);
        $user = AdminUser::find(1);
        $task = factory(RobotPutawayJobTask::class)->create();
        $job = $task->job;
        $eventId = $job->confirmJob();
        $targetId = $job->id;
        $target = null;
        $btask = BTaskRobotWarehouseEntryPutawayJobConfirm::makeNew(
            [$targetId],
            $user,
            ['eventlogs' => [$job->id => $eventId] ]
        );
        $this->setPrivateValue($btask, 'retryTimes', 0);
        $this->expectExceptionMessage('作业超时失败');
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
