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

    public int $chunkNum = 1000;

    public function handle(): void
    {
        $this->info('开始进行数据处理：');
        $idMaps = [];
        // 记录一下冲突数量
        $conflictCount = 0;
        // 查询冲突id数量
        // 只拿取雪花id
        $query = DB::table('bulk_commodity_warehouses')->where('id', '<', 999999999999);
        $count = $query->count();
        $this->line('过滤数据量：' . $count);
        $bar = $this->output->createProgressBar($count);
        // 首先过滤一下，18位雪花id 是否有冲突的情况
        $query->chunkById($this->chunkNum, function ($rows) use (&$bar, &$conflictCount, &$idMaps) {
            $bar->advance($this->chunkNum);
            // 每次1000条，全部过滤下
            $exits = DB::table('commodity_warehouses')->whereIn('id', $rows->pluck('id')->toArray())->exists();
            if ($exits) {
                // 直接拿到所有数据
                $warehouseStorageList = DB::table('commodity_warehouses')->whereIn('id', $rows->pluck('id')->toArray())->get();
                // 查找到具体的冲突的id
                foreach ($rows as $row) {
                    foreach ($warehouseStorageList as $item) {
                        if ($item->id == $row->id) {
                            // 具体冲突id 找到后，生成对应雪花id
                            $snowflake = new Snowflake(config('snowflake.datacenter_id'), config('snowflake.worker_id'));
                            $snowflake->setSequenceResolver(new LaravelSequenceResolver(Cache::store('redis')));
                            $idMaps[] = [
                                'id' => $row->id,
                                'new_id' => $snowflake->id(),
                            ];
                            $conflictCount++;
                            break;
                        }
                    }
                }
            }
        });
        $this->info('处理完毕');
        echo PHP_EOL;
        $bar->finish();
        echo PHP_EOL;
        $this->line('共计冲突数量：' . $conflictCount);
        echo PHP_EOL;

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
            $this->error('映射表数据 和 冲突数量不一致');
        }
        $this->info('脚本执行完毕');
    }
}
