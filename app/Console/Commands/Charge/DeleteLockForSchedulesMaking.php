<?php

namespace App\Console\Commands\Charge;

use App\Helper;
use App\Services\Charge\Schedule\ScheduleServer;
use App\Services\Lock\SimpleRoughLock;
use Illuminate\Console\Command;

class DeleteLockForSchedulesMaking extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'charge:delete-lock-for-schedules-making {--lockType=""}';

    //sample: php artisan charge:delete-lock-for-schedules-making --lockType='All'

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '解锁。';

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
        $lockTypeList = [];
        $lockType = $this->option('lockType');
        if ($lockType == 'Small') {
            $lockTypeList[] = SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING;
        } else if ($lockType == 'Bulk') {
            $lockTypeList[] = SimpleRoughLock::TYPE_CHARGE_SCHEDULES_BULK_MAKING;
        } else if ($lockType == 'Order') {
            $lockTypeList[] = SimpleRoughLock::TYPE_SMALL_ORDER_CHANGE_STATE;
        } else if ($lockType == 'All') {
            $lockTypeList = [
                SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING,
                SimpleRoughLock::TYPE_CHARGE_SCHEDULES_BULK_MAKING,
            ];
        }

        foreach ($lockTypeList as $l) {
            SimpleRoughLock::delete(
                $l
            );
        }

        Helper::WriteLog('charge_schedule', __CLASS__.'|'.'|'.json_encode($lockTypeList));
    }
 }
