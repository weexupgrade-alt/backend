<?php

namespace Tests\Feature\Console\Commands\Sys\Robot;

use App\Models\RobotEventLog;
use App\Models\RobotPutawayJob;
use App\OutboundOrder;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Bus;
use Tests\FeatureTestCase;

class RetryRobotCallbackTest extends FeatureTestCase
{
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->mock("user_panel", function ($mock) {
            $mock->shouldReceive('pushUser')->withAnyArgs();
            $mock->shouldReceive('getUser')->withAnyArgs();
        });
    }

    /**
     * 重试机器人拣货回调 - 成功
     * @group Robots/Commands
     */
    public function testHandleWhenOrderJobCallbackSuccess()
    {
        Bus::fake();
        $robotEventLog = \factory(RobotEventLog::class)->create([
            'originator' => 'LOCUS'
        ]);
        $response = $this->artisan('robot:retry-callback --robotEventLogId=' . $robotEventLog->id);
        $response->expectsOutput($robotEventLog->id . ' - ' . $robotEventLog->jobable_type . ' - 回调重试已触发');
    }

    /**
     * 重试机器人上架回调 - 成功
     * @group Robots/Commands
     */
    public function testHandleWhenPutawayJobCallbackSuccess()
    {
        Bus::fake();
        $robotEventLog = \factory(RobotEventLog::class)->create([
            'jobable_id' => function () {
                return \factory(RobotPutawayJob::class)->create()->id;
            },
            'jobable_type'  => RobotPutawayJob::class,
            'originator' => 'LOCUS'
        ]);
        $response = $this->artisan('robot:retry-callback --robotEventLogId=' . $robotEventLog->id);
        $response->expectsOutput($robotEventLog->id . ' - ' . $robotEventLog->jobable_type . ' - 回调重试已触发');
    }

    /**
     * 重试机器人回调 不传 robotEventLogId - 失败
     * @group Robots/Commands
     */
    public function testHandleWhenWithOutRobotEventLogIdFail()
    {
        $response = $this->artisan('robot:retry-callback');
        $response->expectsOutput('robotEventLogId 必传');
    }

    /**
     * 重试机器人回调 没找到 robotEventLog - 失败
     * @group Robots/Commands
     */
    public function testHandleWhenNotFoundRobotEventLogFail()
    {
        $response = $this->artisan('robot:retry-callback --robotEventLogId=1234234324324');
        $response->expectsOutput('未找到对应的回调日志');
    }

    /**
     * 重试机器人回调 作业类型不正确 - 失败
     * @group Robots/Commands
     */
    public function testHandleWhenJobTypeErrorFail()
    {
        $robotEventLog = \factory(RobotEventLog::class)->create([
            'jobable_type'  => OutboundOrder::class,
            'originator' => 'LOCUS'
        ]);

        $response = $this->artisan('robot:retry-callback --robotEventLogId=' . $robotEventLog->id);
        $response->expectsOutput('作业类型不正确 - ' . $robotEventLog->jobable_type);
    }
}
