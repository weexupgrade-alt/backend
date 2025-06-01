<?php

namespace App\Console\Commands\Manuals;

use App\AdminUser;
use App\Commodity;
use App\CommodityWarehouse;
use App\Exceptions\LogicException;
use App\Helper;
use App\Models\WarehouseStorageCommodityBacklog;
use App\Models\WarehouseStorageTask;
use App\Warehouse;
use App\WarehouseStorage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * 执行方式
 *      1.先提前根据转入规则生成转入储位的数据：
 *              php artisan commodity:transfer-import --file=transfer_1117.csv --rule=rule2
 *              然后把输出的日志数据放到一个csv文件里。用做下一步来执行转移
 *      2.执行转移
 *              php artisan commodity:transfer-import --file=transfer_console_1117.csv
 */
class CommodityTransferCommand extends Command
{
    protected $signature = 'commodity:transfer-import {--file=} {--rule=}';

    protected $description = '产品库内转移批量处理';

    public function handle(): void
    {
        $file = $this->option('file');
        $rule = $this->option('rule');

        if (!$file) {
            $this->error('请指定文件路径');
            return;
        }

        if ($rule) {
            if (!method_exists($this, $rule)) {
                $this->error('规则' . $rule . '不存在');
                return;
            }
        }

        try {
            /** @psalm-suppress InvalidScalarArgument */
            Storage::put("commodity_transfer_import.csv", file_get_contents($file));
        } catch (\Exception $e) {
            $this->error('文件下载失败');
            return;
        }

        $csvFileName = storage_path('app/commodity_transfer_import.csv');
        $handle = fopen($csvFileName, "r");
        $sheets = [];
        while ($row = fgetcsv($handle, 0, ",")) {
            $sheets[] = $row;
        }
        fclose($handle);

        $data = $sheets;
        // 去掉第一行，因为第一行是表头
        array_shift($data);
        $this->line("共有" . count($data) . "条数据需要处理");

        if ($rule) {
            call_user_func([$this, $rule], $data);
        } else {
            $this->transferStart($data);
        }
        Storage::delete("commodity_transfer_import.csv");
    }

