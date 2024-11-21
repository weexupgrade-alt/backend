<?php

namespace App\Console\Commands\Ones\Fixtures;

use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class TempFixStageData extends Command
{
    protected $signature = 'ones:fix:temp-fix-stage-data';

    protected $description = '修复stage 储位相关数据，直接软删';

    public function handle()
    {
        $unique = DB::table('unique_commodities')
            ->get()
            ->keyBy('id');

        // 需要清理的数据，
        // 储位箱子物品表：软删 v2_warehouses_storage_box_commodities
        // 储位表：储位初始化 v2_warehouses_storages
        // 储位箱子表：软删 v2_warehouses_storage_boxes
        // 储位占据历史，直接释放 v2_storage_histories

        $query = WarehouseStorageBoxCommodity::query()
            ->whereNotNull('commodity_id')
            ->where('mounted_count', '>', 0);
        $bar = $this->output->createProgressBar($query->count());
        DB::transaction(function () use ($query, $bar, $unique) {
            $this->info('开始处理数据');
            $query->chunkById(1000, function ($items) use (&$bar, $unique) {
                foreach ($items as $item) {
                    $bar->advance();
                    // 查看一下当前储位箱子物品表的产品是否存在于 unique内
                    if (empty($item->commodity)) {
                        // 储位表：储位初始化
                        /** @var WarehouseStorage $storage */
                        $storage = DB::table('v2_warehouses_storages')
                            ->where('warehouse_id', $item->warehouse_id)
                            ->where('container_id', $item->container_id)
                            ->where('storage_area', $item->storage_area)
                            ->first();
                        if ($storage) {
                            DB::table('v2_warehouses_storages')
                                ->where('warehouse_id', $item->warehouse_id)
                                ->where('container_id', $item->container_id)
                                ->where('storage_area', $item->storage_area)
                                ->update([
                                    'user_id'         => null,
                                    'source'          => null,
                                    'take_batch_id'   => null,
                                    'take_batch_time' => null,
                                    'is_transport'    => false,
                                    'commodity_id'    => null,
                                    'maxcount'        => 0
                                ]);
                            //储位占据历史，直接释放 v2_storage_histories
                            DB::table('v2_storage_histories')
                                ->where('container_id', $storage->id)
                                ->whereNull('released_at')
                                ->update([
                                    'released_at' => Carbon::now(),
                                ]);
                            // 储位箱子表：软删 v2_warehouses_storage_boxes
                            DB::table('v2_warehouses_storage_boxes')
                                ->where('container_id', $storage->id)
                                ->update([
                                    'deleted_at' => Carbon::now(),
                                ]);
                            // 删除储位箱子物品表
                            $item->delete();
                        }
                    }
                }
            });
            //表示完成
            $bar->finish();
            //回滚事务
            $this->info('处理完成');
        });
    }
}
