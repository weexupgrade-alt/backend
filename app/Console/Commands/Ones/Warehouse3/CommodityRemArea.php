<?php

namespace App\Console\Commands\Ones\Warehouse3;

use App\Commodity;
use App\Helper;
use App\Warehouse;
use App\WarehouseCommoditiesArea;
use App\WarehousesStorage;
use Illuminate\Console\Command;

class CommodityRemArea extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:commodity_rem:area {--save=0}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '所有active的客户的未禁用产品 库存为0的 改为初始状态（即未设置发货区域的状态）';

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
        $isSave = 1 == intval($this->option('save'));
        // 获取系统里面所有未禁用产品商品的数量
        $commodityCount = Commodity::query()->where("state", "enabled")->count();
        // 获取所有仓库数据
        $warehouse = Warehouse::all();
        $warehouseCount = $warehouse->count();
        // 需要创建的数据总量
        $dataCount = $commodityCount * $warehouseCount;
        // 创建进度条
        $bar = $this->output->createProgressBar($dataCount);
        $logFile = "delete-commodity_area-" . date('Ymd');
        Helper::writeLog($logFile, "\r\n\r\n");
        foreach ($warehouse as $item) {
            // 开始挨着处理仓库数据
            echo PHP_EOL;
            $this->info('开始处理仓库：' . $item->id);
            Commodity::query()->where("state", "enabled")
                ->chunkById(1000, function ($rows) use ($bar, $item, $isSave, $logFile) {
                    $remAreasCommodityIds = [];
                    foreach ($rows as $row) {
                        $bar->advance();
                        if (!$this->checkCommodityAreaData($row, $item)) {
                            continue;
                        }

                        $remAreasCommodityIds[] = $row->id;
                    }
                    $saveLog = "";
                    if ($isSave) {
                        if (!empty($remAreasCommodityIds)) {
                            WarehouseCommoditiesArea::query()
                                ->whereIn('commodity_id', $remAreasCommodityIds)
                                ->where('warehouse_id', $item->id)
                                ->where('storage_area', Warehouse::AREA_RACK)
                                ->delete();
                            $saveLog = ",delete";
                        }
                    }
                    foreach ($remAreasCommodityIds as $cId) {
                        $tmpLog = "{$cId},{$item->id}," . Warehouse::AREA_RACK . $saveLog . "\r\n";
                        $this->info($tmpLog);
                        Helper::writeLog($logFile, $tmpLog);
                    }
                });
        }
        $bar->finish();
        echo PHP_EOL;
    }

    /**
     * 检查如果发货区域为流通区，且库存为0，此产品需要改为初始状态，没有发货区域
     * 上线储位3.0后也可能有上下架，只是目前系统内没库存了，那实际上也可以初始化然后重新设置（仅这一次）
     * @param Commodity $commodity
     * @param Warehouse $warehouse
     * @return bool
     */
    private function checkCommodityAreaData(Commodity $commodity, Warehouse $warehouse): bool
    {
        $commodityId = $commodity->id;
        $warehouseId = $warehouse->id;
        //当前为默认的流通区发货
        $warehouseCommodityArea = WarehouseCommoditiesArea::query()
            ->where('commodity_id', $commodityId)
            ->where('warehouse_id', $warehouseId)
            ->where('storage_area', Warehouse::AREA_RACK)
            ->first();
        if (!$warehouseCommodityArea) {
            return false;
        }
        //当前无占用储位，就代表库存为0
        $checkStorageCount = WarehousesStorage::query()->where([
            'warehouse_id' => $commodityId,
            'commodity_id' => $warehouseId
        ])->count();
        if ($checkStorageCount > 0) {
            return false;
        }
        /*//area表数据是储位3.0发布当天初始化的。初始化时created_at和updated_at都为NULL，因为当时初始化脚本是批量写入数据，所以没设置到created_at和updated_at值
        if (!is_null($warehouseCommodityArea->created_at) || !is_null($warehouseCommodityArea->updated_at)) {
            return false;
        }

        //当前无占用储位，库存为0
        $checkStorageCount = WarehousesStorage::query()->where([
            'warehouse_id' => $commodityId,
            'commodity_id' => $warehouseId
        ])->count();
        //没有过任务
        $checkTaskCount = WarehouseStorageTask::query()->where([
            'warehouse_id' => $commodityId,
            'commodity_id' => $warehouseId
        ])->count();
        //没有锁定过库存方案
        $checkBackLogCount = WarehousesStorageCommoditiesBacklog::query()->where([
            'warehouse_id' => $commodityId,
            'commodity_id' => $warehouseId
        ])->count();

        if ($checkStorageCount > 0 || $checkTaskCount > 0 || $checkBackLogCount > 0) {
            return false;
        }*/
        return true;
    }
}
