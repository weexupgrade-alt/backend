<?php

namespace Tests\Commands\Sys\Hybrid;

use App\Console\Commands\Sys\Hybrid\HybridOrderJobsTimeout;
use App\Models\HybridPickingOrderJob;
use App\Services\Internal\Notify\Feishu;
use App\Warehouse;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Tests\old\TestCase;

class HybridOrderJobsTimeoutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // 创建一个支持机器人服务的仓库
        $warehouse = Warehouse::query()->find(1);
        if ($warehouse) {
            $warehouse->update([
                'has_hybrid_picking' => true,
                'active' => true,
                'currency' => 'USD',
            ]);
        } else {
            factory(Warehouse::class)->create([
                'id' => 1,
                'has_hybrid_picking' => true,
                'active' => true,
                'currency' => 'USD',
            ]);
        }
    }

    /**
     * 测试没有超时作业时的情况
     */
    public function testNoTimeoutJobs()
    {
        // 创建一个未超时的 SORTED 状态作业
        factory(HybridPickingOrderJob::class)->create([
            'state' => HybridPickingOrderJob::STATE_SORTED,
            'updated_at' => Carbon::now()->subHours(6), // 6小时前，未超时
        ]);

        // 创建一个超时但状态不是 SORTED 的作业
        factory(HybridPickingOrderJob::class)->create([
            'state' => HybridPickingOrderJob::STATE_PROCESSING,
            'updated_at' => Carbon::now()->subHours(10), // 10小时前，已超时但状态不对
        ]);

        // 执行命令
        $exitCode = Artisan::call('hybrid:order-jobs-timeout');

        $this->assertEquals(0, $exitCode);
    }

    /**
     * 测试有一个超时作业时的情况
     */
    public function testSingleTimeoutJob()
    {
        // 创建一个超时的 SORTED 状态作业
        factory(HybridPickingOrderJob::class)->create([
            'state' => HybridPickingOrderJob::STATE_SORTED,
            'updated_at' => Carbon::now()->subHours(10), // 10小时前，已超时
        ]);

        // 验证超时作业数量
        $timeoutJobsCount = HybridPickingOrderJob::query()
            ->where('state', HybridPickingOrderJob::STATE_SORTED)
            ->where('updated_at', '<', Carbon::now()->subHours(HybridOrderJobsTimeout::TIMEOUT_HOUR_THRESHOLD))
            ->count();

        $this->assertEquals(1, $timeoutJobsCount);

        // 执行命令
        $exitCode = Artisan::call('hybrid:order-jobs-timeout');

        $this->assertEquals(0, $exitCode);
    }

    /**
     * 测试有多个超时作业时的情况
     */
    public function testMultipleTimeoutJobs()
    {
        // 创建多个超时的 SORTED 状态作业
        factory(HybridPickingOrderJob::class, 3)->create([
            'state' => HybridPickingOrderJob::STATE_SORTED,
            'updated_at' => Carbon::now()->subHours(12), // 12小时前，已超时
        ]);

        // 创建一个未超时的作业
        factory(HybridPickingOrderJob::class)->create([
            'state' => HybridPickingOrderJob::STATE_SORTED,
            'updated_at' => Carbon::now()->subHours(6), // 6小时前，未超时
        ]);

        // 验证超时作业数量
        $timeoutJobsCount = HybridPickingOrderJob::query()
            ->where('state', HybridPickingOrderJob::STATE_SORTED)
            ->where('updated_at', '<', Carbon::now()->subHours(HybridOrderJobsTimeout::TIMEOUT_HOUR_THRESHOLD))
            ->count();

        $this->assertEquals(3, $timeoutJobsCount);

        $this->mock(Feishu::class, function ($mock) {
            $mock->shouldReceive('sendNotifyText')->withAnyArgs();
        });
        // 执行命令
        $exitCode = Artisan::call('hybrid:order-jobs-timeout');

        $this->assertEquals(0, $exitCode);
    }

    /**
     * 测试边界情况：恰好8小时的作业
     */
    public function testExactlyEightHoursJob()
    {
        // 创建一个恰好8小时的 SORTED 状态作业
        factory(HybridPickingOrderJob::class)->create([
            'state' => HybridPickingOrderJob::STATE_SORTED,
            'updated_at' => Carbon::now()->subHours(8), // 恰好8小时前
        ]);

        // 执行命令
        $exitCode = Artisan::call('hybrid:order-jobs-timeout');

        $this->assertEquals(0, $exitCode);
    }

    /**
     * 测试边界情况：超过8小时1分钟的作业
     */
    public function testJustOverEightHoursJob()
    {
        // 创建一个超过8小时1分钟的 SORTED 状态作业
        factory(HybridPickingOrderJob::class)->create([
            'state' => HybridPickingOrderJob::STATE_SORTED,
            'updated_at' => Carbon::now()->subHours(8)->subMinute(1), // 8小时1分钟前
        ]);

        // 验证超时作业数量
        $timeoutJobsCount = HybridPickingOrderJob::query()
            ->where('state', HybridPickingOrderJob::STATE_SORTED)
            ->where('updated_at', '<', Carbon::now()->subHours(HybridOrderJobsTimeout::TIMEOUT_HOUR_THRESHOLD))
            ->count();

        $this->assertEquals(1, $timeoutJobsCount);

        // 执行命令
        $exitCode = Artisan::call('hybrid:order-jobs-timeout');

        $this->assertEquals(0, $exitCode);
    }

    /**
     * 测试软删除的作业不会被统计
     */
    public function testSoftDeletedJobsNotCounted()
    {
        // 创建一个超时的 SORTED 状态作业，然后软删除
        $job = factory(HybridPickingOrderJob::class)->create([
            'state' => HybridPickingOrderJob::STATE_SORTED,
            'updated_at' => Carbon::now()->subHours(10),
        ]);
        $job->delete(); // 软删除

        // 创建一个正常的超时作业
        factory(HybridPickingOrderJob::class)->create([
            'state' => HybridPickingOrderJob::STATE_SORTED,
            'updated_at' => Carbon::now()->subHours(10),
        ]);

        // 验证超时作业数量，软删除的不应该被统计
        $timeoutJobsCount = HybridPickingOrderJob::query()
            ->where('state', HybridPickingOrderJob::STATE_SORTED)
            ->where('updated_at', '<', Carbon::now()->subHours(HybridOrderJobsTimeout::TIMEOUT_HOUR_THRESHOLD))
            ->count();

        $this->assertEquals(1, $timeoutJobsCount);

        // 执行命令
        $exitCode = Artisan::call('hybrid:order-jobs-timeout');

        $this->assertEquals(0, $exitCode);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
    }
}