    /**
     *  //同区转移
     *  在10001-16000之间就是有储位的 转移的话就给并到一起
     *  在10001-16000之间没有储位，则在10001-16000之间取最小空闲储位来放
     * @return void
     */
    public function rule1($data)
    {
        $newStorages = [];
        foreach ($data as $item) {
            $barCode = $item[1];
            $warehouseId = $item[0];
            $count = $item[2];
            $fromArea = $item[3];
            if ($fromArea == '密集区') {
                $fromArea = 'stack';
            } elseif ($fromArea == '流通区') {
                $fromArea = 'rack';
            }
            $fromContainerId = $item[4];
            $toArea = $item[5];
            if ($toArea == '密集区') {
                $fromArea = 'stack';
            } elseif ($toArea == '流通区') {
                $fromArea = 'rack';
            }
            $toContainerId = $item[6];
            $orderArea = $item[7];

            $commodity = Commodity::query()->where([
                'barCode' => $barCode,
            ])->first();
            if (!$commodity) {
                $this->line("{$warehouseId},{$barCode},{$count},{$fromArea},{$fromContainerId},{$toArea},{$toContainerId},{$orderArea}");
                $this->error('条码为' . trim($barCode) . '的商品不存在');
                continue;
            }
            //检查对应储位库存是否足够
            $fromContainer = WarehouseStorage::query()->where([
                'storage_area' => $fromArea,
                'warehouse_id' => $warehouseId,
                'container_id' => $fromContainerId,
                'commodity_id' => $commodity->id,
            ])->first();
            if (!$fromContainer) {
                $this->line("{$warehouseId},{$barCode},{$count},{$fromArea},{$fromContainerId},{$toArea},{$toContainerId},{$orderArea}");
                $this->error('条码为' . trim($barCode) . "，warehouseId：" . $warehouseId . ",转出储位：" . $fromArea . '-' . $fromContainerId . '不存在，请检查');
                continue;
            }
            if ($fromContainer->storageCommodity()->sum('mounted_count') < $count) {
                $realCount = $fromContainer->storageCommodity()->sum('mounted_count');
                $this->line("{$warehouseId},{$barCode},{$count},{$fromArea},{$fromContainerId},{$toArea},{$toContainerId},{$orderArea}");
                $this->error('条码为' . trim($barCode) . "，warehouseId：" . $warehouseId . ",转出储位：" . $fromArea . '-' . $fromContainerId . '剩余库存不足' . $count . '(' . $realCount . ')' . '，请检查');
                continue;
            }

            if ($toContainerId && $toArea) {
                $this->line("{$warehouseId},{$barCode},{$count},{$fromArea},{$fromContainerId},{$toArea},{$toContainerId},{$orderArea}");
                continue;
            }
            //同区转移
            //在10001-16000之间就是有储位的 转移的话就给并到一起
            //在10001-16000之间没有储位，则在10001-16000之间取最小空闲储位来放
            $existStorageLists = WarehouseStorage::query()->where([
                'storage_area' => $fromArea,
                'warehouse_id' => $warehouseId,
                'commodity_id' => $commodity->id,
            ])->whereRaw('container_id::int <= 16000 and container_id::int > 10000')
                ->orderByRaw('container_id::int asc')->get();
            if ($existStorageLists->isEmpty()) {
                $freeQuery = WarehouseStorage::query()->where([
                    'storage_area' => $fromArea,
                    'warehouse_id' => $warehouseId,
                ])->whereNull('commodity_id')
                    ->whereRaw('container_id::int <= 16000 and container_id::int > 10000')
                    ->orderByRaw('container_id::int asc');
                if (isset($newStorages[$warehouseId][$fromArea])) {
                    $freeQuery->whereNotIn('container_id', $newStorages[$warehouseId][$fromArea]);
                }
                $freeStorage = $freeQuery->first();
                if ($freeStorage) {
                    $this->line("{$warehouseId},{$barCode},{$count},{$fromArea},{$fromContainerId},{$freeStorage->storage_area},{$freeStorage->container_id},{$orderArea}");
                    if (!isset($newStorages[$freeStorage->warehouse_id][$freeStorage->storage_area][$freeStorage->container_id])) {
                        $newStorages[$freeStorage->warehouse_id][$freeStorage->storage_area][$freeStorage->container_id] = $freeStorage->container_id;
                    }
                } else {
                    $this->line("{$warehouseId},{$barCode},{$count},{$fromArea},{$fromContainerId},{$orderArea},{$toContainerId},{$orderArea}");
                    $this->error('条码为' . trim($barCode) . "，warehouseId：" . $warehouseId . ",转出储位：" . $fromArea . '-' . $fromContainerId . '没有空闲储位，请检查');
                }
            } else {
                $isFind = false;
                foreach ($existStorageLists as $storageInfo) {
                    if ($storageInfo->storageCommodity()->sum('mounted_count') + $count <= $storageInfo->maxcount) {
                        $this->line("{$warehouseId},{$barCode},{$count},{$fromArea},{$fromContainerId},{$storageInfo->storage_area},{$storageInfo->container_id},{$orderArea}");
                        $isFind = true;
                        break;
                    }
                }
                if (!$isFind) {
                    $freeQuery = WarehouseStorage::query()->where([
                        'storage_area' => $fromArea,
                        'warehouse_id' => $warehouseId,
                    ])->whereNull('commodity_id')
                        ->whereRaw('container_id::int <= 16000 and container_id::int > 10000')
                        ->orderByRaw('container_id::int asc');
                    if (isset($newStorages[$warehouseId][$fromArea])) {
                        $freeQuery->whereNotIn('container_id', $newStorages[$warehouseId][$fromArea]);
                    }
                    $freeStorage = $freeQuery->first();
                    if ($freeStorage) {
                        $this->line("{$warehouseId},{$barCode},{$count},{$fromArea},{$fromContainerId},{$freeStorage->storage_area},{$freeStorage->container_id},{$orderArea}");
                        if (!isset($newStorages[$freeStorage->warehouse_id][$freeStorage->storage_area][$freeStorage->container_id])) {
                            $newStorages[$freeStorage->warehouse_id][$freeStorage->storage_area][$freeStorage->container_id] = $freeStorage->container_id;
                        }
                    } else {
                        $this->line("{$warehouseId},{$barCode},{$count},{$fromArea},{$fromContainerId},{$orderArea},{$toContainerId},{$orderArea}");
                        $this->error('条码为' . trim($barCode) . "，warehouseId：" . $warehouseId . ",转出储位：" . $fromArea . '-' . $fromContainerId . '没有空闲储位，请检查');
                    }
                }
            }
        }
    }

