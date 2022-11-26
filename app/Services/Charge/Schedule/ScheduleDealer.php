<?php

namespace App\Services\Charge\Schedule;

use App\Jobs\ChargeScheduleCreateJob;
use App\Services\Notify\ChargeScheduleNotify;
use App\Helper;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;

class ScheduleDealer
{
    public static function makeSchedules($type, $scheduleSymbol)
    {
        Helper::closePostgresTimeout();
        $logHead = $type.'| makeSchedules ';
        Helper::WriteLog('charge_schedule', $logHead.' START'.'|'.$type.'|'.$scheduleSymbol);
        try {
            $scheduleClass = ScheduleServer::getTypeClass($type);
            // $scheduleClass::validSymbol($scheduleSymbol);

            $managerClass = ScheduleServer::getChargeManagerClass($type);
            $records = $managerClass::getAllChargeables();
            $recordsCount = $records->count();
            static::setAllChargeablesCount($type, $scheduleSymbol, $recordsCount);
            $jobCount = 0;
            $existedScheCount = ScheduleServer::getSchedulesCount($type, $scheduleSymbol); //为了让当天第一次执行加速，这里就只count

            foreach ($records as $record) {
                if ($existedScheCount > 0) { //如果当天已经生成过一次计划，那么就跳过已生成的
                    $existed = ScheduleServer::getExistedSchedule($type, $record, $scheduleSymbol);
                    if ($existed) continue;
                }

                try {
                    ChargeScheduleCreateJob::dispatch($type, $record, $scheduleSymbol, true)->onQueue('charge_schedule_make1');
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

    const BulkStorageBoxItemNoBatch = 'BulkStorageBoxItemNoBatch';

    public static function setNeedForCheckId($checkType, $id)
    {
        return Redis::sadd('CHARGE_SCHEDULE_NEED_CHECK|'.$checkType, $id);
    }

    public static function getNeedForCheckId($checkType)
    {
        return Redis::smembers('CHARGE_SCHEDULE_NEED_CHECK|'.$checkType);
    }

    public static function setAllChargeablesCount($type, $symbol, $count)
    {
        $key = 'CHARGE_SCHEDULE_COUNT|'.$type.'|'.$symbol;
        Cache::put($key, $count, 3600*3+1800);
    }

    public static function getAllChargeablesCount($type, $symbol, $default = null)
    {
        $key = 'CHARGE_SCHEDULE_COUNT|'.$type.'|'.$symbol;
        return Cache::get($key, $default);
    }
}
