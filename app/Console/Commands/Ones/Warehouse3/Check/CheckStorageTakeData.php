<?php

namespace App\Console\Commands\Ones\Warehouse3\Check;

use App\Helper;
use App\Warehouse;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Illuminate\Console\Command;

class CheckStorageTakeData extends Command
{
    protected $signature = 'ones:warehouse3:check:storage-take-data';

    protected $description = '储位3.0上线后，检查所有有商品的储位，take相关数据是否正确设置';

    public function handle()
    {
        $this->info('储位3.0上线后，检查所有有商品的储位，take相关数据是否正确设置');

        $count = WarehousesStorage::query()
            ->where('storage_area', Warehouse::AREA_RACK)
            ->whereNotNull('commodity_id')
            ->count();

        $bar = $this->output->createProgressBar($count);
        // 直接轮询所有有商品的流通区储位，因为密集区储位是新创建的，不需要去检测
        WarehousesStorage::query()
            ->where('storage_area', Warehouse::AREA_RACK)
            ->whereNotNull('commodity_id')
            ->chunkById(1000, function ($rows) use ($bar) {
                foreach ($rows as $row) {
                    $bar->advance();

                    // 开始进行检查
                    // 检查数据是否存在，
                    if (empty($row->take_batch_id) || empty($row->take_batch_time)) {
                        $this->error('储位ID：' . $row->id . '；商品ID：' . $row->commodity_id . '；take属性为空，请及时检查');
                    }
                    // 查询最早批次，查看数据写入情况是否正常
                    // 查找储位最早批次
                    $warehouseStorageCommodity = WarehousesStorageCommodity::query()
                        ->where('warehouse_id', $row->warehouse_id)
                        ->where('container_id', $row->container_id)
                        ->where('mounted_count', ">", 0)
                        ->orderBy("put_on_at", "asc")
                        ->first();
                    if (!$warehouseStorageCommodity) {
                        $this->error('最早批次没有可用的商品库存了：储位ID：' . $row->id . '；commodity_id：' . $row->commodity_id);
                    }
                    if ($row->take_batch_id != $warehouseStorageCommodity->id) {
                        $this->error('take_batch_id 不一致！储位ID：' . $row->id . ';最早批次id：' . $warehouseStorageCommodity->id . '；');
                    }
                    if ($row->take_batch_time != $warehouseStorageCommodity->put_on_at) {
                        $this->error('put_on_at 不一致！储位ID：' . $row->id . ';最早批次id：' . $warehouseStorageCommodity->id . '；');
                    }
                }
            });

        $bar->finish();
        echo PHP_EOL;
        $this->info('检查完毕');
    }
}
