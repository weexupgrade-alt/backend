<?php

namespace App\Console\Commands\Sys\Charge;

use App\Services\Business\Charge\Schedule\ScheduleDealer;
use App\Services\Business\Charge\Schedule\ScheduleServer;
use Illuminate\Console\Command;

// @codingStandardsIgnoreStart
class TransportStorageHistoryMakeSchedules extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sys:charge:bulkTransportStorageHistory-make-schedules  {--symbol=""}';

    //sample: php artisan sys:charge:bulkTransportStorageHistory-make-schedules --symbol='2022-03-20'

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'TYPE_BULK_TRANSPORT_STORAGE_HISTORY，生成全局扣费计划。';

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
        $type = ScheduleServer::TYPE_BULK_TRANSPORT_STORAGE_HISTORY;
        $scheduleSymbol = $this->option('symbol');
        ScheduleDealer::makeSchedules($type, $scheduleSymbol);
    }
}

// @codingStandardsIgnoreEnd
