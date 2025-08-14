<?php

namespace App\Console\Commands\Sys\Charge;

use App\Helper;
use App\Services\Business\Charge\Schedule\ScheduleDealer;
use App\Services\Business\Charge\Schedule\ScheduleServer;
use Illuminate\Console\Command;

/**
 * @deprecated
 */
// @codingStandardsIgnoreStart
class BulkPutCommodityBatchMakeSchedules extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sys:charge:bulkPutCommodityBatch-make-schedules  {--symbol=""}';

    //sample: php artisan sys:charge:bulkPutCommodityBatch-make-schedules --symbol='2022-05-20'

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'BulkPutCommodityBatchMakeSchedules，生成全局扣费计划。';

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
        Helper::deprecatedLog("BulkPutCommodityBatchMakeSchedules");
        $type = ScheduleServer::TYPE_BULK_PUT_COMMODITY_BATCH;
        $scheduleSymbol = $this->option('symbol');
        ScheduleDealer::makeSchedules($type, $scheduleSymbol);
    }
}

// @codingStandardsIgnoreEnd
