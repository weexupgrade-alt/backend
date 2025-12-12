<?php

namespace Tests\Feature\Commands\Sys;

use App\Console\Commands\Sys\TakeEffectLaterCheckCommand;
use App\Services\Internal\Notify\Feishu;
use Carbon\Carbon;
use Mockery;
use Tests\TestCase;

class TakeEffectLaterCheckCommandTest extends TestCase
{
    public function tearDown(): void
    {
        Mockery::close();
        Carbon::setTestNow();
        parent::tearDown();
    }


    public function testHandleWhenNotify()
    {
        Carbon::setTestNow(Carbon::parse('2026-01-25'));

        $mock = Mockery::mock('alias:' . Feishu::class);
        $mock->shouldReceive('sendNotifyText')->once()->with(Mockery::on(function ($message) {
            return str_contains($message, '【延迟生效时间检查】') &&
                   str_contains($message, '新版处理费') &&
                   str_contains($message, '2026-02-01') &&
                   str_contains($message, '7 天');
        }), 'critical');

        $this->artisan('sys:take-effect-later-check')->assertExitCode(0);
    }


    public function testHandleWithoutNotificationWhenOutsideReminderPeriod()
    {
        Carbon::setTestNow(Carbon::parse('2026-01-10'));

        $mock = Mockery::mock('alias:' . Feishu::class);
        $mock->shouldNotReceive('sendNotifyText');

        $this->artisan('sys:take-effect-later-check')->assertExitCode(0);
    }


    public function testHandleWithoutNotificationWhenScheduleIsConfirmed()
    {
        Carbon::setTestNow(Carbon::parse('2026-01-25'));

        $mock = Mockery::mock('alias:' . Feishu::class);
        $mock->shouldNotReceive('sendNotifyText');

        $command = $this->app->make(TakeEffectLaterCheckCommand::class);

        $reflection = new \ReflectionClass($command);
        $schedulesProperty = $reflection->getProperty('takeEffectLaterSchedules');
        $schedulesProperty->setAccessible(true);
        $schedules = $schedulesProperty->getValue($command);
        $schedules[0]['status'] = 'confirmed';
        $schedulesProperty->setValue($command, $schedules);

        $this->app['Illuminate\\Contracts\\Console\\Kernel']->registerCommand($command);

        $this->artisan('sys:take-effect-later-check')->assertExitCode(0);
    }


    public function testHandleWithoutNotificationWhenScheduleIsInThePast()
    {
        Carbon::setTestNow(Carbon::parse('2026-02-02'));

        $mock = Mockery::mock('alias:' . Feishu::class);
        $mock->shouldNotReceive('sendNotifyText');

        $this->artisan('sys:take-effect-later-check')->assertExitCode(0);
    }
}
