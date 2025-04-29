<?php

namespace App\Console\Commands\Manuals\Data;

use App\Commodity;
use App\CommodityWarehouse;
use App\Exceptions\LogicException;
use App\Helper;
use App\Models\WarehouseStorageCommodityBacklog;
use App\Models\WarehouseStorageTask;
use App\Models\WarehouseStorageTransferLogs;
use App\OutboundOrder;
use App\Services\Global\SysLock\SimpleRoughLock;
use App\Warehouse;
use App\WarehouseStorage;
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
        }

        // 确保该用户在当前仓库，没有分拣中之后的订单
        $existOrder = OutboundOrder::whereIn('state', [
            OutboundOrder::STATE_SORTING,
            OutboundOrder::STATE_SORTED,
            OutboundOrder::STATE_UNCHARGED,
            OutboundOrder::STATE_CHARGING,
        ])->where('user_id', $userId)
            ->orderBy('confirm_at', 'asc')
            ->exists();
        if ($existOrder) {
            $this->error("用户有分拣后，但未出库的订单，请完成后再进行操作");
            $result = false;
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
        SimpleRoughLock::forceLock(
            SimpleRoughLock::TYPE_SMALL_ORDER_CHANGE_STATE,
            1000
        );
        $commodities = Commodity::where('user_id', $userId)->get();
        $message = "开始转移{$userId} 的产品到密集区，共：{$commodities->count()} 需处理";

        $this->info($message);
        Helper::writeLog('move-user-commodity-to-stack', $message);

        \DB::transaction(function () use ($commodities, $warehouseId, $toStackContainerId, $fromStackContainerId) {
            foreach ($commodities as $commodity) {
                $containers = WarehouseStorage::where([
                    'warehouse_id' => $warehouseId,
                ])->where('commodity_id', $commodity->id)
                    ->get();
                foreach ($containers as $container) {
                    Helper::writeLog('move-user-commodity-to-stack', "开始转移流通区储位：{$container->container_id}，当前储位为商品为: {$container->commodity_id} 库存为：{$container->getTotalMountedCountAttribute()}");
                    // 1.选择一个储位：
                    $targetContainer = WarehouseStorage::query()->where([
                        'storage_area' => Warehouse::AREA_STACK,
                        'warehouse_id' => $container->warehouse_id,
                    ])->whereNull('commodity_id')
                        ->whereRaw("CAST(container_id AS BIGINT) >= {$fromStackContainerId}")
                        ->whereRaw("CAST(container_id AS BIGINT) <= {$toStackContainerId}")
                        ->orderByRaw("CAST(container_id AS BIGINT) ASC")
                        ->first();
                    if (!$targetContainer) {
                        throw new LogicException(Helper::trans('move-user-commodity-to-stack.check.no-free-stack-container'));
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

                        // 更新下架方案表
                        $backlogs = WarehouseStorageCommodityBacklog::where('batch_id', $batch->id)->get();
                        foreach ($backlogs as $backlog) {
                            Helper::writeLog('move-user-commodity-to-stack', "准备更新下架方案，把储位id更新为：{$targetContainer->id}");
                            $backlog->warehouses_storages_id = $targetContainer->id;
                            $backlog->container_id = intval($targetContainer->container_id);
                            $backlog->storage_area = $targetContainer->storage_area;
                            $backlog->save();
                        }
                        $msg = "{$container->storage_area},{$container->container_id},{$targetContainer->storage_area},{$targetContainer->container_id}";
                        file_put_contents("move-user-commodity-to-stack-list.csv", "{$container->storage_area},{$container->container_id},{$targetContainer->storage_area},{$targetContainer->container_id}");
                    }

                    // 5. 原储位释放掉, 同样传参：SOURCE_COMMODITY_TRANSFER ，这样可以无视【如果有密集区储位，流通区储位不释放的逻辑】
                    $container->tryRelease(WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER);
                    Helper::writeLog('move-user-commodity-to-stack', "转移到了密集区储位：{$targetContainer->container_id}，当前储位为商品为: {$targetContainer->commodity_id} 库存为：{$targetContainer->getTotalMountedCountAttribute()}");
                }

                // 最后发货区域改密集区
                $area = CommodityWarehouse::where([
                    'commodity_id' => $commodity->id,
                    'warehouse_id' => $warehouseId,
                ])->first();
                if ($area) {
                    $area->storage_area = Warehouse::AREA_STACK;
                    $area->save();
                }
            }
        });

        SimpleRoughLock::delete(SimpleRoughLock::TYPE_SMALL_ORDER_CHANGE_STATE);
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
