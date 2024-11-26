<?php

namespace App\Console\Commands\Ones\BigSmallMergeTwoStage\Implement;

use App\Warehouse;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
use Godruoyi\Snowflake\LaravelSequenceResolver;
use Godruoyi\Snowflake\Snowflake;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class HandleHistoryInit extends Command
{
    protected $signature = 'ones:big-small-merge-two-stage:implement:handle-history-init';

    protected $description = '处理小包储位占据历史的历史数据';

    public $chunkNum = 2000;

    public function handle()
    {
        DB::transaction(function () {
            // 所有现在正在占用的储位都要生成储位历史信息
            $query = WarehouseStorage::query()
                ->whereNotNull('commodity_id');
            $count = $query->count();

            $bar = $this->output->createProgressBar($count);

            $data = [];
            $query->chunkById($this->chunkNum, function ($rows) use ($bar, &$data) {
                $storageCommodityList = WarehouseStorageBoxCommodity::query()
                    ->whereIn('id', $rows->pluck('take_batch_id')->toArray())
                    ->get()
                    ->keyBy('id');
                foreach ($rows as $row) {
                    $bar->advance();
                    // 生成雪花 id
                    $snowflake = new Snowflake(config('snowflake.datacenter_id'), config('snowflake.worker_id'));
                    $snowflake->setSequenceResolver(new LaravelSequenceResolver(Cache::store('redis')));
                    $id = $snowflake->id();

                    // 这里要拿到当前储位最早的批次
                    if (empty($row->take_batch_id)) {
                        // 说明最老批次都被锁定完了， 那么就人工手动去查询拿取
                        $storageCommodity = WarehouseStorageBoxCommodity::query()
                            ->where([
                                'container_id' => $row->container_id,
                                'storage_area' => $row->storage_area,
                                'warehouse_id' => $row->warehouse_id,
                                'commodity_id' => $row->commodity_id,
                            ])
                            ->whereNull('released_at')
                            ->orderBy('put_on_at')
                            ->first();
                        if (empty($storageCommodity) && $row->storage_area == Warehouse::AREA_STACK) {
                            throw new \Exception($row->id . '；找不到 可以用的最老批次');
                        } elseif (empty($storageCommodity) && $row->storage_area == Warehouse::AREA_RACK) {
                            // 流通区 批次都释放了， 但是储位还没释放，那么可能这个商品占据的还有密集区
                            $storageCommodity = WarehouseStorageBoxCommodity::query()
                                ->where([
                                    'storage_area' => Warehouse::AREA_STACK,
                                    'warehouse_id' => $row->warehouse_id,
                                    'commodity_id' => $row->commodity_id,
                                ])
                                ->whereNull('released_at')
                                ->orderBy('put_on_at')
                                ->first();
                            if (empty($storageCommodity)) {
                                throw new \Exception($row->id . '；找不到 可以用的最老批次');
                            }
                        }
                    } else {
                        $storageCommodity = $storageCommodityList[$row->take_batch_id];
                    }
                    $data[] = [
                        'id' => $id,
                        'container_id' => $row->id,
                        'user_id' => $storageCommodity->user_id,
                        'type' => WarehouseStorage::TYPE_BOX,
                        'held_at' => $storageCommodity->put_on_at,
                        'released_at' => null,
                        'created_at' => $storageCommodity->put_on_at,
                        'updated_at' => $storageCommodity->put_on_at,
                        'source' => $storageCommodity->source,
                        'last_paid_at' => null,
                        'next_paid_at' => $storageCommodity->put_on_at,
                        'last_executed_at' => null,
                        'currency' => $storageCommodity->currency,
                    ];
                }
            });
            echo PHP_EOL;

            $insertNum = 500;
            // 这里要循环插入，直接插入会导致超时
            $this->info('开始循环插入储位占据历史数据');
            collect($data)->chunk($insertNum)->each(function ($chunk, $index) use ($insertNum) {
                $this->line('现在处理：' . ($index * $insertNum) . ' - ' . (($index + 1) * $insertNum));
                DB::table('storage_histories')->insert($chunk->toArray());
            });
            $this->info('批次数据插入完毕');
        });
    }
}
