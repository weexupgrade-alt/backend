<?php

namespace App\Console\Commands\Ones\CommodityStorageMerge\IdConflict;

use Godruoyi\Snowflake\LaravelSequenceResolver;
use Godruoyi\Snowflake\Snowflake;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class StorageIdConflict extends Command
{
    protected $signature = 'ones:commodity-storage-merge:id-conflict:storage-id-conflict';

    protected $description = '处理储位管理id冲突，写入对应关系对照表';

    public function handle(): void
    {
        // 所有的表数据都给清了，重新写入
        DB::statement("TRUNCATE TABLE warehouses_storage_old_ids_map;");

        $this->info('开始进行数据处理：');
        $idMaps = [];
        // 查询冲突id数量
        $conflictIds = DB::select('select id from bulk_warehouse_storages intersect select id from warehouses_storages');
        // 记录一下冲突数量
        $conflictCount = count($conflictIds);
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

        $this->line('开始批量插入数据到储位id映射表');
        DB::table('warehouses_storage_old_ids_map')->insert($idMaps);
        $this->info('数据批量插入映射表完毕');
        // 查看映射表数据量是否对照得上
        $count = DB::table('warehouses_storage_old_ids_map')->count();
        if ($count != $conflictCount) {
            $this->error('映射表数据 和 冲突数量不一致');
            return;
        }
        $this->info('脚本执行完毕');
    }
}
