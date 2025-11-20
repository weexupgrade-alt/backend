<?php

namespace Tests\Feature\Console\Commands\Sys\Temu\Statistics;

use App\Console\Commands\Sys\Temu\Statistics\RoughStatistics;
use App\Models\Temu\TemuQueryBatchOrderList;
use App\Models\Temu\TemuQueryCustomerLabelBatchOrderList;
use App\Models\TemuSkuMap;
use ReflectionException;
use ReflectionMethod;
use Tests\FeatureTestCase;

// @codingStandardsIgnoreStart
class RoughStatisticsTest extends FeatureTestCase
{
    public function setUp(): void
    {
        parent::setUp();
    }


    /**
     * @desc 测试命令是否可以正常执行
     * @return void
     */
    public function testHandleWhenRoughStatisticsCommand()
    {
        $this->artisan('sys:temu:stat:rough-statistics')
            ->assertExitCode(0);
    }

    /**
     * @throws ReflectionException
     */
    public function testHandleWhenGetYesterdayRegisterUser()
    {
        factory(TemuSkuMap::class)->create(['created_at' => now()->subDay()]);

        $command = new RoughStatistics();
        $reflection = new ReflectionMethod(RoughStatistics::class, 'getYesterdayRegisterUser');
        $reflection->setAccessible(true);
        $result = $reflection->invoke($command);

        $this->assertStringContainsString('注册用户数', $result['log']);
        $this->assertStringContainsString(now()->subDay()->format('Y-m-d'), $result['log']);
        $this->assertStringContainsString('1', $result['log']);
    }

    /**
     * @throws ReflectionException
     */
    public function testHandleWhenGetYesterdayOutBoundOrder()
    {
        factory(TemuQueryBatchOrderList::class)->create(['created_at' => now()->subDay()]);
        $shipped = factory(TemuQueryBatchOrderList::class, 3)->create(
            ['updated_at' => now()->subDay()]
        );
        // 更新状态为已发货
        $shipped->each(function (TemuQueryBatchOrderList $item) {
            $item->state = TemuQueryBatchOrderList::STATE_SHIPPED;
            // 让laravel不自动更新updated_at以及created_at
            $item->timestamps = false;
            $item->updated_at = now()->subDay();
            $item->save();
        });

        $command = new RoughStatistics();
        $reflection = new ReflectionMethod(RoughStatistics::class, 'getYesterdayOutBoundOrder');
        $reflection->setAccessible(true);
        $result = $reflection->invoke($command);


        $this->assertStringContainsString('创建小包订单数', $result['log']);
        $this->assertStringContainsString('1', $result['log']);
        $this->assertStringContainsString('3', $result['log']);
    }

    /**
     * @throws ReflectionException
     */
    public function testHandleWhenGetYesterdayBulkOutBoundOrder()
    {
        factory(TemuQueryCustomerLabelBatchOrderList::class)->create(['created_at' => now()->subDay()]);
        $shipped = factory(TemuQueryCustomerLabelBatchOrderList::class, 3)->create(['updated_at' => now()->subDay()]);
        // 更新状态为已发货
        $shipped->each(function (TemuQueryCustomerLabelBatchOrderList $item) {
            $item->state = TemuQueryCustomerLabelBatchOrderList::STATE_SHIPPED;
            // 让laravel不自动更新updated_at以及created_at
            $item->timestamps = false;
            $item->updated_at = now()->subDay();
            $item->save();
        });
        // assertDatabaseHas

        $command = new RoughStatistics();
        $reflection = new ReflectionMethod(RoughStatistics::class, 'getYesterdayBulkOutBoundOrder');
        $reflection->setAccessible(true);
        $result = $reflection->invoke($command);

        $this->assertStringContainsString('创建三方面单订单数', $result['log']);
        $this->assertStringContainsString('1', $result['log']);
        $this->assertStringContainsString('3', $result['log']);
    }
}

// @codingStandardsIgnoreEnd
