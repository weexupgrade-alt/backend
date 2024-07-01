<?php

namespace App\Console\Commands\Manuals\Charge;

use App\BulkStorageBoxItem;
use App\ChargeDetail;
use App\ChargeSchedules;
use App\Helper;
use App\Services\Charge\Schedule\ScheduleDealer;
use App\Services\Charge\Schedule\ScheduleServer;
use App\Services\Notify\ChargeScheduleNotify;
use App\Services\Notify\Feishu;
use App\User;
use App\WarehousesStorageCommodity;
use Illuminate\Console\Command;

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
     * @return mixed
     * @throws
     */
    public function handle()
    {
        $this->scheduleSymbol = $this->option('symbol');
        Helper::WriteLog('charge_schedule', __CLASS__ . ' ####### ' . $this->scheduleSymbol);
        $checkTypes = [
            ScheduleServer::TYPE_COMMODITY_STORAGE,
            ScheduleServer::TYPE_RETURN_BULK_STORAGE_HISTORY,
            ScheduleServer::TYPE_BULK_TRANSPORT_STORAGE_HISTORY,
            ScheduleServer::TYPE_BULK_PUT_COMMODITY_BATCH,
        ];

        $msg = "";
        $feiShuLevel = Feishu::LEVEL_INFO;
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
        Helper::WriteLog('charge_schedule', $msg);
        ChargeScheduleNotify::sendInfo($msg, [Feishu::TAG_CHARGE], $feiShuLevel);

        $bulkItemNoBatchIds = [];
        foreach (ScheduleDealer::getNeedForCheckId(ScheduleDealer::BULKSTORAGEBOXITEMNOBATCH) as $_itemId) {
            try {
                $boxItem = BulkStorageBoxItem::find($_itemId);
                if ($boxItem->storage_batch_id) {
                    continue;
                }
                $user = User::find($boxItem->box->container->user_id);
                if ($user && $user->state !== 'disabled') {
                    Helper::writeLog('charge_schedule', 'check for suspicious id: bulk item no batch|' . $_itemId . '|' . $user->id);
                    $bulkItemNoBatchIds[] = $_itemId;
                }
            } catch (\Exception $e) {
                Helper::writeLog('charge_schedule', 'check for suspicious id error|' . $e->getMessage() . '|' . $e->getFile() . '|' . $e->getLine());
            }
        }
        if (!empty($bulkItemNoBatchIds)) {
            ChargeScheduleNotify::sendError('这些BulkStorageBoxItem疑似因找不到所属 storage_batch 记录, 无法扣费。id列表: ' . json_encode($bulkItemNoBatchIds), [
                Feishu::TAG_CHARGE,
                Feishu::TAG_STORAGE,
            ], Feishu::LEVEL_CRITICAL);
        }

        $itemNotBatchIds = [];
        foreach (ScheduleDealer::getNeedForCheckId(ScheduleDealer::STORAGEBOXITEMNOBATCH) as $itemId) {
            try {
                /** @var WarehousesStorageCommodity|null $boxItem */
                $boxItem = WarehousesStorageCommodity::query()->find($itemId);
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
    }
}
