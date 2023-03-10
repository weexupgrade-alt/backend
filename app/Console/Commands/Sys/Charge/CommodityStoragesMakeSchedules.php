<?php

namespace App\Console\Commands\Sys\Charge;

use App\Helper;
use App\Jobs\ChargeScheduleCreateJob;
use App\Services\Charge\Schedule\ScheduleDealer;
use App\Services\Charge\Schedule\ScheduleServer;
use App\Services\Notify\ChargeScheduleNotify;
use Illuminate\Console\Command;

class CommodityStoragesMakeSchedules extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sys:charge:commodityStorages-make-schedules  {--symbol=""}';

    //sample: php artisan sys:charge:commodityStorages-make-schedules --symbol='2022-03-20'

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '小包储位，生成全局每日扣费计划。';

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
        $type = ScheduleServer::TYPE_COMMODITY_STORAGE;
        $scheduleSymbol = $this->option('symbol');
        ScheduleDealer::makeSchedules($type, $scheduleSymbol);
    }
 }
