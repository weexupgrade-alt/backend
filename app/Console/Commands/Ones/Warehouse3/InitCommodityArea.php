<?php

namespace App\Console\Commands\Ones\Warehouse3;

use App\Commodity;
use App\Warehouse;
use App\WarehouseCommoditiesArea;
use Illuminate\Console\Command;

class InitCommodityArea extends Command
{
    protected $signature = 'ones:warehouse3:init-commodity-area';

    protected $description = '储位3.0上线后，初始化所有商品的发货区域，全部都初始化为流通区';

    public $chunkCount = 1000;

    public function handle()
    {
        // 获取系统里面所有商品的数量
        $commodityCount = Commodity::query()->count();
        // 获取所有仓库数据
        $warehouse = Warehouse::all();
        $warehouseCount = $warehouse->count();
        // 需要创建的数据总量
        $dataCount = $commodityCount * $warehouseCount;
        // 创建进度条
        $bar = $this->output->createProgressBar($dataCount);

        foreach ($warehouse as $item) {
            // 开始挨着处理仓库数据
            echo PHP_EOL;
            $this->line('开始处理仓库：' . $item->id);
            Commodity::query()->chunkById($this->chunkCount, function ($rows) use ($bar, $item) {
                $tempData = [];
                foreach ($rows as $row) {
                    $bar->advance();
                    // 如果已经存在，则跳过创建
                    $warehouseCommodityAreaExits = WarehouseCommoditiesArea::query()
                        ->where('commodity_id', $row->id)
                        ->where('warehouse_id', $item->id)
                        ->exists();
                    if ($warehouseCommodityAreaExits) {
                        continue;
                    }

                    $tempData[] = [
                        'commodity_id' => $row->id,
                        'warehouse_id' => $item->id,
                        'storage_area' => Warehouse::AREA_RACK,
                    ];
                }
                WarehouseCommoditiesArea::insert($tempData);
            });
        }
        $bar->finish();
        echo PHP_EOL;
    }
}
