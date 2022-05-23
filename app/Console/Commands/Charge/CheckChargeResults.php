<?php

namespace App\Console\Commands\Charge;

use App\ChargeDetail;
use App\ChargeSchedules;
use App\Helper;
use App\Services\Charge\Schedule\ScheduleDealer;
use App\Services\Charge\Schedule\ScheduleServer;
use App\Services\Notify\ChargeScheduleNotify;
use Illuminate\Console\Command;

class CheckChargeResults extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'charge:check-charge-results {--symbol=""}';

    //sample: php artisan charge:check-charge-results  --symbol='2022-03-22'

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '检查扣费计划的扣费结果。';

    protected $scheduleSymbol;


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
        $this->scheduleSymbol = $this->option('symbol');
        Helper::WriteLog('charge_schedule', __CLASS__.' ####### '.$this->scheduleSymbol);
        $checkTypes = [
            ScheduleServer::TYPE_COMMODITY_STORAGE,
            ScheduleServer::TYPE_RETURN_BULK_STORAGE_HISTORY,
            ScheduleServer::TYPE_BULK_TRANSPORT_STORAGE_HISTORY,
            ScheduleServer::TYPE_BULK_PUT_COMMODITY_BATCH,
        ];

        $msg = "";
        foreach ($checkTypes as $type) {
            $scheduleResult = ChargeSchedules::query()->selectRaw("sum(plan_price_sum),count(*)")
                ->where('type', $type)
                ->where('status', ChargeSchedules::STATUS_CHARGED)
                ->where('schedule_symbol', $this->scheduleSymbol)
                ->first();

            $detailsResult = ChargeDetail::query()->selectRaw("sum(amount),count(*)")
                ->join('charge_schedules as cs', 'charge_details.charge_schedules_id', '=', 'cs.id')
                ->where("cs.type", $type)
                ->where("cs.status", ChargeSchedules::STATUS_CHARGED)
                ->where("cs.schedule_symbol", $this->scheduleSymbol)
                ->first();

            $chargeablesCount = ScheduleDealer::getAllChargeablesCount($type, $this->scheduleSymbol);
            $scheduleDoneDiffCount = is_numeric($chargeablesCount) ? $chargeablesCount - $scheduleResult->count : '???';

            $detailsSumDiffSchedule = $scheduleResult->sum - $detailsResult->sum;

            $msg .= $type." 当前扣费情况 | schedules表执行扣费单位" . $scheduleResult->count. "，";
            if (is_numeric($scheduleDoneDiffCount) && $scheduleDoneDiffCount == 0) {
                $msg .= '和chargeables一致。';
            }else if (is_numeric($scheduleDoneDiffCount)) {
                $msg .= '比chargeables差了'.$scheduleDoneDiffCount.'。';
            }else {
                $msg  .= 'chargeables无法获取。';
            }
            $msg .= " | details表完成扣费总额".$detailsResult->sum . ", ";
            if (is_numeric($detailsSumDiffSchedule) && $detailsSumDiffSchedule == 0) {
                $msg .= '和schedules表一致。';
            }else if (is_numeric($detailsSumDiffSchedule)) {
                $msg .= '比schedules表差了'.$detailsSumDiffSchedule.'。';
            }else {
                $msg  .= 'schedules表无法获取。';
            }

            $msg .= "\n";
        }
        Helper::WriteLog('charge_schedule', $msg);
        ChargeScheduleNotify::sendInfo($msg);
    }
 }
