<?php

namespace App\Console\Commands\Ones\ClearDataCommand;

use App\CommodityWarehouse;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class UpdateCommodityWarehousesStorageArea extends Command
{
    protected $signature = 'ones:clear-data-command:update-commodity_warehouses-storage_area';

    protected $description = '迁移warehouses_commodities_areas表的值到commodity_warehouses表';

    public function handle()
    {
        $commodityWarehouseTable = (new CommodityWarehouse())->getTable();
        $areaTable = (new CommodityWarehouse())->getTable();
        $oldCount = CommodityWarehouse::query()->where("storage_area", "")->count();
        if ($oldCount > 0) {
            $this->info("开始更新，共有" . $oldCount . "条数据");
            $updateSql = "UPDATE {$commodityWarehouseTable} as c SET storage_area=a.storage_area
                 FROM {$areaTable} as a
                 WHERE a.warehouse_id=c.warehouse_id AND a.commodity_id = c.commodity_id;";
            DB::statement($updateSql);
            $newCount = CommodityWarehouse::query()->where("storage_area", "")->count();
            $this->info("更新完成，共有" . $newCount . "条storage_area字段已有值");
        } else {
            //检查2个表关联是否一致
            $checkCount = CommodityWarehouse::query()->leftJoin($areaTable, function ($query) use ($areaTable, $commodityWarehouseTable) {
                $query->on("{$areaTable}.warehouse_id", '=', "{$commodityWarehouseTable}.warehouse_id")
                    ->on("{$areaTable}.commodity_id", '=', "{$commodityWarehouseTable}.commodity_id")
                    ->on("{$areaTable}.storage_area", '=', "{$commodityWarehouseTable}.storage_area");
            })->whereNull("{$areaTable}.id")->count();
            if ($checkCount > 0) {
                $this->error("还有｛$checkCount}条数据关联不一致，请检查");
            } else {
                $this->info("数据一致，一切正常");
            }
        }
    }
}
