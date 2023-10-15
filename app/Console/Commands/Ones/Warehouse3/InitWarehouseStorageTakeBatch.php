<?php

namespace App\Console\Commands\Ones\Warehouse3;

use App\Helper;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Illuminate\Console\Command;

class InitWarehouseStorageTakeBatch extends Command
{
    protected $signature = 'ones:warehouse3:init-warehouse-storage-take-batch';

    protected $description = '储位3.0上线后，初始化储位，填充储位takeBatch字段';

    public $chunkCount = 1000;

    public function handle()
    {
        $this->info('开始填充储位表takeBatch字段');
        Helper::writeLog('warehouse-3-init-warehouse-storage-take-batch', '开始填充储位表takeBatch字段');
        $count = WarehousesStorage::query()->count();
        $bar = $this->output->createProgressBar($count);

        WarehousesStorage::query()->chunkById($this->chunkCount, function ($rows) use ($bar) {
            foreach ($rows as $row) {
                $bar->advance();

                if (!$row->commodity_id) {
                    continue;
                }
                // 查找储位最早批次
                $warehouseStorageCommodity = WarehousesStorageCommodity::query()
                    ->where('warehouse_id', $row->warehouse_id)
                    ->where('container_id', $row->container_id)
                    ->where('mounted_count', ">", 0)
                    ->orderBy("put_on_at", "asc")
                    ->first();
                if ($warehouseStorageCommodity) {
                    Helper::writeLog('warehouse-3-init-warehouse-storage-take-batch', '查找到信息，开始修改数据：' . $row->id . '；take_batch_id：' . $warehouseStorageCommodity->id . 'take_batch_time：' . $warehouseStorageCommodity->put_on_at);
                    $row->take_batch_id = $warehouseStorageCommodity->id;
                    $row->take_batch_time = $warehouseStorageCommodity->put_on_at;
                    $row->save();
                } else {
                    $this->error('最早批次没有可用的商品库存了：' . $row->id . '；commodity_id：' . $row->commodity_id);
                    Helper::writeLog('warehouse-3-init-warehouse-storage-take-batch', '最早批次没有可用的商品库存了：' . $row->id . '；commodity_id：' . $row->commodity_id);
                }
            }
        });

        $bar->finish();
        echo PHP_EOL;
    }
}