    /**
     *  跨区转移
     *    转到密集区10000-16000之间
     *   在10001-16000之间就是有储位的 转移的话就给并到一起
     *   在10001-16000之间没有储位，则在10001-16000之间取最小空闲储位来放
     * @return void
     */
    public function rule2($data)
    {
        $newStorages = [];
        foreach ($data as $item) {
            $barCode = $item[1];
            $warehouseId = $item[0];
            $count = $item[2];
            $fromArea = $item[3];
            if ($fromArea == '密集区') {
                $fromArea = 'stack';
            } elseif ($fromArea == '流通区') {
                $fromArea = 'rack';
            }
            $fromContainerId = $item[4];
            $toArea = $item[5];
            if ($toArea == '密集区') {
                $fromArea = 'stack';
            } elseif ($toArea == '流通区') {
                $fromArea = 'rack';
            }
            $toContainerId = $item[6];
            $orderArea = $item[7];
            //全部修改成密集区发货
            if (!$orderArea) {
                $orderArea = 'stack';
            }

            $commodity = Commodity::query()->where([
                'barCode' => $barCode,
            ])->first();
            if (!$commodity) {
                $this->line("{$warehouseId},{$barCode},{$count},{$fromArea},{$fromContainerId},{$toArea},{$toContainerId},{$orderArea}");
                $this->error('条码为' . trim($barCode) . '的商品不存在');
                continue;
            }
            //检查对应储位库存是否足够
            $fromContainer = WarehouseStorage::query()->where([
                'storage_area' => $fromArea,
                'warehouse_id' => $warehouseId,
                'container_id' => $fromContainerId,
                'commodity_id' => $commodity->id,
            ])->first();
            if (!$fromContainer) {
                $this->line("{$warehouseId},{$barCode},{$count},{$fromArea},{$fromContainerId},{$toArea},{$toContainerId},{$orderArea}");
                $this->error('条码为' . trim($barCode) . "，warehouseId：" . $warehouseId . ",转出储位：" . $fromArea . '-' . $fromContainerId . '不存在，请检查');
                continue;
            }
            if ($fromContainer->storageCommodity()->sum('mounted_count') < $count) {
                $realCount = $fromContainer->storageCommodity()->sum('mounted_count');
                $this->line("{$warehouseId},{$barCode},{$count},{$fromArea},{$fromContainerId},{$toArea},{$toContainerId},{$orderArea}");
                $this->error('条码为' . trim($barCode) . "，warehouseId：" . $warehouseId . ",转出储位：" . $fromArea . '-' . $fromContainerId . '剩余库存不足' . $count . '(' . $realCount . ')' . '，请检查');
                continue;
            }

            if ($toContainerId && $toArea) {
                $this->line("{$warehouseId},{$barCode},{$count},{$fromArea},{$fromContainerId},{$toArea},{$toContainerId},{$orderArea}");
                continue;
            }
            //跨区转移
            //转到密集区10000-16000之间
            //在10001-16000之间就是有储位的 转移的话就给并到一起
            //在10001-16000之间没有储位，则在10001-16000之间取最小空闲储位来放
            $existStorageLists = WarehouseStorage::query()->where([
                'storage_area' => $orderArea,
                'warehouse_id' => $warehouseId,
                'commodity_id' => $commodity->id,
            ])->whereRaw('container_id::int <= 16000 and container_id::int > 10000')
                ->orderByRaw('container_id::int asc')->get();
            if ($existStorageLists->isEmpty()) {
                $freeQuery = WarehouseStorage::query()->where([
                    'storage_area' => $orderArea,
                    'warehouse_id' => $warehouseId,
                ])->whereNull('commodity_id')
                    ->whereRaw('container_id::int <= 16000 and container_id::int > 10000')
                    ->orderByRaw('container_id::int asc');
                if (isset($newStorages[$warehouseId][$orderArea])) {
                    $freeQuery->whereNotIn('container_id', $newStorages[$warehouseId][$orderArea]);
                }
                $freeStorage = $freeQuery->first();
                if ($freeStorage) {
                    $this->line("{$warehouseId},{$barCode},{$count},{$fromArea},{$fromContainerId},{$freeStorage->storage_area},{$freeStorage->container_id},{$orderArea}");
                    if (!isset($newStorages[$freeStorage->warehouse_id][$freeStorage->storage_area][$freeStorage->container_id])) {
                        $newStorages[$freeStorage->warehouse_id][$freeStorage->storage_area][$freeStorage->container_id] = $freeStorage->container_id;
                    }
                } else {
                    $this->line("{$warehouseId},{$barCode},{$count},{$fromArea},{$fromContainerId},{$toArea},{$toContainerId},{$orderArea}");
                    $this->error('条码为' . trim($barCode) . "，warehouseId：" . $warehouseId . ",转出储位：" . $fromArea . '-' . $fromContainerId . '没有空闲储位，请检查');
                }
            } else {
                $isFind = false;
                foreach ($existStorageLists as $storageInfo) {
                    if ($storageInfo->storageCommodity()->sum('mounted_count') + $count <= $storageInfo->maxcount) {
                        $this->line("{$warehouseId},{$barCode},{$count},{$fromArea},{$fromContainerId},{$storageInfo->storage_area},{$storageInfo->container_id},{$orderArea}");
                        $isFind = true;
                        break;
                    }
                }
                if (!$isFind) {
                    $freeQuery = WarehouseStorage::query()->where([
                        'storage_area' => $orderArea,
                        'warehouse_id' => $warehouseId,
                    ])->whereNull('commodity_id')
                        ->whereRaw('container_id::int <= 16000 and container_id::int > 10000')
                        ->orderByRaw('container_id::int asc');
                    if (isset($newStorages[$warehouseId][$orderArea])) {
                        $freeQuery->whereNotIn('container_id', $newStorages[$warehouseId][$orderArea]);
                    }
                    $freeStorage = $freeQuery->first();
                    if ($freeStorage) {
                        $this->line("{$warehouseId},{$barCode},{$count},{$fromArea},{$fromContainerId},{$freeStorage->storage_area},{$freeStorage->container_id},{$orderArea}");
                        if (!isset($newStorages[$freeStorage->warehouse_id][$freeStorage->storage_area][$freeStorage->container_id])) {
                            $newStorages[$freeStorage->warehouse_id][$freeStorage->storage_area][$freeStorage->container_id] = $freeStorage->container_id;
                        }
                    } else {
                        $this->line("{$warehouseId},{$barCode},{$count},{$fromArea},{$fromContainerId},{$toArea},{$toContainerId},{$orderArea}");
                        $this->error('条码为' . trim($barCode) . "，warehouseId：" . $warehouseId . ",转出储位：" . $fromArea . '-' . $fromContainerId . '没有空闲储位，请检查');
                    }
                }
            }
        }
    }

