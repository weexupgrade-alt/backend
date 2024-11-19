<?php

namespace App\Console\Commands\Ones\BigSmallMergeTwoStage\Temp;

use App\BulkWarehouseStorage;
use App\Services\Charge\Manager\PutCommodityBatchManager;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

class TempSeeChargeCount extends Command
{
    protected $signature = 'ones:big-small-merge-two-stage:temp-see-charge-count';

    protected $description = '用老的组织数据源的形式，和新的组织数据源的形式，来比对一下最终扣费的条数';

    public function handle()
    {
        $this->info('根据老的组织数据形式，来整理小包扣费需要扣的条数');

        $oldModel = WarehouseStorageBoxCommodity::query()
            ->select(['id'])
            ->where('mounted_count', '>', 0)
            ->get();

        $oldCount = $oldModel->count();
        $this->info("老的数据组织形式，拿出来需要扣费的条数为：{$oldCount}");

        // 看下老的数据
        $oldIds = $oldModel->pluck('id')->toArray();

        $this->info('开始根据新的数据组织形式，去拿取需要扣的条数');
        /** @var Collection|null $result */
        $result = PutCommodityBatchManager::getAllChargeables();
        $newCount = 0;
        $newIds = [];
        $this->info('正在查询新版数据');

        // 这里数据查询出来太多了，挨着再去查询太慢了，尝试批量查询
        $batchSelect = $result->map(function ($item) {
            return ['commodity_id' => $item->commodity_id, 'storage_batch_id' => $item->parent_batch_id];
        });
        // 这里要循环来查，直接查会报错
        $chunkNum = 1000;
        $batchSelect->chunk($chunkNum)->each(function ($sqlStr, $index) use ($chunkNum, &$newCount, &$newIds) {
            $this->line('现在处理：' . ($index * $chunkNum) . ' - ' . (($index + 1) * $chunkNum));
            $values = implode(', ', array_map(function ($condition) {
                return "('" . implode("', '", $condition) . "')";
            }, $sqlStr->toArray()));
            $newModel = WarehouseStorageBoxCommodity::query()
                ->whereRaw("(commodity_id, storage_batch_id) in ({$values})")
                ->where('mounted_count', '>', 0)
                ->whereHas('box.container.histories', function ($query) {
                    // 这里有一个 BulkWarehouseStorage的调用，等到三阶段的时候，会将 来源从 InventoryLog 移出来
                    // 到时候在修改下这里的大宗调用
                    $types = [BulkWarehouseStorage::SOURCE_RETURN_PLAN_ENTRY, WarehouseStorage::TYPE_BOX, WarehouseStorage::TYPE_TRUCK];
                    return $query->whereRaw('released_at is null and source != ? and (type = ? or type = ?)', $types);
                })
                ->get();
            $newCount += $newModel->count();
            $newIds = array_merge(
                $newIds,
                $newModel->pluck('id')->toArray()
            );
        });

        echo PHP_EOL;

        $this->info("旧版：{$oldCount} | 新版：{$newCount}");

        $diff1 = array_diff($oldIds, $newIds);
        if (count($diff1) > 0) {
            $this->error('旧版中存在，但是新版不存在的数据');
            print_r($diff1);
        }
        $diff2 = array_diff($newIds, $oldIds);
        if (count($diff2) > 0) {
            $this->error('新版中存在，但是旧版中不存在的数据');
            print_r($diff2);
        }
    }
}
