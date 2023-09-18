<?php

namespace App\Console\Commands\Ones\Warehouse3;

use App\Warehouse;
use App\WarehousesStorage;
use Illuminate\Console\Command;

class InitWarehouseStorage extends Command
{
    protected $signature = 'ones:warehouse:init-warehouse-storage';

    protected $description = '储位3.0上线后，初始化储位脚本';

    public function handle()
    {
        // 测试环境初始化思路
        // 同一个仓库的储位，一半改为流通区，一半改为密集区
        $warehouseIds = Warehouse::query()->pluck('id')->toArray();
        foreach ($warehouseIds as $warehouseId) {
            $this->line('开始处理仓库：' . $warehouseId);
            $warehouseStorages = WarehousesStorage::query()->where('warehouse_id', $warehouseId)->get();
            $this->line('仓库：' . $warehouseId . '；储位总数量：' . count($warehouseStorages));
            foreach ($warehouseStorages as $warehouseStorage) {
                if (intval($warehouseStorage->container_id) % 2 == 0) {
                    $warehouseStorage->storage_area = Warehouse::AREA_RACK;
                } else {
                    $warehouseStorage->storage_area = Warehouse::AREA_STACK;
                }
                $warehouseStorage->save();
            }
            $this->info('仓库：' . $warehouseId . '；处理完毕');
        }
    }
}
