<?php

namespace App\Console\Commands\Ones\Warehouse3\Check;

use App\Commodity;
use App\Warehouse;
use App\WarehouseCommoditiesArea;
use Illuminate\Console\Command;

class CheckCommodityArea extends Command
{
    protected $signature = 'ones:warehouse3:check:commodity-area';

    protected $description = '储位3.0上线后，检查商品是否在所有仓库都有发货区域';

    public function handle()
    {
        $this->info('储位3.0上线后，检查商品是否在所有仓库都有发货区域');
        $commodityCount = Commodity::query()->count();

        $bar = $this->output->createProgressBar($commodityCount);

        $warehouses = Warehouse::all();

        Commodity::query()->chunkById(1000, function ($rows) use ($bar, $warehouses) {
            foreach ($rows as $row) {
                // 查看是否每个仓库都有发货区域
                $commodityAreas = WarehouseCommoditiesArea::query()
                    ->where([
                        'commodity_id' => $row->id
                    ])
                    ->get();
                if ($commodityAreas->isEmpty()) {
                    $this->error('商品ID：' . $row->id . '；没有设置发货区域');
                }
                // 首先查看数量是否可以和仓库对应的上
                if ($commodityAreas->count() != $warehouses->count()) {
                    $this->error('商品ID：' . $row->id . '；商品发货区域数量和仓库数量对应不上');
                }
                foreach ($commodityAreas as $area) {
                    if (!in_array($area->warehouse_id, $warehouses->pluck('id')->toArray())) {
                        $this->error('商品ID：' . $row->id . '；仓库ID：' . $area->warehouse_id . '；不在系统仓库id内');
                    }
                    if ($area->storage_area != Warehouse::AREA_RACK) {
                        $this->error('商品ID：' . $row->id . '；发货区域ID：' . $area->id . '；发货区域不是流通区');
                    }
                }
                $bar->advance();
            }
        });
        $bar->finish();
        echo PHP_EOL;
        $this->info('检测完毕');
    }
}
