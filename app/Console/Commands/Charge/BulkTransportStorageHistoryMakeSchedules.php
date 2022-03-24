<?php

namespace App\Console\Commands\Charge;

use App\Exceptions\ChargeSchedules\ScheduleExistsException;
use App\Helper;
use App\Jobs\ChargeScheduleCreateJob;
use App\Services\Charge\Manager\CommodityStorageManager;
use App\Services\Charge\Schedule\ScheduleCommodityStorage;
use App\Services\Charge\Schedule\ScheduleServer;
use App\Services\Lock\SimpleRoughLock;
use App\Services\Notify\ChargeScheduleNotify;
use App\WarehousesStorageCommodity;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Queue\Jobs\Job;

class BulkTransportStorageHistoryMakeSchedules extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'charge:bulkTransportStorageHistory-make-schedules  {--symbol=""}';

    //sample: php artisan charge:bulkTransportStorageHistory-make-schedules --symbol='2022-03-20'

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
     * @throws
     * @return mixed
     */
    public function handle()
    {
        $type = ScheduleServer::TYPE_BULK_TRANSPORT_STORAGE_HISTORY;
        $scheduleSymbol = $this->option('symbol');
        Helper::WriteLog('charge_schedule', __CLASS__.' START'.'|'.$type.'|'.$scheduleSymbol);
        try {
            $scheduleClass = ScheduleServer::getTypeClass($type);
            $scheduleClass::validSymbolFormat($scheduleSymbol);

            $managerClass = ScheduleServer::getChargeManagerClass($type);
            $records = $managerClass::getAllChargeables();
            $recordsCount = 0;
            $jobCount = 0;
            foreach ($records as $record) {
                $recordsCount++;
                try {
                    ChargeScheduleCreateJob::dispatch($type, $record, $scheduleSymbol, true)->onQueue('charge_schedule_bulk');
                    $jobCount++;
                } catch (\Exception $ex) {
                    Helper::WriteLog('charge_schedule', __CLASS__.' JOB ERROR: '.$record->id.'|' . $scheduleSymbol.'|'.$ex->getTraceAsString());
                    ChargeScheduleNotify::sendError($type.' | 单个计划job分发失败：'.$ex->getTraceAsString());
                }
            }
            ChargeScheduleNotify::jobsDone($type, $recordsCount, $jobCount);

        }catch (\Exception $ex) {
            Helper::WriteLog('charge_schedule', __CLASS__.' FAILED'.'|'.$type.'|'.$scheduleSymbol.'|'.$ex->getTraceAsString());
            ChargeScheduleNotify::sendError($type.' | 整个计划Queue生成失败：'.$ex->getTraceAsString());
        }

        //if ($jobCount>1) break; //测试用代码
    }
 }
