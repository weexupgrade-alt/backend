<?php

namespace Tests\old\Unit\Services\BackendTask;

use App\AdminUser;
use App\Models\RobotEventLog;
use App\Models\RobotPutawayJob;
use App\Services\Business\BackendTask\BTaskRobotWarehouseEntryPutawayJobCancel;
use Database\Seeders\TestingSeeder;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Mockery\MockInterface;
use Tests\old\FeatureTestCase;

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
    public function testDoJobSuccess()
    {
        $this->mockUserPanel([]);
        $this->mock('robotService', function (MockInterface $mock) {
            $mock->shouldReceive('putawayJob')->withAnyArgs()->andReturn([]);
        });
        $this->seed(TestingSeeder::class);
        $user = AdminUser::find(1);
        $job = factory(RobotPutawayJob::class)->create();
        $job->state = RobotPutawayJob::STATE_ACCEPT;
        $job->save();
        $eventId = $job->cancelJob();
        $event = RobotEventLog::find($eventId);
        factory(RobotEventLog::class)->create([
            'jobable_id' => $job->id,
            'jobable_type' => RobotPutawayJob::class,
            'event_name' => 'CANCELCOMPLETE',
            'request_id' => $event->request_id,
            'originator' => 'LOCUS'
        ]);
        $targetId = $job->id;
        $target = null;
        $btask = BTaskRobotWarehouseEntryPutawayJobCancel::makeNew(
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
        $job = factory(RobotPutawayJob::class)->create();
        $job->state = RobotPutawayJob::STATE_ACCEPT;
        $job->save();
        $eventId = $job->cancelJob();
        $targetId = $job->id;
        $target = null;
        $btask = BTaskRobotWarehouseEntryPutawayJobCancel::makeNew(
            [$targetId],
            $user,
            ['eventlogs' => [$job->id => $eventId] ]
        );
        $this->expectExceptionMessage('连接超时');
        $this->invokePrivateMethod($btask, 'doJob', [$targetId, &$target]);
    }
    public function testDoJobFailWithRejectedException()
    {
        $this->mockUserPanel([]);
        $this->mock('robotService', function (MockInterface $mock) {
            $mock->shouldReceive('putawayJob')->withAnyArgs()->andReturn([]);
        });
        $this->seed(TestingSeeder::class);
        $user = AdminUser::find(1);
        $job = factory(RobotPutawayJob::class)->create();
        $job->state = RobotPutawayJob::STATE_ACCEPT;
        $job->save();
        $eventId = $job->cancelJob();
        $event = RobotEventLog::find($eventId);
        factory(RobotEventLog::class)->create([
            'jobable_id' => $job->id,
            'jobable_type' => RobotPutawayJob::class,
            'event_name' => 'CANCELREJECT',
            'request_id' => $event->request_id,
            'originator' => 'LOCUS'
        ]);
        $targetId = $job->id;
        $target = null;
        $btask = BTaskRobotWarehouseEntryPutawayJobCancel::makeNew(
            [$targetId],
            $user,
            ['eventlogs' => [$job->id => $eventId] ]
        );
        $this->setPrivateValue($btask, 'sleepTime', 0);
        $this->expectExceptionMessage('作业取消被拒绝');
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
        $job = factory(RobotPutawayJob::class)->create();
        $job->state = RobotPutawayJob::STATE_ACCEPT;
        $job->save();
        $eventId = $job->cancelJob();
        $targetId = $job->id;
        $target = null;
        $btask = BTaskRobotWarehouseEntryPutawayJobCancel::makeNew(
            [$targetId],
            $user,
            ['eventlogs' => [$job->id => $eventId] ]
        );
        $this->setPrivateValue($btask, 'retryTimes', 0);
        $this->expectExceptionMessage('作业取消超时失败');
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
