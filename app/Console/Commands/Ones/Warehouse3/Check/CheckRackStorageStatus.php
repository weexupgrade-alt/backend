<?php

namespace App\Console\Commands\Ones\Warehouse3\Check;

use App\Warehouse;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Illuminate\Console\Command;

class CheckRackStorageStatus extends Command
{
    protected $signature = 'ones:warehouse3:check:rack-storage-status';

    protected $description = '储位3.0上线后，检查流通区储位数据是否正常';

    public function handle()
    {
        $this->info('储位3.0上线后，检查流通区储位数据是否正常');
        // 检查储位的两个方面
        // 循环每个流通区有商品的储位，查看最大数量的填写是否正确，is_full 是否正确填写
        $warehouses = Warehouse::all();
        foreach ($warehouses as $warehouse) {
            $this->line('开始检查仓库：' . $warehouse->id . '；的有商品的储位是否正确设置');

            $count = WarehousesStorage::query()
                ->where('warehouse_id', $warehouse->id)
                ->whereNotNull('commodity_id')
                ->count();
            $bar = $this->output->createProgressBar($count);
            // 继续正常运行
            WarehousesStorage::query()
                ->where('warehouse_id', $warehouse->id)
                ->whereNotNull('commodity_id')
                ->chunkById(1000, function ($rows) use ($warehouse, $bar) {
                    foreach ($rows as $row) {
                        if ($row->is_full == false) {
                            $this->error('仓库：' . $warehouse->id . '；储位id：' . $row->id . '；is_full 属性不为true');
                        }

                        // 查看最大数量填写是否正确
                        $mountedCount = WarehousesStorageCommodity::query()
                            ->where('commodity_id', $row->commodity_id)
                            ->where('container_id', $row->container_id)
                            ->sum('mounted_count');
                        if ($row->maxcount != $mountedCount) {
                            $this->error('仓库：' . $warehouse->id . '；储位id：' . $row->id . '；最大存放数量不一致，储位最大存放数量为：' . $row->maxcount . '；商批次品表现有存储数量为：' . $mountedCount);
                        }
                        $bar->advance();
                    }
                });
            $bar->finish();
            echo PHP_EOL;
            $this->info('检测完毕');
        }
    }
}
