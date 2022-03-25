<?php

namespace App\Services\Charge\Schedule;

use App\Jobs\ChargeScheduleCreateJob;
use App\Services\Notify\ChargeScheduleNotify;
use App\Helper;

class ScheduleDealer
{
    public static function makeSchedules($type, $scheduleSymbol)
    {
        $logHead = $type.'| makeSchedules ';
        Helper::WriteLog('charge_schedule', $logHead.' START'.'|'.$type.'|'.$scheduleSymbol);
        try {
            $scheduleClass = ScheduleServer::getTypeClass($type);
            $scheduleClass::validSymbol($scheduleSymbol);

            $managerClass = ScheduleServer::getChargeManagerClass($type);
            $records = $managerClass::getAllChargeables();
            $recordsCount = 0;
            $jobCount = 0;
            $existedScheCount = ScheduleServer::getSchedulesCount($type, $scheduleSymbol); //为了让当天第一次执行加速，这里就只count

            foreach ($records as $record) {
                $recordsCount++;
                if ($existedScheCount > 0) { //如果当天已经生成过一次计划，那么就跳过已生成的
                    $existed = ScheduleServer::getExistedSchedule($type, $record, $scheduleSymbol);
                    if ($existed) continue;
                }

                try {
                    ChargeScheduleCreateJob::dispatch($type, $record, $scheduleSymbol, true)->onQueue('charge_schedule_commodity');
                    $jobCount++;
                } catch (\Exception $ex) {
                    Helper::WriteLog('charge_schedule', $logHead.' JOB ERROR: '.$record->id.'|' . $scheduleSymbol.'|'.Helper::exceptionMsg($ex));
                    ChargeScheduleNotify::sendError($type.' | 单个计划job分发失败：'.Helper::exceptionMsg($ex));
                }
            }
            ChargeScheduleNotify::jobsDone($type, $recordsCount, $jobCount, $existedScheCount);

        }catch (\Exception $ex) {
            Helper::WriteLog('charge_schedule', $logHead.' FAILED'.'|'.$type.'|'.$scheduleSymbol.'|'.Helper::exceptionMsg($ex));
            ChargeScheduleNotify::sendError($type.' | 整个计划Queue生成失败：'.Helper::exceptionMsg($ex));
        }

        //if ($jobCount>1) break; //测试用代码
    }
}
