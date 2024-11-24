<?php

namespace App\Console\Commands\Ones\BigSmallMergeTwoStage\Implement;

use App\WarehouseStorageBoxCommodity;
use Godruoyi\Snowflake\LaravelSequenceResolver;
use Godruoyi\Snowflake\Snowflake;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class HandlePutInit extends Command
{
    protected $signature = 'ones:big-small-merge-two-stage:implement:handle-put-init';

    protected $description = '处理小包新的批次、批次详情、储位箱子历史数据';

    public $chunkNum = 2000;
    public function handle()
    {
        DB::transaction(function () {
            // 清楚临时表
            DB::statement('set statement_timeout=0 ');
            DB::statement('DROP TABLE IF EXISTS tmp_warehouse_storage_id_storage_batch_id;');
            // 批次处理思路，给现有小包未释放批次都拿出来，每一条都创建一个批次记录 以及批次详情
            $query = WarehouseStorageBoxCommodity::query()
                ->where('mounted_count', '>', 0)
                ->whereNull('storage_batch_id')
                ->whereNull('released_at');

            $count = $query->count();

            $bar = $this->output->createProgressBar($count);

            $batchPutStorage = [];
            $batchPutCommodity = [];
            $storageBatchIds = [];

            // 开始进行循环创建批量数据的数组
            $query->chunkById($this->chunkNum, function ($rows) use ($bar, &$batchPutStorage, &$batchPutCommodity, &$storageBatchIds) {
                foreach ($rows as $row) {
                    $bar->advance();
                    // 生成雪花 id
                    $snowflake = new Snowflake(config('snowflake.datacenter_id'), config('snowflake.worker_id'));
                    $snowflake->setSequenceResolver(new LaravelSequenceResolver(Cache::store('redis')));
                    $id = $snowflake->id();
                    // 开始整理批次数据
                    $batchPutStorage[] = [
                        'id' => $id,
                        'user_id' => $row->user_id,
                        'warehouse_id' => $row->warehouse_id,
                        'source' => $row->source,
                        'source_id' => $row->source_id,
                        'put_at' => $row->put_on_at,
                        'created_at' => $row->created_at,
                        // 批次表里面 创建时间和 更新时间是一样的，
                        //为了和大宗的数据看起来没有差异话，所以此处创建时间和更新时间保持一致
                        'updated_at' => $row->created_at,
                    ];
                    $batchPutCommodity[] = [
                        // 批次商品正常来说是不用处理 deleted_at
                        'parent_batch_id' => $id,
                        'commodity_id' => $row->commodity_id,
                        'created_at' => $row->created_at,
                        'updated_at' => $row->created_at,
                        'currency' => $row->currency,
                    ];

                    // 更新老批次对应 storage_batch_id，以插入临时表的形式来处理
                    $storageBatchIds[] = [
                        'warehouse_storage_commodity_id' => $row->id,
                        'storage_batch_id' => $id,
                    ];
                }
            });
            echo PHP_EOL;
            $insertNum = 500;
            // 创建临时表
            $this->info('创建临时表处理批量更新');
            DB::statement('
            CREATE TABLE IF NOT EXISTS tmp_warehouse_storage_id_storage_batch_id (
                warehouse_storage_commodity_id bigint NOT NULL,
                storage_batch_id bigint NOT NULL,
                PRIMARY KEY (warehouse_storage_commodity_id)
            );
        ');

            $this->info('将需要批量更新的数据插入临时表');
            collect($storageBatchIds)->chunk($insertNum)->each(function ($chunk, $index) use ($insertNum) {
                $this->line('现在处理：' . ($index * $insertNum) . ' - ' . (($index + 1) * $insertNum));
                DB::table('tmp_warehouse_storage_id_storage_batch_id')->insert($chunk->toArray());
            });
            $this->info('临时表插入完毕，开始批量更新批次id');

            $sql = <<<EOF
update v2_warehouses_storage_box_commodities as a
set storage_batch_id = b.storage_batch_id
from tmp_warehouse_storage_id_storage_batch_id as b where a.id = b.warehouse_storage_commodity_id
EOF;
            $this->info('执行sql为：' . $sql);
            DB::unprepared($sql);
            $this->info('执行完毕');

            $this->info('删除临时数据表');
            DB::statement('DROP TABLE IF EXISTS tmp_warehouse_storage_id_storage_batch_id;');

            // 这里要循环插入，直接插入会导致超时
            $this->info('开始循环插入批次数据');
            collect($batchPutStorage)->chunk($insertNum)->each(function ($chunk, $index) use ($insertNum) {
                $this->line('现在处理：' . ($index * $insertNum) . ' - ' . (($index + 1) * $insertNum));
                DB::table('warehouses_put_storage_batch')->insert($chunk->toArray());
            });
            $this->info('批次数据插入完毕');
            $this->info('现在开始循环插入批次详情数据');
            collect($batchPutCommodity)->chunk($insertNum)->each(function ($chunk, $index) use ($insertNum) {
                $this->line('现在处理：' . ($index * $insertNum) . ' - ' . (($index + 1) * $insertNum));
                DB::table('warehouses_put_commodity_batch')->insert($chunk->toArray());
            });
            $this->info('批次详情数据插入完毕');
        });
    }
}
