<?php

namespace App\Console\Commands\Sys\Charge;

use App\Exceptions\ChargeSchedules\ScheduleExistsException;
use App\Helper;
use App\Jobs\ChargeScheduleCreateJob;
use App\Services\Charge\Manager\CommodityStorageManager;
use App\Services\Charge\Schedule\ScheduleCommodityStorage;
use App\Services\Charge\Schedule\ScheduleDealer;
use App\Services\Charge\Schedule\ScheduleServer;
use App\Services\Lock\SimpleRoughLock;
use App\Services\Notify\ChargeScheduleNotify;
use App\WarehouseStorageBoxCommodity;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Queue\Jobs\Job;

class ReturnBulkStorageHistoryMakeSchedules extends Command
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
     * @throws
     * @return mixed
     */
    public function handle()
    {
        $type = ScheduleServer::TYPE_RETURN_BULK_STORAGE_HISTORY;
        $scheduleSymbol = $this->option('symbol');
        ScheduleDealer::makeSchedules($type, $scheduleSymbol);
    }
}
