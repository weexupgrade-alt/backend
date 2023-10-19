<?php

namespace App\Console\Commands\Ones\Warehouse3;

use App\Warehouse;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class InitWarehouseStorageAreaRack extends Command
{
    //1,2,3,4,5
    //6,7,8,9,10
    //11,12,421128421612064768,430209440315215872
    protected $signature = 'ones:warehouse3:init-warehouse-storage-area-rack {--warehouse=1,2,3,4,5}';

    protected $description = '储位3.0上线后，初始化储位脚本，将现有储位全部修改为流通区，设置最大数量，以及改为放满';

    public $chunkCount = 1000;

    public function handle()
    {
        $this->line('开始将现有所有小包储位区域初始化为流通区');

        $warehouseIds = $this->option('warehouse');
        $warehouseIds = explode(',', $warehouseIds);

        $count = WarehousesStorage::query()
            ->whereIn('warehouse_id', $warehouseIds)
            ->count();
        $bar = $this->output->createProgressBar($count);
        // 修改所有的储位区域为流通区
        WarehousesStorage::query()
            ->whereIn('warehouse_id', $warehouseIds)
            ->chunkById($this->chunkCount, function ($rows) use ($bar) {
                DB::transaction(function () use ($rows, $bar) {
                    foreach ($rows as $model) {
                        $model->storage_area = Warehouse::AREA_RACK;
                        // 如果储位有商品，那么设置最大存放数量和当前储位商品数量一致
                        // 并且将储位改为放满
                        if ($model->commodity_id) {
                            $mountedCount = WarehousesStorageCommodity::query()
                                ->where('commodity_id', $model->commodity_id)
                                ->where('container_id', $model->container_id)
                                ->sum('mounted_count');
                            $model->maxcount = $mountedCount;
                            $model->is_full = true;
                        }
                        $model->save();
                        $bar->advance();
                    }
                });
            });
        $bar->finish();
        echo PHP_EOL;
        $this->info('修改完成');
    }
}
