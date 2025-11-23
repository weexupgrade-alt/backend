<?php

namespace Tests\Feature\Console\Commands\Sys\Robot;

use App\Console\Commands\Sys\Robot\RobotOrderJobsTimeout;
use App\Models\RobotOrderJob;
use App\Services\Internal\Notify\Feishu;
use App\Warehouse;
use Carbon\Carbon;
use Illuminate\Support\Facades\Artisan;
use Tests\FeatureTestCase;

class RobotOrderJobsTimeoutTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
        // 创建一个支持机器人服务的仓库，如果 Seeder 已经创建则更新状态
        $warehouse = Warehouse::query()->find(1);
        if ($warehouse) {
            $warehouse->update([
                'has_robot_service' => true,
                'active' => true,
                'currency' => 'USD',
            ]);
        } else {
            factory(Warehouse::class)->create([
                'id' => 1,
                'has_robot_service' => true,
                'active' => true,
                'currency' => 'USD',
            ]);
        }
    }

    /**
     * 测试没有超时作业时的情况
     */
    public function testHandleWhenNoTimeoutJobs()
    {
        // 创建一个未超时的 SORTED 状态作业
        factory(RobotOrderJob::class)->create([
            'state' => RobotOrderJob::STATE_SORTED,
            'updated_at' => Carbon::now()->subHours(6), // 6小时前，未超时
        ]);

        // 创建一个超时但状态不是 SORTED 的作业
        factory(RobotOrderJob::class)->create([
            'state' => RobotOrderJob::STATE_PROCESSING,
            'updated_at' => Carbon::now()->subHours(10), // 10小时前，已超时但状态不对
        ]);

        // 执行命令
        $exitCode = Artisan::call('robot:order-jobs-timeout');

        $this->assertEquals(0, $exitCode);
    }

    /**
     * 测试有一个超时作业时的情况
     */
    public function testHandleWhenSingleTimeoutJob()
    {
        // 创建一个超时的 SORTED 状态作业
        factory(RobotOrderJob::class)->create([
            'state' => RobotOrderJob::STATE_SORTED,
            'updated_at' => Carbon::now()->subHours(10), // 10小时前，已超时
        ]);

        // 验证超时作业数量
        $timeoutJobsCount = RobotOrderJob::query()
            ->where('state', RobotOrderJob::STATE_SORTED)
            ->where('updated_at', '<', Carbon::now()->subHours(RobotOrderJobsTimeout::TIMEOUT_HOUR_THRESHOLD))
            ->count();

        $this->assertEquals(1, $timeoutJobsCount);

        // 执行命令
        $exitCode = Artisan::call('robot:order-jobs-timeout');

        $this->assertEquals(0, $exitCode);
    }

    /**
     * 测试有多个超时作业时的情况
     */
    public function testHandleWhenMultipleTimeoutJobs()
    {
        // 创建多个超时的 SORTED 状态作业
        factory(RobotOrderJob::class, 3)->create([
            'state' => RobotOrderJob::STATE_SORTED,
            'updated_at' => Carbon::now()->subHours(12), // 12小时前，已超时
        ]);

        // 创建一个未超时的作业
        factory(RobotOrderJob::class)->create([
            'state' => RobotOrderJob::STATE_SORTED,
            'updated_at' => Carbon::now()->subHours(6), // 6小时前，未超时
        ]);

        // 验证超时作业数量
        $timeoutJobsCount = RobotOrderJob::query()
            ->where('state', RobotOrderJob::STATE_SORTED)
            ->where('updated_at', '<', Carbon::now()->subHours(RobotOrderJobsTimeout::TIMEOUT_HOUR_THRESHOLD))
            ->count();

        $this->assertEquals(3, $timeoutJobsCount);

        $this->mock(Feishu::class, function ($mock) {
            $mock->shouldReceive('sendNotifyText')->withAnyArgs();
        });
        // 执行命令
        $exitCode = Artisan::call('robot:order-jobs-timeout');

        $this->assertEquals(0, $exitCode);
    }

    /**
     * 测试边界情况：恰好8小时的作业
     */
    public function testHandleWhenExactlyEightHoursJob()
    {
        // 创建一个恰好8小时的 SORTED 状态作业
        factory(RobotOrderJob::class)->create([
            'state' => RobotOrderJob::STATE_SORTED,
            'updated_at' => Carbon::now()->subHours(8), // 恰好8小时前
        ]);

        // 执行命令
        $exitCode = Artisan::call('robot:order-jobs-timeout');

        $this->assertEquals(0, $exitCode);
    }

    /**
     * 测试边界情况：超过8小时1分钟的作业
     */
    public function testHandleWhenJustOverEightHoursJob()
    {
        // 创建一个超过8小时1分钟的 SORTED 状态作业
        factory(RobotOrderJob::class)->create([
            'state' => RobotOrderJob::STATE_SORTED,
            'updated_at' => Carbon::now()->subHours(8)->subMinute(1), // 8小时1分钟前
        ]);

        // 验证超时作业数量
        $timeoutJobsCount = RobotOrderJob::query()
            ->where('state', RobotOrderJob::STATE_SORTED)
            ->where('updated_at', '<', Carbon::now()->subHours(RobotOrderJobsTimeout::TIMEOUT_HOUR_THRESHOLD))
            ->count();

        $this->assertEquals(1, $timeoutJobsCount);

        // 执行命令
        $exitCode = Artisan::call('robot:order-jobs-timeout');

        $this->assertEquals(0, $exitCode);
    }

    /**
     * 测试软删除的作业不会被统计
     */
    public function testHandleWhenSoftDeletedJobsNotCounted()
    {
        // 创建一个超时的 SORTED 状态作业，然后软删除
        $job = factory(RobotOrderJob::class)->create([
            'state' => RobotOrderJob::STATE_SORTED,
            'updated_at' => Carbon::now()->subHours(10),
        ]);
        $job->delete(); // 软删除

        // 创建一个正常的超时作业
        factory(RobotOrderJob::class)->create([
            'state' => RobotOrderJob::STATE_SORTED,
            'updated_at' => Carbon::now()->subHours(10),
        ]);

        // 验证超时作业数量，软删除的不应该被统计
        $timeoutJobsCount = RobotOrderJob::query()
            ->where('state', RobotOrderJob::STATE_SORTED)
            ->where('updated_at', '<', Carbon::now()->subHours(RobotOrderJobsTimeout::TIMEOUT_HOUR_THRESHOLD))
            ->count();

        $this->assertEquals(1, $timeoutJobsCount);

        // 执行命令
        $exitCode = Artisan::call('robot:order-jobs-timeout');

        $this->assertEquals(0, $exitCode);
    }
    public function tearDown(): void
    {
        parent::tearDown();
    }
}
