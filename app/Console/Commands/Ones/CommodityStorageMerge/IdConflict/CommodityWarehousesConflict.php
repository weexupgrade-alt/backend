<?php

namespace App\Console\Commands\Ones\CommodityStorageMerge\IdConflict;

use Godruoyi\Snowflake\LaravelSequenceResolver;
use Godruoyi\Snowflake\Snowflake;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class CommodityWarehousesConflict extends Command
{
    protected $signature = 'ones:commodity-storage-merge:id-conflict:commodity-warehouses-id-conflict';

    protected $description = '处理库存锁定表id冲突';

    public function handle(): void
    {
        // 所有的表数据都给清了，重新写入
        DB::statement("TRUNCATE TABLE commodity_warehouse_old_ids_map;");

        $this->info('开始进行数据处理：');
        $idMaps = [];
        // 查询冲突id数量
        $conflictIds = DB::select('select id from bulk_commodity_warehouses intersect select id from commodity_warehouses order by id asc');
        // 记录一下冲突数量
        $conflictCount = count($conflictIds);
        // 查询冲突id数量
        // 只拿取雪花id
        $this->line('冲突id数量：' . $conflictCount);
        $bar = $this->output->createProgressBar($conflictCount);

        foreach ($conflictIds as $conflictId) {
            // 具体冲突id 找到后，生成对应雪花id
            $snowflake = new Snowflake(config('snowflake.datacenter_id'), config('snowflake.worker_id'));
            $snowflake->setSequenceResolver(new LaravelSequenceResolver(Cache::store('redis')));
            $idMaps[] = [
                'id' => $conflictId->id,
                'new_id' => $snowflake->id(),
            ];
            $bar->advance();
        }
        $bar->finish();
        echo PHP_EOL;

        $this->info('处理完毕');
        $bar->finish();
        $this->line('共计冲突数量：' . $conflictCount);

        $this->line('开始循环插入数据到储位id映射表');
        DB::transaction(function () use ($idMaps) {
            // 这里要循环插入，直接插入会导致超时
            $insertNum = 20000;
            collect($idMaps)->chunk($insertNum)->each(function ($chunk, $index) use ($insertNum) {
                $this->line('现在处理：' . ($index * $insertNum) . ' - ' . (($index + 1) * $insertNum));
                DB::table('commodity_warehouse_old_ids_map')->insert($chunk->toArray());
            });
            $this->info('数据批量插入映射表完毕');
        });

        // 查看映射表数据量是否对照得上
        $count = DB::table('commodity_warehouse_old_ids_map')->count();
        if ($count != $conflictCount) {
            $this->error('映射表数据 和 冲突数量不一致，映射表数据量：' . $count . '；实际冲突数量：' . $conflictCount);
        } else {
            $this->info('脚本执行完毕');
        }
    }
}
