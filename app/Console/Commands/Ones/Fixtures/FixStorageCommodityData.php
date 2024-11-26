<?php

namespace App\Console\Commands\Ones\Fixtures;

use App\WarehouseStorageBoxCommodity;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class FixStorageCommodityData extends Command
{
    protected $signature = 'ones:fixtures:fix-storage-commodity-data';

    protected $description = '修复储位产品仓库id等字段缺失的问题';

    public function handle()
    {
        DB::transaction(function () {
            // 首先查出来要修复的数据
            $items = WarehouseStorageBoxCommodity::query()
                ->with([
                    'box' => function ($query) {
                        $query->withTrashed(); // 包括已删除的数据
                    },
                    'box.container',
                    'commodity'
                ])
                ->whereNull('warehouse_id')
                ->whereNotNull('storage_batch_id')
                ->get();

            $count = 0;
            $this->info('需要处理的数据：' . $items->count());

            $items->each(function ($item) use (&$count) {
                $commodity = $item->commodity;
                if (empty($item->box)) {
                    $this->warn('储位产品数据：' . $item->id . '；找不到对应箱子');
                    return;
                }
                $container = $item->box->container;
                if (empty($container->warehouse_id)) {
                    $this->error('储位：' . $container->id . '；没有仓库字段，请修复');
                }
                if (empty($container->container_id)) {
                    $this->error('储位：' . $container->id . '；没有储位编号字段，请修复');
                }
                if (empty($container->storage_area)) {
                    $this->error('储位：' . $container->id . '；没有储位区域字段，请修复');
                }
                if (empty($container->container_type)) {
                    $this->error('储位：' . $container->id . '；没有储位类型字段，请修复');
                }
                if (empty($commodity->user_id)) {
                    $this->warn('储位产品数据：' . $item->id . '；找不到user_id');
                }

                if ($item->mounted_count > 0) {
                    if (!is_null($item->box->deleted_at)) {
                        $this->warn('储位产品数据：' . $item->id . '；有库存，但是箱子数据被删除了');
                    }
                }

                $changes = [
                    'warehouse_id' => $container->warehouse_id,
                    'storage_area' => $container->storage_area,
                    'container_id' => $container->container_id,
                    'user_id' => $commodity->user_id,
                ];
                $count++;
                $this->info('储位产品数据：' . $item->id . '；变动字段：' . json_encode($changes));
                $item->forceFill($changes);
                $item->save();
            });

            $this->info('处理条数：' . $count);
            $this->info('检测完毕');
        });
    }
}
