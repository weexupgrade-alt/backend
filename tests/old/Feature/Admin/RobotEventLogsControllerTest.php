<?php

namespace Tests\Feature\Admin;

use App\Models\RobotEventLog;
use Carbon\Carbon;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\WithFaker;
use Illuminate\Support\Facades\Log;
use Tests\old\FeatureTestCase;

class RobotEventLogsControllerTest extends FeatureTestCase
{
    use WithFaker;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
    }

    /**
     * 获取机器人 eventLogs - 成功
     * @group Robots
     */
    public function testRobotEventLogsIndexSuccess()
    {
        $log = factory(RobotEventLog::class)->create();

        $query_list = [
            'jobable_id',
            'jobable_type',
            'event_name',
            'event_info',
            'request_id',
            'originator',
            'meta',
            'is_exception',
            'exception_code',
            'exception_reason',
            'event_result',
        ];
        foreach ($query_list as $key) {
            if ('jobable_type' == $key) {
                $log->{$key} = 'orderJob';
            }

            if ('meta' == $key) {
                $log->{$key} = 'a';
            }

            $response =  $this->adminSignIn()->get(
                route("admin.robot.event-logs.index", [$key => $log->{$key}]),
            );

            Log::info(route("admin.robot.event-logs.index", [$key => $log->{$key}]));
            Log::info($response->getContent());

            $response->assertStatus(200)
            ->assertSee($log->id);
        }

        // 测试时间查询
        $dateStart = Carbon::now()->subDays(1)->format('Y-m-d');
        $dateEnd = Carbon::now()->addDays(1)->format('Y-m-d');
        $this->adminSignIn()->get(
            route("admin.robot.event-logs.index", ['created_at' => $dateStart . ' - ' . $dateEnd]),
        )->assertStatus(200)
        ->assertSee($log->id);
    }

    /**
     * 获取机器人 eventLogs - 传 null
     * @group Robots
     */
    public function testRobotEventLogsIndexWithNull()
    {
        $query_list = [
            'event_name' => '',
            'event_info' => '',
            'meta' => '',
            'exception_code' => '',
            'exception_reason' => '',
            'event_result' => '',
        ];

        $response =  $this->adminSignIn()->get(
            route("admin.robot.event-logs.index", $query_list),
        );

        $response->assertStatus(200);
    }
}