    /**
     * @param $data
     * @return bool
     */
    public function transferStart($data)
    {
        $result = true;
        // 数据格式：仓库,产品条码,转移数量,转出储位区域,转出储位编号,转入储位区域,转入储位编号,产品发货区域（跨区转移变更发货区域需填写）
        // 同区转移不需要填写转移数量，可为空。也不需要填写产品发货区域，为空
        // 跨区转移需要填写转移数量，和产品发货区域
        // 1 ，8100100019，1，stack，1002，stack，1003，""
        // 1 ，8100100020，10，rack，1002，stack，1003，rack
        foreach ($data as $item) {
            $barCode = $item[1];
            $warehouseId = $item[0];
            $count = $item[2];
            $fromArea = $item[3];
            $fromContainerId = $item[4];
            $toArea = $item[5];
            $toContainerId = $item[6];
            $orderArea = $item[7];

            // 首先校验条码能不能找到商品
            $commodity = Commodity::query()->where([
                'barCode' => $barCode,
            ])->first();
            if (!$commodity) {
                $this->error('条码为' . trim($barCode) . '的商品不存在');
                $result = false;
                continue;
            }
            //检查对应储位库存是否足够
            $fromContainer = WarehouseStorage::query()->where([
                'storage_area' => $fromArea,
                'warehouse_id' => $warehouseId,
                'container_id' => $fromContainerId,
                'commodity_id' => $commodity->id,
            ])->first();
            if (!$fromContainer) {
                $this->error('条码为' . trim($barCode) . "，warehouseId：" . $warehouseId . ",转出储位：" . $fromArea . '-' . $fromContainerId . '不存在，请检查');
                $result = false;
                continue;
            }
            if ($fromContainer->storageCommodity()->sum('mounted_count') < $count) {
                $realCount = $fromContainer->storageCommodity()->sum('mounted_count');
                $this->error('条码为' . trim($barCode) . "，warehouseId：" . $warehouseId . ",转出储位：" . $fromArea . '-' . $fromContainerId . '剩余库存不足' . $count . '(' . $realCount . ')' . '，请检查');
                $result = false;
                continue;
            }

            //检查目标储位是否为空
            $toContainer = WarehouseStorage::query()->where([
                'storage_area' => $toArea,
                'warehouse_id' => $warehouseId,
                'container_id' => $toContainerId,
            ])->first();
            if ($toContainer) {
                if ($toContainer->commodity_id && $toContainer->commodity_id != $commodity->id) {
                    $this->error('条码为' . trim($barCode) . "，warehouseId：" . $warehouseId . ",转入储位：" . $toArea . '-' . $toContainerId . '其它产品已占据，请检查');
                    $result = false;
                    continue;
                }
            }

            $sourceType = WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER;
            if ($fromArea != $toArea) {
                $sourceType = WarehouseStorageTask::SOURCE_COMMODITY_CROSS_AREA_TRANSFER;
                if (!$orderArea) {
                    $area = CommodityWarehouse::query()->where([
                        'commodity_id' => $commodity->id,
                        'warehouse_id' => $warehouseId,
                    ])->first();
                    //如果没有传入发货区域，则默认为该商品当前发货区域
                    $orderArea = $area ? $area->storage_area : '';
                }
            }

            /**
             * @var WarehouseStorageTask|null $taskInfo
             */
            $taskInfo = null;
            try {
                $taskInfo = $this->createCommodityTransfer($commodity, $warehouseId, $fromArea, $fromContainerId, $sourceType, $count);
                $this->finishTransfer($taskInfo, $toArea, $toContainerId, $orderArea);
                $this->info("条码：" . $barCode . " warehouseId：" . $warehouseId . " 转出储位：" . $fromArea . '-' . $fromContainerId . " 转入储位：" . $toArea . '-' . $toContainerId . " 数量：" . $count . " 转移成功");
            } catch (\Throwable $e) {
                $this->error("条码为 {$barCode} 的商品转移出错：" . $e->getMessage());
                if ($taskInfo && $taskInfo->id) {
                    //取消task任务
                    //$this->info('取消task任务');
                    $taskInfo->refresh();
                    $taskInfo->runEvent('cancel');
                }
                $result = false;
                continue;
            }
        }
        return $result;
    }

