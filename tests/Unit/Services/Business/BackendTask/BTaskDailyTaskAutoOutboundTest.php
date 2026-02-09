<?php

namespace Tests\Unit\Services\Business\BackendTask;

use App\Models\DailyTask;
use App\Services\Business\BackendTask\BTaskDailyTaskAutoOutbound;
use App\Console\Commands\Sys\Charge\AutoOutboundEveryday;
use Illuminate\Support\Facades\Artisan;
use LogicException;
use Tests\UnitTestCase;

class BTaskDailyTaskAutoOutboundTest extends UnitTestCase
{

    /**
     * @test
     */
    public function doJobSuccess()
    {
        // Arrange
        $dailyTask = factory(DailyTask::class)->create([
            'state' => DailyTask::STATE_PROCESSING,
            'file_url' => 'test_file.xlsx',
        ]);

        Artisan::shouldReceive('call')
            ->once()
            ->with(AutoOutboundEveryday::class, \Mockery::on(function ($args) {
                return isset($args['--file']) && strpos($args['--file'], 'test_file.xlsx') !== false;
            }))
            ->andReturn(0);

        Artisan::shouldReceive('output')
            ->once()
            ->andReturn('Command Executed Successfully');

        $service = new FakeBTaskDailyTaskAutoOutboundForTest();
        $target = null;

        // Act
        $result = $service->doJobTest($dailyTask->id, $target);

        // Assert
        $this->assertEquals(1, $result);
        
        $dailyTask->refresh();
        $this->assertEquals(DailyTask::STATE_COMPLETED, $dailyTask->state);
        $this->assertEquals('Command Executed Successfully', $dailyTask->execute_result);
    }

    /**
     * @test
     */
    public function doJobFailWhenCommandFails()
    {
        // Arrange
        $dailyTask = factory(DailyTask::class)->create([
            'state' => DailyTask::STATE_PROCESSING,
            'file_url' => 'test_file.xlsx',
        ]);

        Artisan::shouldReceive('call')
            ->once()
            ->andReturn(1); // Non-zero exit code

        Artisan::shouldReceive('output')
            ->once()
            ->andReturn('Command Failed');

        $service = new FakeBTaskDailyTaskAutoOutboundForTest();
        $target = null;

        // Act
        $result = $service->doJobTest($dailyTask->id, $target);

        // Assert
        $this->assertEquals(1, $result);

        $dailyTask->refresh();
        $this->assertEquals(DailyTask::STATE_FAILED, $dailyTask->state);
        $this->assertEquals('Command Failed', $dailyTask->execute_result);
    }

    /**
     * @test
     */
    public function doJobWhenTargetNotFound()
    {
        // Arrange
        $service = new FakeBTaskDailyTaskAutoOutboundForTest();
        $target = null;
        $nonExistentId = 9999999;

        // Act & Assert
        try {
            $service->doJobTest($nonExistentId, $target);
            $this->fail('Expected LogicException was not thrown');
        } catch (LogicException $e) {
            $this->assertEquals('任务不存在', $e->getMessage());
        }
    }

    /**
     * @test
     */
    public function doJobWithArtisanException()
    {
        // Arrange
        $dailyTask = factory(DailyTask::class)->create([
            'state' => DailyTask::STATE_PROCESSING,
            'file_url' => 'test_file.xlsx',
        ]);

        $exceptionMessage = 'Artisan error occurred';
        
        Artisan::shouldReceive('call')
            ->once()
            ->andThrow(new \Exception($exceptionMessage));

        $service = new FakeBTaskDailyTaskAutoOutboundForTest();
        $target = null;

        // Act
        $result = $service->doJobTest($dailyTask->id, $target);
        
        // Assert
        $this->assertEquals(1, $result);
        
        $dailyTask->refresh();
        $this->assertEquals(DailyTask::STATE_FAILED, $dailyTask->state);
        $this->assertEquals($exceptionMessage, $dailyTask->execute_result);
    }
}

class FakeBTaskDailyTaskAutoOutboundForTest extends BTaskDailyTaskAutoOutbound
{
    public function __construct()
    {
        // bypass parent constructor if needed, or keeping it empty if parent has dependencies.
        // BackendTaskService usually doesn't have constructor dependencies injection via __construct usually.
    }

    public function doJobTest($targetId, &$target)
    {
        return parent::doJob($targetId, $target);
    }
}
