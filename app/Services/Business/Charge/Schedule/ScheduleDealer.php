<?php

namespace App\Services\Business\Charge\Schedule;

use App\AdminUser;
use App\Helper;
use App\Jobs\ChargeScheduleCreateJob;
use App\Services\Business\BackendTask\BTaskAdminBulkPutCommodityBatchCharge;
use App\Services\Business\BackendTask\BTaskAdminBulkTransportStorageHistoryCharge;
use App\Services\Business\BackendTask\BTaskAdminCommodityStorageCharge;
use App\Services\Business\BackendTask\BTaskAdminReturnBulkStorageHistoryCharge;
use App\Services\Business\Notify\ChargeScheduleNotify;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Redis;

class ScheduleDealer
{
    public static function makeSchedules($type, $scheduleSymbol)
    {
        Helper::closePostgresTimeout();
        $logHead = $type . '| makeSchedules ';
        Helper::WriteLog('charge_schedule', $logHead . ' START' . '|' . $type . '|' . $scheduleSymbol);
        try {
            $scheduleClass = ScheduleServer::getTypeClass($type);
            /** @var ScheduleServer $scheduleClass */
            $scheduleClass::validSymbol($scheduleSymbol);

            $managerClass = ScheduleServer::getChargeManagerClass($type);
            $records = $managerClass::getAllChargeables();
            $recordsCount = $records->count();
            static::setAllChargeablesCount($type, $scheduleSymbol, $recordsCount);
            $jobCount = 0;
            $existedScheCount = ScheduleServer::getSchedulesCount($type, $scheduleSymbol); //为了让当天第一次执行加速，这里就只count

            foreach ($records as $record) {
                if ($existedScheCount > 0) { //如果当天已经生成过一次计划，那么就跳过已生成的
                    $existed = ScheduleServer::getExistedSchedule($type, $record, $scheduleSymbol);
                    if ($existed) {
                        continue;
                    }
                }

                try {
                    ChargeScheduleCreateJob::dispatch($type, $record, $scheduleSymbol, true, Helper::getCurrentRequestUUidAndUserAndRoleName())->onQueue('charge_schedule_make1');
                    $jobCount++;
                } catch (\Exception $ex) {
                    Helper::WriteLog('charge_schedule', $logHead . ' JOB ERROR: ' . $record->id . '|' . $scheduleSymbol . '|' . Helper::exceptionMsg($ex));
                    ChargeScheduleNotify::sendError($type . ' | 单个计划job分发失败：' . Helper::exceptionMsg($ex), [Feishu::TAG_CHARGE], Feishu::LEVEL_ERROR);// @codingStandardsIgnoreLine
                }
            }
            ChargeScheduleNotify::jobsDone($type, $recordsCount, $jobCount, $existedScheCount);
        } catch (\Exception $ex) {
            Helper::WriteLog('charge_schedule', $logHead . ' FAILED' . '|' . $type . '|' . $scheduleSymbol . '|' . Helper::exceptionMsg($ex));
            ChargeScheduleNotify::sendError($type . ' | 整个计划Queue生成失败：' . Helper::exceptionMsg($ex), [Feishu::TAG_CHARGE], Feishu::LEVEL_ERROR);// @codingStandardsIgnoreLine
            return;
        }
        try {
            //获取最早的一个超级管理员用户
            $user = AdminUser::query()->where('role_id', 1)->orderBy("id")->firstOrFail();// todo 用户使用
            switch ($type) {
                case ScheduleServer::TYPE_COMMODITY_STORAGE:
                    BTaskAdminCommodityStorageCharge::makeNewForProgress($recordsCount, $user);
                    break;
                case ScheduleServer::TYPE_RETURN_BULK_STORAGE_HISTORY:
                    BTaskAdminReturnBulkStorageHistoryCharge::makeNewForProgress($recordsCount, $user);
                    break;
                case ScheduleServer::TYPE_BULK_TRANSPORT_STORAGE_HISTORY:
                    BTaskAdminBulkTransportStorageHistoryCharge::makeNewForProgress($recordsCount, $user);
                    break;
                case ScheduleServer::TYPE_BULK_PUT_COMMODITY_BATCH:
                    BTaskAdminBulkPutCommodityBatchCharge::makeNewForProgress($recordsCount, $user);
                    break;
            }
        } catch (\Exception $ex) {
            Helper::WriteLog('charge_schedule', $logHead . ' BTASK PROGRESS FAILED' . '|' . $type . '|' . $scheduleSymbol . '|' . Helper::exceptionMsg($ex));
            //            ChargeScheduleNotify::sendError($type.' | 扣费计划生成BTask任务面板失败：'.Helper::exceptionMsg($ex));
        }

        //if ($jobCount>1) break; //测试用代码
    }

    public const BULKSTORAGEBOXITEMNOBATCH = 'BulkStorageBoxItemNoBatch';
    public const STORAGEBOXITEMNOBATCH = 'StorageBoxItemNoBatch';

    public static function setNeedForCheckId($checkType, $id)
    {
        return Redis::sadd(Helper::REDIS_KEY_PREFIX . 'CHARGE_SCHEDULE_NEED_CHECK|' . $checkType, $id);
    }

    public static function getNeedForCheckId($checkType)
    {
        return Redis::smembers(Helper::REDIS_KEY_PREFIX . 'CHARGE_SCHEDULE_NEED_CHECK|' . $checkType);
    }

    public static function setAllChargeablesCount($type, $symbol, $count)
    {
        $key = 'CHARGE_SCHEDULE_COUNT|' . $type . '|' . $symbol;
        Cache::put($key, $count, 3600 * 3 + 1800);
    }

    public static function getAllChargeablesCount($type, $symbol, $default = null)
    {
        $key = 'CHARGE_SCHEDULE_COUNT|' . $type . '|' . $symbol;
        return Cache::get($key, $default);
    }

    public static function getMountedCountRealAllChargeablesCount($type, $symbol)
    {
        $managerClass = ScheduleServer::getChargeManagerClass($type);
        $key = 'CHARGE_SCHEDULE:' . $managerClass . ':' . $symbol;
        return Cache::get($key, 0);
    }
}