    /**
     * @param WarehouseStorageTask $task
     * @param $storageArea
     * @param $containerId
     * @param $orderArea
     * @return void
     * @throws LogicException
     */
    private function finishTransfer(WarehouseStorageTask $task, $storageArea, $containerId, $orderArea)
    {
        $storageClass = WarehouseStorage::class;
        /** @var WarehouseStorage|null $targetContainer */
        $targetContainer = $storageClass::query()
            ->where([
                'container_id' => $containerId,
                'storage_area' => $storageArea,
                'warehouse_id' => $task->warehouse_id
            ])->first(); //目标储位

        if (!$targetContainer) {
            throw new LogicException(Helper::trans('commodity-transfer.finish-transfer.storage-not-exist', [
                'storageArea' => $storageArea,
                'containerId' => $containerId
            ]));
        }
        // 大宗的原有历史储位，不允许转入
        if ($targetContainer->allow_type == WarehouseStorage::ALLOW_TYPE_OUTBOUND) {
            throw new LogicException(Helper::trans('commodity-transfer.finish-transfer.history-storage-not-allowed', [
                'storageArea' => $storageArea,
                'containerId' => $containerId
            ]));
        }
        $task = WarehouseStorageTask::find($task->id);
        $task->finishCommodityTransfer($targetContainer, $orderArea);
    }

