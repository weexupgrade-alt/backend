<?php

namespace Tests\Feature\Models;

use Carbon\Carbon;
use Mockery\MockInterface;
use Tests\FeatureTestCase;
use GuzzleHttp\Psr7\Request;
use App\Models\RobotPutawayJob;
use App\Exceptions\LogicException;
use App\Models\RobotPutawayJobTask;
use Database\Seeders\TestingSeeder;
use GuzzleHttp\Exception\ConnectException;

class RobotPutawayJobTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }
    /**
     * 测试创建时获取料箱编码
     * @group Robots
     */
    public function testCreatingWithNullTote()
    {
        $this->expectExceptionMessage('没有找到料箱');
        RobotPutawayJob::create([
            'warehouse_id' => 1,
            'admin_id' => 1,
            'tote_id' => 1,
            'job_data' => Carbon::now()
        ]);
    }
    /**
     * 测试提交上架任务成功
     * @group Robots
     */
    public function testConfirmPutawayJobSuccess()
    {
        $this->mock('robotService', function (MockInterface $mock) {
            $mock->shouldReceive('putawayJob')->withAnyArgs()->andReturn([]);
        });
        $task = factory(RobotPutawayJobTask::class)->create();
        $job = $task->job;
        $job->confirmJob();
        $this->assertEquals(RobotPutawayJob::STATE_PROCESSING, $job->refresh()->currentState());
        $this->assertEquals(RobotPutawayJobTask::STATE_PROCESSING, $task->refresh()->currentState());
    }
    /**
     * 测试提交上架任务失败 - 连接超时
     * @group Robots
     */
    public function testConfirmPutawayJobFail()
    {
        $this->mock('robotService', function (MockInterface $mock) {
            $mock->shouldReceive('putawayJob')->withAnyArgs()->andThrowExceptions(
                [
                    new ConnectException('连接超时', new Request('GET', 'http://uri.to.locus'))
                ]
            );
        });
        $task = factory(RobotPutawayJobTask::class)->create();
        $job = $task->job;
        $this->expectException(ConnectException::class);
        $job->confirmJob();
        $this->assertEquals(RobotPutawayJob::STATE_CREATED, $job->refresh()->currentState());
        $this->assertEquals(RobotPutawayJobTask::STATE_CREATED, $task->refresh()->currentState());
    }
    /**
     * 测试提交上架任务失败 - 没有子任务
     * @group Robots
     */
    public function testConfirmPutawayJobWithNullTaskFail()
    {
        $this->mock('robotService', function (MockInterface $mock) {
            $mock->shouldReceive('putawayJob')->withAnyArgs();
        });
        $job = factory(RobotPutawayJob::class)->create();
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('没有找到关联的子任务');
        $job->confirmJob();
        $this->assertEquals(RobotPutawayJob::STATE_CREATED, $job->refresh()->currentState());
    }
    /**
     * 测试取消上架任务成功
     * @group Robots
     */
    public function testCancelPutawayJobSuccess()
    {
        $this->mock('robotService', function (MockInterface $mock) {
            $mock->shouldReceive('putawayJob')->withAnyArgs()->andReturn([]);
        });
        $task = factory(RobotPutawayJobTask::class)->create();
        $job = $task->job;
        $job->cancelJob();
        $this->expectNotToPerformAssertions();
    }
    /**
     * 测试拒绝上架任务成功
     * @group Robots
     */
    public function testRejectPutawayJobSuccess()
    {
        $this->mock('robotService', function (MockInterface $mock) {
            $mock->shouldReceive('putawayJob')->withAnyArgs()->andReturn([]);
        });
        $task = factory(RobotPutawayJobTask::class)->create();
        $job = $task->job;
        $job->rejectJob('TESTREASON');
        $this->expectNotToPerformAssertions();
    }
}
