<?php

namespace App\Console\Commands\Sys\Charge;

use App\Helper;
use App\Services\Charge\Schedule\ScheduleServer;
use App\Services\Lock\SimpleRoughLock;
use Illuminate\Console\Command;

class LockForSchedulesMaking extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sys:charge:lock-for-schedules-making  {--lockSeconds=""} {--lockType=""}';

    //sample: php artisan sys:charge:lock-for-schedules-making --lockSeconds=100 --lockType='Small'

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '上锁。';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * Execute the console command.
     * @throws
     * @return mixed
     */
    public function handle()
    {
        $lockType = $this->option('lockType');
        $lockSeconds = (int)$this->option('lockSeconds');

        if ($lockSeconds <= 0 || $lockSeconds > 999999) {
            throw new \Exception('lockSeconds failed.');
        }
        if ($lockType == 'Small') {
            $lockType = SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING;
        } elseif ($lockType == 'Bulk') {
            $lockType = SimpleRoughLock::TYPE_CHARGE_SCHEDULES_BULK_MAKING;
        } elseif ($lockType == 'Order') {
            $lockType = SimpleRoughLock::TYPE_SMALL_ORDER_CHANGE_STATE;
        } else {
            throw new \Exception('lock type failed.');
        }

        SimpleRoughLock::forceLock(
            $lockType,
            $lockSeconds
        );

        Helper::WriteLog('charge_schedule', 'LockForSchedulesMaking|' . '|' . $lockType . '|' . $lockSeconds);
    }
}
