<?php

namespace App\Console\Commands\Manuals\Data;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\Models\WarehouseStorageTask;
use App\Models\WarehouseStorageTransferLogs;
use App\Warehouse;
use App\WarehouseCommoditiesArea;
use App\WarehousesStorage;
use Illuminate\Console\Command;

class MoveUserCommodityToStackCommand extends Command
{
    protected $signature = 'move:user-commodity-to-stack {--user_id=} {--warehouse_id=} {--from_stack_container_id=} {--to_stack_container_id=} {--move=}';

    protected $description = '给定用户， 把客户的产品转移到密集区，并设置发货区域为密集区';

    private function check($userId, $warehouseId, $fromStackContainerId, $toStackContainerId)
    {
        $commodities = Commodity::where('user_id', $userId)->get();

        $result = true;
        foreach ($commodities as $commodity) {
            // 1. 需要该用户的所有商品，都不在转移中
            $exist = WarehouseStorageTask::where([
                'source_type' => WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER,
                'commodity_id' => $commodity->id,
                'warehouse_id' => $warehouseId,
            ])->whereIn('status', [WarehouseStorageTask::STATUS_STARTING, WarehouseStorageTask::STATUS_DRAFT])
                ->exists();
            if ($exist) {
                $this->error("商品{$commodity->barCode}正在转移中，请完成后再进行操作");
                $result = false;
            }

            // 确保当前商品在当前仓库，没有待出库的任务
            $existTask = WarehouseStorageTask::where([
                'commodity_id' => $commodity->id,
                'warehouse_id' => $warehouseId,
                'status' => [WarehouseStorageTask::STATUS_STARTING, WarehouseStorageTask::STATUS_DRAFT],
            ])->where('source_type', '!=', WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER)->get();
            $existBackLog = WarehousesStorageCommoditiesBacklog::where([
                'commodity_id' => $commodity->id,
                'warehouse_id' => $warehouseId,
                'status' => WarehousesStorageCommoditiesBacklog::STATUS_DRAFT,
            ])->get();
            if ($existTask->isNotEmpty() || $existBackLog->isNotEmpty()) {
                $this->error("商品{$commodity->barCode}有未完成的出库或下架任务，请完成后再操作");
                $result = false;
            }
        }

        // 确保储位都是空闲的
        for ($i = $fromStackContainerId; $i <= $toStackContainerId; $i++) {
            $empty = WarehousesStorage::where([
                'storage_area' => Warehouse::AREA_STACK,
                'warehouse_id' => $warehouseId,
                'container_id' => $i,
            ])->whereNull('commodity_id')->exists();
            if (!$empty) {
                $this->error("仓储 $warehouseId 的密集区储位{$i}不是空的，请确认后再操作");
                $result = false;
            }
        }

        if ($result) {
            $this->info("检查通过");
        } else {
            $this->error("检查失败");
        }
        return $result;
    }

    private function move($userId, $warehouseId, $fromStackContainerId, $toStackContainerId)
    {
        $commodities = Commodity::where('user_id', $userId)->get();

        // 找到这个用户的商品，当前占据了哪些流通区储位：
        $containers = WarehousesStorage::where([
            'storage_area' => Warehouse::AREA_RACK,
            'warehouse_id' => $warehouseId,
        ])->whereIn('commodity_id', $commodities->pluck('id'))
            ->get();

        $message = "开始转移{$userId} 的产品到密集区，共：{$containers->count()} 需处理";
        $this->info($message);
        Helper::writeLog('move-user-commodity-to-stack', $message);
        \DB::transaction(function () use ($warehouseId, $toStackContainerId, $fromStackContainerId, $containers) {
            foreach ($containers as $container) {
                Helper::writeLog('move-user-commodity-to-stack', "开始转移流通区储位：{$container->container_id}，当前储位为商品为: {$container->commodity_id} 库存为：{$container->getTotalMountedCountAttribute()}");
                // 1.选择一个储位：
                $targetContainer = WarehousesStorage::where([
                    'storage_area' => Warehouse::AREA_STACK,
                    'warehouse_id' => $container->warehouse_id,
                ])->whereNull('commodity_id')
                    ->where('container_id', '>=', $fromStackContainerId)
                    ->where('container_id', '<=', $toStackContainerId)
                    ->orderBy('container_id', 'asc')
                    ->first();
                if (!$targetContainer) {
                    throw new LogicException("没有找到空闲的密集区储位");
                }

                // 2. 占据目标储位，并把原始储位的信息，复制到新的储位
                $targetContainer->commodity_id = $container->commodity_id;
                $targetContainer->take_batch_id = $container->take_batch_id;
                $targetContainer->take_batch_time = $container->take_batch_time;
                $targetContainer->maxcount = $container->maxcount;
                $targetContainer->save();

                // 3. 把批次都转到新储位上，并记一条转移记录
                $batches = $container->storageCommodity()
                    ->where('mounted_count', '>', 0)
                    ->whereNull('released_at')->get();
                foreach ($batches as $batch) {
                    $batch->container_id = $targetContainer->container_id;
                    $batch->storage_area = $targetContainer->storage_area;
                    $batch->save();
                    $transferLog = new WarehouseStorageTransferLogs([
                        'from_warehouses_storages_id' => $container->id,
                        'to_warehouses_storages_id' => $targetContainer->id,
                        'from_container_id' => $container->container_id,
                        'to_container_id' => $targetContainer->container_id,
                        'from_storage_area' => $container->storage_area,
                        'to_storage_area' => $targetContainer->storage_area,
                        'warehouse_id' => $warehouseId,
                        'commodity_id' => $batch->commodity_id,
                        'count' => $batch->mounted_count,
                        'batch_id' => $batch->id,
                        'user_id' => $batch->user_id,
                        'source' => WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER,
                        'source_id' => $batch->commodity_id,
                    ]);
                    $transferLog->save();
                }

                // 4.把发货区域修改为密集区
                $area = WarehouseCommoditiesArea::where([
                    'commodity_id' => $targetContainer->commodity_id,
                    'warehouse_id' => $warehouseId,
                ])->first();
                $area->storage_area = Warehouse::AREA_STACK;
                $area->save();

                // 5. 原储位释放掉, 同样传参：SOURCE_COMMODITY_TRANSFER ，这样可以无视【如果有密集区储位，流通区储位不释放的逻辑】
                $container->tryRelease(WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER);
                Helper::writeLog('move-user-commodity-to-stack', "转移到了密集区储位：{$targetContainer->container_id}，当前储位为商品为: {$targetContainer->commodity_id} 库存为：{$targetContainer->getTotalMountedCountAttribute()}");
            }
        });
    }

    public function handle()
    {
        $userId = $this->option('user_id');
        $move = $this->option('move');
        $warehouseId = $this->option('warehouse_id');
        $fromStackContainerId = $this->option('from_stack_container_id');
        $toStackContainerId = $this->option('to_stack_container_id');
        if (!$userId || !$warehouseId || !$fromStackContainerId || !$toStackContainerId) {
            $this->error('参数错误，需要填写所有参数');
            return 1;
        }

        $result = $this->check($userId, $warehouseId, $fromStackContainerId, $toStackContainerId);
        if (!$result) {
            return 1;
        }

        if ($move) {
            $this->move($userId, $warehouseId, $fromStackContainerId, $toStackContainerId);
        }
    }
}
