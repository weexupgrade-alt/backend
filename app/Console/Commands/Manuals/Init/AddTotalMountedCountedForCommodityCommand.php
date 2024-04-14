<?php

namespace App\Console\Commands\Manuals\Init;

use App\Helper;
use App\WarehousesStorage;
use Illuminate\Console\Command;

class AddTotalMountedCountedForCommodityCommand extends Command
{
    protected $signature = 'manuals:init-add-total-mounted-counted-for-commodity';

    protected $description = '初始化 commodity_warehouses 表的 total_mounted_count 字段';

    private function infoAndLog($message)
    {
        $this->line($message);
        Helper::writeLog('add-total-mounted-counted-for-commodity', $message);
    }

    public function handle(): void
    {
        // 约 7.1 k 数据，不用分批次读取
        $warehousesStorages = WarehousesStorage::select(['commodity_id', 'warehouse_id'])->whereNotNull('commodity_id')
            ->groupBy('commodity_id', 'warehouse_id')
            ->get();
        foreach ($warehousesStorages as $warehousesStorage) {
            $commodity = $warehousesStorage->commodity;
            $total = $commodity->totalCountByWarehouse($warehousesStorage->warehouse_id);
            $commodityWarehouse = $commodity->commodityWarehouse($warehousesStorage->warehouse_id, true);
            $commodityWarehouse->total_mounted_count = $total;
            $commodityWarehouse->save();
            $this->infoAndLog("commodity_id: {$warehousesStorage->commodity_id}, warehouse_id: {$warehousesStorage->warehouse_id}, total_mounted_count: {$total}");
        }
    }
}
