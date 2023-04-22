<?php

namespace App\Console\Commands\Manuals\Charge;

use App\Console\Commands\Sys\Charge\CheckSchedulesMakingSituation;
use App\Helper;
use App\Services\Lock\SimpleRoughLock;
use Illuminate\Console\Command;

class DeleteUnlockNotifiedKey extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'manuals:charge:delete-unlock-notified-key {--lockType=""}';

    //sample: php artisan manuals:charge:delete-unlock-notified-key --lockType='All'

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'DeleteUnlockNotifiedKey。';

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
        } elseif ($lockType == 'Bulk') {
            $lockTypeList[] = SimpleRoughLock::TYPE_CHARGE_SCHEDULES_BULK_MAKING;
        } else {
            $lockTypeList = [
                SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING,
                SimpleRoughLock::TYPE_CHARGE_SCHEDULES_BULK_MAKING,
            ];
        }

        foreach ($lockTypeList as $l) {
            \Redis::del(CheckSchedulesMakingSituation::unLockNotifiedKey($l));
        }

        Helper::WriteLog('charge_schedule', __CLASS__ . '|' . '|' . json_encode($lockTypeList));
    }
}
