<?php

namespace App\Console\Commands\Manuals\Charge;

use App\ChargeDetail;
use App\ChargeSchedules;
use App\Helper;
use App\Services\Business\Charge\Schedule\ScheduleDealer;
use App\Services\Business\Charge\Schedule\ScheduleServer;
use App\Services\Business\Notify\ChargeScheduleNotify;
use App\Services\Internal\Notify\Feishu;
use App\User;
use App\WarehouseStorageBoxCommodity;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;

class CheckChargeResults extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'manuals:charge:check-charge-results {--symbol=""}';

    //sample: php artisan manuals:charge:check-charge-results  --symbol='2022-03-22'

    /**
     * The console command description.
     *
     * @var string
     */
    // @codingStandardsIgnoreLine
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
     */
    public function handle()
    {
        // @codingStandardsIgnoreStart
        $this->scheduleSymbol = $this->option('symbol');
        Helper::WriteLog('charge_schedule', __CLASS__ . ' ####### ' . $this->scheduleSymbol);
        $checkTypes = [
            ScheduleServer::TYPE_COMMODITY_STORAGE,
            ScheduleServer::TYPE_RETURN_BULK_STORAGE_HISTORY,
            ScheduleServer::TYPE_BULK_TRANSPORT_STORAGE_HISTORY,
            //ScheduleServer::TYPE_BULK_PUT_COMMODITY_BATCH,
        ];

        $msg = "";
        $feiShuLevel = Feishu::LEVEL_INFO;
        $unfinishedTypes = [];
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
            if (is_numeric($scheduleDoneDiffCount)) {
                $unfinishedTypes[$type] = $scheduleDoneDiffCount;
            }

            $detailsSumDiffSchedule = $scheduleResult->sum - $detailsResult->sum;

            $msg .= $type . " 当前：\n" . "schedules执行计划" . $scheduleResult->count . "，";
            if (is_numeric($scheduleDoneDiffCount) && $scheduleDoneDiffCount == 0) {
                $msg .= '和chargeables一致。';
            } elseif (is_numeric($scheduleDoneDiffCount)) {
                $msg .= '比chargeables差了' . $scheduleDoneDiffCount . '。';
                $feiShuLevel = Feishu::LEVEL_ERROR;
            } else {
                $msg .= 'chargeables无法获取。';
                $feiShuLevel = Feishu::LEVEL_ERROR;
            }
            $msg .= " | details完成总额" . $detailsResult->sum . ", ";
            if (is_numeric($detailsSumDiffSchedule) && $detailsSumDiffSchedule == 0) {
                $msg .= '和schedules一致。';
            } elseif (is_numeric($detailsSumDiffSchedule)) {
                $msg .= '比schedules差了' . $detailsSumDiffSchedule . '。';
                $feiShuLevel = Feishu::LEVEL_ERROR;
            } else {
                $msg .= 'schedules无法获取。';
                $feiShuLevel = Feishu::LEVEL_ERROR;
            }

            //和箱子物品表mounted_count>0的数进行比对，scheduleResult分发是否正常
            $mountedCountChargeablesCount = ScheduleDealer::getMountedCountRealAllChargeablesCount($type, $this->scheduleSymbol);
            if ($mountedCountChargeablesCount > 0) {
                $realScheduleDoneDiffCount = $mountedCountChargeablesCount - $scheduleResult->count;
                if ($realScheduleDoneDiffCount != 0) {
                    $msg .= ' | 箱子物品表mounted_count>0数' . $mountedCountChargeablesCount . '，比chargeables差了' . $realScheduleDoneDiffCount . '。';
                    $feiShuLevel = Feishu::LEVEL_ERROR;
                }
            }

            $msg .= "\n";
        }
        //检查是否要延迟60秒重新来执行检查
        if ($this->checkChargeSchedulesIsUnfinishedAndReCheck($checkTypes, $unfinishedTypes)) {
            Artisan::queue("manuals:charge:check-charge-results  --symbol='" . $this->scheduleSymbol . "'")
                ->delay(60);
            //同时也要发送消息通知
            $feiShuLevel = Feishu::LEVEL_WARN;
            $msg .= "\n" . '检查到存在有未完成数，延迟60秒重新再检查。';
            ChargeScheduleNotify::sendInfo($msg, [Feishu::TAG_CHARGE], $feiShuLevel);
            return;
        }
        Helper::WriteLog('charge_schedule', $msg);
        ChargeScheduleNotify::sendInfo($msg, [Feishu::TAG_CHARGE], $feiShuLevel);

        $itemNotBatchIds = [];
        foreach (ScheduleDealer::getNeedForCheckId(ScheduleDealer::STORAGEBOXITEMNOBATCH) as $itemId) {
            try {
                /** @var WarehouseStorageBoxCommodity|null $boxItem */
                $boxItem = WarehouseStorageBoxCommodity::query()->find($itemId);
                if ($boxItem->storage_batch_id) {
                    continue;
                }
                $user = User::find($boxItem->box->container->user_id);
                if ($user && $user->state !== 'disabled') {
                    Helper::writeLog('charge_schedule', 'check for suspicious id: item no batch|' . $itemId . '|' . $user->id);
                    $itemNotBatchIds[] = $itemId;
                }
            } catch (\Exception $e) {
                Helper::writeLog('charge_schedule', 'check for suspicious id error|' . $e->getMessage() . '|' . $e->getFile() . '|' . $e->getLine());
            }
        }
        if (!empty($itemNotBatchIds)) {
            ChargeScheduleNotify::sendError('这些StorageBoxItem疑似因找不到所属 storage_batch 记录, 无法扣费。id列表: ' . json_encode($itemNotBatchIds), [
                Feishu::TAG_CHARGE,
                Feishu::TAG_STORAGE,
            ], Feishu::LEVEL_CRITICAL);
        }
        // @codingStandardsIgnoreEnd
    }

    /**
     * @param array $checkTypes
     * @param array $unfinishedTypes
     * @return bool 是否重新执行检查，true则重新执行检查，false不需要直接发送检查通知
     */
    public function checkChargeSchedulesIsUnfinishedAndReCheck(array $checkTypes, array $unfinishedTypes): bool
    {
        // 检查当前的charge_schedules的未完成数 是否都等于 0
        // 上60 秒的charge_schedules的未完成数 减去 当前的charge_schedules的未完成数 等于 0
        // 最多执行10次检查扣费计划结果脚本
        $isAllTypesUnfinishedZero = true;
        $isAllTypesUnfinishedLastChange = [];
        foreach ($checkTypes as $type) {
            $unfinishedCount = $unfinishedTypes[$type] ?? 0;
            if ($unfinishedCount != 0 && $isAllTypesUnfinishedZero) {
                $isAllTypesUnfinishedZero = false;
            }
            $lastUnfinishedCacheKey = "CHECK-CHARGE-RESULTS:" . $type . ":unfinishedCount:" . date('Ymd');
            if (Cache::has($lastUnfinishedCacheKey)) {
                $lastUnfinishedCount = Cache::get($lastUnfinishedCacheKey);
                if ($lastUnfinishedCount != $unfinishedCount) {
                    $isAllTypesUnfinishedLastChange[$type] = $unfinishedCount;
                }
            }
            Cache::put($lastUnfinishedCacheKey, $unfinishedCount, 3600 * 10);
        }
        // 如果都为0，则不重新检查，要发送检查通知结果
        if ($isAllTypesUnfinishedZero) {
            return false;
        }
        $reRunCheckCacheKey = "CHECK-CHARGE-RESULTS:reRunCheck:" . date('Ymd');
        $reRunCheckCount = Cache::get($reRunCheckCacheKey, 0);
        // 如果上次检查未完成数和当前结果未完成数一致，则不重新检查，要发送检查通知结果
        if ($reRunCheckCount > 0 && empty($isAllTypesUnfinishedLastChange)) {
            return false;
        }

        // 20次和20次以上，则不重新检查，要发送检查通知结果
        if ($reRunCheckCount >= 19) {
            return false;
        }
        Cache::put($reRunCheckCacheKey, $reRunCheckCount + 1, 3600 * 10);
        return true;
    }
}
