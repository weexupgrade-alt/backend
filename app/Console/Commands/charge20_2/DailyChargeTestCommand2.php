<?php

namespace App\Console\Commands\Charge20_2;

use App\BulkStorageHistory;
use App\Helper;
use App\Services\Charge\Manager\ChargeManager;
use App\WarehousesStorageCommodity;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;


/**
 * Class DailyChargeTestCommand
 * @package App\Console\Commands
 * 每日扣费脚本
 */
class DailyChargeTestCommand2 extends Command
{
    protected $signature = 'test_2:4-daily-charge';

    protected $description = '测试每日大宗小包计费';

    public function handle()
    {
        /**
         * 新版的计费规则下，因为每天计费，那么应读取未释放的储位( released_at is null )
         * 及上一次(昨天)计费后，释放的储位
         */
        // -------- 大宗计费 ---------
        $storages = BulkStorageHistory::query()
            ->where(function (Builder $query) {
                return $query->whereNull('released_at')
                    ->orWhere('released_at', '>', \DB::raw("last_paid_at"));
            })->where('updated_at', '>=', "2022-01-22 00:00:00")
            ->get();
        foreach ($storages as $storage) {
            try {
                $chargeManager = $storage->getChargeManager();
                $chargeManager->setMeta(['warehouse_id' => $storage->container->warehouse_id,]);
                $chargeManager->doCharge(ChargeManager::CHARGE_TERM_PERIODICALLY, true);
            } catch (\Exception $ex) {
                Helper::WriteLog('bulk-storage-charge-15days', $ex->getTraceAsString());
            }
        }

        // -------- 小包计费 ---------
        $records = WarehousesStorageCommodity::where('count', '>', 0)
            ->where('updated_at', '>=', "2022-01-22 00:00:00")->get();
        foreach ($records as $record) {
            //只记录测试产品
            if (!$record->container->commodity || ! Str::contains($record->container->commodity->SKU, 'XSTORAGE_20_TEST_2022-01-22')){
                continue;
            }
            try {
                $chargeManager = $record->getChargeManager();
                $chargeManager->setMeta(['warehouse_id' => $record->container->warehouse_id,]);
                $chargeManager->doCharge(ChargeManager::CHARGE_TERM_PERIODICALLY, true);
            } catch (\Exception $ex) {
                Helper::WriteLog('commodity-storage-charge-15days', $ex->getTraceAsString());
            }
        }
    }
}
