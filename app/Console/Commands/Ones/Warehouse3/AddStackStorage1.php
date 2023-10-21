<?php

namespace App\Console\Commands\Ones\Warehouse3;

use App\Helper;
use App\Warehouse;
use App\WarehousesStorage;
use Godruoyi\Snowflake\LaravelSequenceResolver;
use Godruoyi\Snowflake\Snowflake;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class AddStackStorage1 extends Command
{
    protected $signature = 'ones:warehouse3:add-stack-storage1';

    protected $description = '储位3.0上线后，每个仓库新增2w个空闲密集区储位';

    // 批量插入数据量
    public $batchDataNum = 2000;
    public function handle()
    {
        // 采用每个单独创建的形式，方便审计表保存创建记录，如果后续在灰度测试创建速度太慢，那么可以考虑采用批量的形式来创建
        $warehouse = Warehouse::all();

        $this->info('开始新增密集区储位');
        $this->info('仓库数量：' . $warehouse->count());
        Helper::writeLog('warehouse-3-add-stack-storage', '开始新增密集区储位');
        Helper::writeLog('warehouse-3-add-stack-storage', '仓库数量：' . $warehouse->count());

        foreach ($warehouse as $item) {
            $this->info('开始创建仓库：' . $item->id . '；的密集区储位');
            $bar = $this->output->createProgressBar(20000);
            $tempData = [];
            for ($i = 1; $i <= 20000; $i++) {
                $snowflake = new Snowflake(config('snowflake.datacenter_id'), config('snowflake.worker_id'));
                $snowflake->setSequenceResolver(new LaravelSequenceResolver(Cache::store('redis')));

                $tempData[] = [
                    'id' => $snowflake->id(),
                    'storage_area' => Warehouse::AREA_STACK,
                    'container_id' => $i,
                    'is_full' => false,
                    'warehouse_id' => $item->id,
                ];
                if ($i % $this->batchDataNum == 0) {
                    WarehousesStorage::insert($tempData);
                    // 重置数据
                    $tempData = [];
                    // 步进批量插入数据数量
                    $bar->advance($this->batchDataNum);
                }
            }
            if (count($tempData) > 0) {
                WarehousesStorage::insert($tempData);
                $bar->advance(count($tempData));
            }
            $bar->finish();
            echo PHP_EOL;
            $this->info('仓库id：' . $item->id . '；2w个密集区储位创建完毕');
            Helper::writeLog('warehouse-3-add-stack-storage', '仓库id：' . $item->id . '2w个密集区储位创建完毕');
        }
    }
}
