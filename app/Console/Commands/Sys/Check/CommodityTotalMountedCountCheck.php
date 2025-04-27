<?php

namespace App\Console\Commands\Sys\Check;

use App\Helper;
use App\Services\Internal\Notify\Feishu;
use App\WarehouseStorage;
use Illuminate\Console\Command;

class CommodityTotalMountedCountCheck extends Command
{
    protected $signature = 'sys:check-commodity-total-mounted-count';

    public function handle()
    {
        //根据配置切换到主从DB，读自动到从库，写自动到主库
        $dbLog = Helper::switchReadDatabase(true);
        Helper::writeLog('check_total_mounted_count', "switchReadDatabase finished . db_info:" . json_encode($dbLog));

        $warehousesStorages = WarehouseStorage::select(['commodity_id', 'warehouse_id'])
            ->whereNotNull('commodity_id')
            ->groupBy('commodity_id', 'warehouse_id')
            ->cursor();

        foreach ($warehousesStorages as $warehousesStorage) {
            $commodity = $warehousesStorage->commodity;

            // 储位里的总库存
            if (!$commodity) {
                continue;
            }
            $total = $commodity->warehouseMountedCountRealTime($warehousesStorage->warehouse_id);
            $commodityWarehouse = $commodity->commodityWarehouse($warehousesStorage->warehouse_id, false);

            if ($total != $commodityWarehouse->total_mounted_count) {
                $message = "commodity_id: {$warehousesStorage->commodity_id}, warehouse_id: {$warehousesStorage->warehouse_id}, total_mounted_count: {$commodityWarehouse->total_mounted_count}, storage_count: {$total}";
                Helper::writeLog('check_total_mounted_count', $message);
                Feishu::sendNotifyText($message, Feishu::LEVEL_ERROR);
            }
        }
    }
}
