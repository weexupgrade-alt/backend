<?php

namespace Sys\Temu;

use App\Console\Commands\Sys\Temu\Statistics\RoughStatistics;
use App\Models\Temu\TemuQueryBatchOrderList;
use App\Models\Temu\TemuQueryBulkBatchOrderList;
use App\Models\TemuSkuMap;
use Illuminate\Console\OutputStyle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionException;
use ReflectionMethod;
use Symfony\Component\Console\Input\StringInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Tests\Unit\UnitTestCase;

class RoughStatisticsTest extends UnitTestCase
{
    use RefreshDatabase;

    public function testRoughStatistics()
    {
        $command = $this->getMockBuilder(RoughStatistics::class)
            ->onlyMethods(['getYesterdayRegisterUser', 'getYesterdayOutBoundOrder', 'getYesterdayBulkOutBoundOrder'])
            ->getMock();

        $command->expects($this->once())->method('getYesterdayRegisterUser')->willReturn('User data');
        $command->expects($this->once())->method('getYesterdayOutBoundOrder')->willReturn('OutBoundOrder data');
        $command->expects($this->once())->method('getYesterdayBulkOutBoundOrder')->willReturn('BulkOutBoundOrder data');

        $output = new BufferedOutput();
        $outputStyle = new OutputStyle(new StringInput(''), $output);
        $command->setOutput($outputStyle);

        $command->handle();

        $this->assertEquals("User dataOutBoundOrder dataBulkOutBoundOrder data\n", $output->fetch());
    }

    /**
     * @desc 测试命令是否可以正常执行
     * @return void
     */
    public function testRoughStatisticsCommand()
    {
        $this->artisan('sys:temu:stat:rough-statistics')
            ->assertExitCode(0);
    }

    /**
     * @throws ReflectionException
     */
    public function testGetYesterdayRegisterUser()
    {
        factory(TemuSkuMap::class)->create(['created_at' => now()->subDay()]);

        $command = new RoughStatistics();
        $reflection = new ReflectionMethod(RoughStatistics::class, 'getYesterdayRegisterUser');
        $reflection->setAccessible(true);
        $result = $reflection->invoke($command);

        $this->assertStringContainsString('注册用户数', $result);
        $this->assertStringContainsString(now()->subDay()->format('Y-m-d'), $result);
        $this->assertStringContainsString('1', $result);
    }

    /**
     * @throws ReflectionException
     */
    public function testGetYesterdayOutBoundOrder()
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


        $this->assertStringContainsString('创建小包订单数', $result);
        $this->assertStringContainsString('1', $result);
        $this->assertStringContainsString('3', $result);
    }

    /**
     * @throws ReflectionException
     */
    public function testGetYesterdayBulkOutBoundOrder()
    {
        factory(TemuQueryBulkBatchOrderList::class)->create(['created_at' => now()->subDay()]);
        $shipped = factory(TemuQueryBulkBatchOrderList::class, 3)->create(['updated_at' => now()->subDay()]);
        // 更新状态为已发货
        $shipped->each(function (TemuQueryBulkBatchOrderList $item) {
            $item->state = TemuQueryBulkBatchOrderList::STATE_SHIPPED;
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

        $this->assertStringContainsString('创建三方面单订单数', $result);
        $this->assertStringContainsString('1', $result);
        $this->assertStringContainsString('3', $result);
    }
}
