<?php

namespace App\Console\Commands\Ones\BigSmallMergeTwoStage\AddStorageTray;

use App\Warehouse;
use Carbon\Carbon;
use Godruoyi\Snowflake\LaravelSequenceResolver;
use Godruoyi\Snowflake\Snowflake;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class AddTrayStorage extends Command
{
    protected $signature = 'ones:big-small-merge-two-stage:add-storage-tray';

    protected $description = '新增卡板区储位';

    public function handle()
    {
        // 默认每个仓库新增1w个卡板区储位
        $this->info('查询所有仓库');
        $warehouses = Warehouse::all();

        $insertData = [];

        // 创建测试，这里只创建出来10个，要不然会拖慢单元测试运行，实际运行的时候再来修改这里的数据
        $start = 20001;
        $end = 20010;

        $this->info('整理进度条');
        $bar = $this->output->createProgressBar(($end - $start) * $warehouses->count());

        $this->info('开始循环整理数据');
        foreach ($warehouses as $warehouse) {
            for ($i = $start; $i <= $end; $i ++) {
                // 生成雪花 id
                $snowflake = new Snowflake(config('snowflake.datacenter_id'), config('snowflake.worker_id'));
                $snowflake->setSequenceResolver(new LaravelSequenceResolver(Cache::store('redis')));
                $id = $snowflake->id();
                // 生成数据
                $insertData[] = [
                    'id' => $id,
                    'container_id' => $i,
                    'warehouse_id' => $warehouse->id,
                    'data_type' => 'commodity',
                    'storage_area' => Warehouse::AREA_STACK,
                    'container_type' => Warehouse::CONTAINER_AREA_TYPE_TRAY,
                    'created_at' => Carbon::now(),
                    'updated_at' => Carbon::now(),
                ];
                $bar->advance();
            }
        }

        echo PHP_EOL;
        $insertNum = 500;
        // 开始批量插入数据
        // 这里要循环插入，直接插入会导致超时
        $this->info('开始循环插入批次数据');
        collect($insertData)->chunk($insertNum)->each(function ($chunk, $index) use ($insertNum) {
            $this->line('现在处理：' . ($index * $insertNum) . ' - ' . (($index + 1) * $insertNum));
            DB::table('v2_warehouses_storages')->insert($chunk->toArray());
        });
    }
}
