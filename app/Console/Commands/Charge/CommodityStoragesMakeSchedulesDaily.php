<?php

namespace App\Console\Commands\Charge;

use App\Exceptions\ChargeSchedules\ScheduleExistsException;
use App\Helper;
use App\Jobs\ChargeScheduleCreateJob;
use App\Services\Charge\Manager\CommodityStorageManager;
use App\Services\Charge\Schedule\ScheduleCommodityStorageDaily;
use App\Services\Charge\Schedule\ScheduleServer;
use App\WarehousesStorageCommodity;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Queue\Jobs\Job;

class CommodityStoragesMakeSchedulesDaily extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'charge:commodityStorages-make-schedules-daily  {--symbol=""}';

    //sample: php artisan charge:commodityStorages-make-schedules-daily --symbol='2022-03-20'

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
        $type = ScheduleServer::TYPE_COMMODITY_STORAGE_DAILY;
        $scheduleSymbol = $this->option('symbol');
        ScheduleCommodityStorageDaily::validSymbolFormat($scheduleSymbol);

        $records = CommodityStorageManager::getAllChargeables();

        foreach ($records as $record) {
            try {
                ChargeScheduleCreateJob::dispatch($type, $record, $scheduleSymbol)->onQueue('charge_schedule_commodity');
            } catch (\Exception $ex) {
                Helper::WriteLog('charge_schedule', 'CommodityStoragesMakeSchedulesDaily ERROR: '.$record->id.'|' . $scheduleSymbol.'|'.$ex->getTraceAsString());
                //TODO 异步闭包队列发飞书（要测试下）
            }
        }
    }
 }
