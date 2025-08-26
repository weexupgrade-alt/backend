<?php

namespace App\Console\Commands\Sys\Charge;

use App\Services\Business\Charge\Schedule\ScheduleDealer;
use App\Services\Business\Charge\Schedule\ScheduleServer;
use Illuminate\Console\Command;

/**
 * 退仓计划 仓储扣费
 */
// @codingStandardsIgnoreStart
class ReturnStorageHistoryMakeSchedules extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sys:charge:returnBulkStorageHistory-make-schedules  {--symbol=""}';

    //sample: php artisan sys:charge:returnBulkStorageHistory-make-schedules --symbol='2022-03-20'

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'TYPE_RETURN_BULK_STORAGE_HISTORY，生成全局扣费计划。';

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
     */
    public function handle()
    {
        $type = ScheduleServer::TYPE_RETURN_BULK_STORAGE_HISTORY;
        $scheduleSymbol = $this->option('symbol');
        ScheduleDealer::makeSchedules($type, $scheduleSymbol);
    }
}

// @codingStandardsIgnoreEnd