    /**
     * @param Commodity $commodity
     * @param $warehouseId
     * @param $storageArea
     * @param $containerId
     * @param $sourceType
     * @param $count
     * @return WarehouseStorageTask|array
     * @throws LogicException
     * @throws \App\Exceptions\InventoryException
     */
    private function createCommodityTransfer(Commodity $commodity, $warehouseId, $storageArea, $containerId, $sourceType, $count)
    {
        /** @var WarehouseStorage $storageClass */
        $storageClass = WarehouseStorage::class;
        $crossSourceType = [WarehouseStorageTask::SOURCE_BULK_COMMODITY_CROSS_AREA_TRANSFER, WarehouseStorageTask::SOURCE_COMMODITY_CROSS_AREA_TRANSFER];
        $transferSourceType = [WarehouseStorageTask::SOURCE_BULK_COMMODITY_TRANSFER, WarehouseStorageTask::SOURCE_COMMODITY_TRANSFER];
        if (in_array($sourceType, $crossSourceType) && !$count) {
            throw new LogicException(Helper::trans('commodity-transfer.create-commodity-transfer.cross-area-count-required'));
        }

        auth('admin')->login(AdminUser::oldest()->first()); // 因为需要读取管理员的 id , 所以这里登录一个管理员

        /** @var Commodity $commodityClass */
        $commodityClass = Commodity::class;
        $commodityId = $commodity->id;
        $lock = $commodityClass::banByCommodityId($commodityId, 'createCommodityTransfer');

        $fromContainer = $storageClass::where([
            'storage_area' => $storageArea,
            'warehouse_id' => $warehouseId,
            'container_id' => $containerId,
        ])->first();

        $commodity = $commodityClass::find($commodityId);

        // 如果该储位有其他未完成的下架任务，不能发起转移
        if ($fromContainer->backlogs()->sum('count') > 0) {
            throw new LogicException(Helper::trans("exceptions.common.message", ['message' => $fromContainer->backlogTypeAndCountToMsg($commodity->barCode)]));
        }

        if ($fromContainer->commodity_id != $commodityId) {
            /** @var Commodity $commodity */

            $commodityClass::releaseLock($lock, $commodityId, 'createCommodityTransferNeedRefresh');
            throw new LogicException(Helper::trans('commodity-transfer.create-commodity-transfer.source-storage-not-occupied', [
                'containerId' => $fromContainer->container_id,
                'barCode' => $commodity->barCode
            ]));
        }

        //推荐的储位，如果是跨区域转移，需要推荐另一个区域的
        $recommendArea = in_array($sourceType, $transferSourceType) ? $storageArea : ($storageArea == Warehouse::AREA_RACK ? Warehouse::AREA_STACK : Warehouse::AREA_RACK);
        // 先查看有无已有任务：
        $task = WarehouseStorageTask::where([
            'commodity_id' => $commodityId,
        ])->whereIn('source_type', array_merge($transferSourceType, $crossSourceType))
            ->whereIn('status', [WarehouseStorageTask::STATUS_STARTING, WarehouseStorageTask::STATUS_DRAFT])
            ->first();

        // 如果已有任务，但和当前类型不一样，提示先完成之前的任务；
        if ($task && $task->source_type != $sourceType) {
            $commodityClass::releaseLock($lock, $commodityId, 'createCommodityTransferNeedFinishBefore');
            throw new LogicException(Helper::trans('commodity-transfer.create-commodity-transfer.existing-task', [
                'barCode' => $task->commodity->barCode,
                'taskType' => WarehouseStorageCommodityBacklog::sourceToName($task->source_type)
            ]));
        }

        // 跨区域转移，需要先完成前一个转移任务
        if (
            $task && in_array($sourceType, $crossSourceType) &&
            $task->log->meta['from_container_id'] != $fromContainer->id
        ) {
            $commodityClass::releaseLock($lock, $commodityId, 'createCommodityTransferNeedFinishBefore');
            throw new LogicException(Helper::trans('commodity-transfer.create-commodity-transfer.pending-task', [
                'barCode' => $task->commodity->barCode
            ]));
        }

        try {
            if (!$task) {
                $recommendContainers = $storageClass::getCommodityTransferContainer($commodityId, $warehouseId, $recommendArea, $fromContainer, $sourceType);
                $task = WarehouseStorageTask::commodityTransferGenerate($commodityId, $warehouseId, $recommendContainers, $fromContainer, $sourceType, $count);
                $task['exist'] = false;
            } else {
                // 应该要重新推荐储位， 因为之前推荐过的储位可能已经失效了
                $recommendContainers = $storageClass::getCommodityTransferContainer($commodityId, $warehouseId, $recommendArea, $fromContainer, $sourceType);
                // 也许是转另一个储位，这里要更新
                $task->log->update([
                    'meta' => [
                        'from_container_id' => $fromContainer->id,
                    ],
                ]);

                $task->updateRecommendContainer($recommendContainers);
                $task['containers'] = $recommendContainers;
                $task['exist'] = true;
            }
            return $task;
        } catch (\Exception $e) {
            throw $e;
        } finally {
            // 释放锁
            $commodityClass::releaseLock($lock, $commodityId, 'createCommodityTransfer');
        }
    }
}
