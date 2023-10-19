<?php

namespace App\Console\Commands\Ones\Warehouse3;

use App\Helper;
use App\Warehouse;
use App\WarehousesStorage;
use Illuminate\Console\Command;

class AddStackStorage3 extends Command
{
    protected $signature = 'ones:warehouse3:add-stack-storage2';

    protected $description = '储位3.0上线后，每个仓库新增2w个空闲密集区储位';

    public function handle()
    {
        $warehouseIds = [11,12,421128421612064768,430209440315215872];
        // 采用每个单独创建的形式，方便审计表保存创建记录，如果后续在灰度测试创建速度太慢，那么可以考虑采用批量的形式来创建
        $warehouse = Warehouse::query()->whereIn('id', $warehouseIds)->get();
        $this->info('开始新增密集区储位');
        $this->info('仓库数量：' . $warehouse->count());
        Helper::writeLog('warehouse-3-add-stack-storage', '开始新增密集区储位');
        Helper::writeLog('warehouse-3-add-stack-storage', '仓库数量：' . $warehouse->count());

        foreach ($warehouse as $item) {
            $this->info('开始创建仓库：' . $item->id . '；的密集区储位');
            $bar = $this->output->createProgressBar(20000);
            for ($i = 1; $i <= 20000; $i++) {
                $bar->advance();
                $saveModel = new WarehousesStorage();
                $saveModel->storage_area = Warehouse::AREA_STACK;
                $saveModel->container_id = $i;
                $saveModel->is_full = false;
                $saveModel->warehouse_id = $item->id;
                $saveModel->save();
            }
            $bar->finish();
            echo PHP_EOL;
            $this->info('仓库id：' . $item->id . '2w个密集区储位创建完毕');
            Helper::writeLog('warehouse-3-add-stack-storage', '仓库id：' . $item->id . '2w个密集区储位创建完毕');
        }
    }
}
