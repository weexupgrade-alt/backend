<?php

namespace App\Services\Business\InboundOrder\PutAway\Logic;

use App\Commodity;
use App\Exceptions\LogicException;
use App\Helper;
use App\InboundOrderStocktake;
use App\InventoryLog;
use App\PutawayWarehouseStorageBatch;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryBox;
use App\Services\Business\InboundOrder\PutAway\Validator\ReturnPlanPutAwayValidate;
use App\Services\Business\Inventory\StorageManager\StorageManager;
use App\Services\Business\ServiceAbstract;
use App\Warehouse;
use App\WarehouseStorage;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * 退仓计划上架，
 * 根据提供的清点单，以及对应的上架产品数据来进行上架。
 */
class ReturnPlanPutAwayService extends ServiceAbstract
{
    public array $rules = [
        ReturnPlanPutAwayValidate::class
    ];

    public int $warehouseId;
    public mixed $storageNumberList;

    /**
     * @throws LogicException
     */
    public function run(): array
    {
        $data = $this->data;
        $shelvesData = $data['shelves_data'];
        $stockTakeId = $data['stocktake_id'];

        // 验证上架数据和清点数据是否一致
        StorageManager::validateStockTakeAndPutAwayDataAgree($stockTakeId, $shelvesData);

        $res = null;
        /** @var string $now */
        $now = Carbon::now();
        // 拿取清点条目
        /** @var InboundOrderStocktake|null $stockTake */
        $stockTake = InboundOrderStocktake::query()->findOrFail($stockTakeId);

        // 如果清点单已经完成，则不允许继续上架
        if ($stockTake->status == InboundOrderStocktake::STATUS_FINISHED) {
            throw new LogicException(Helper::trans('return-plan-entries.put-away-shelves.already-finished'));
        }
        /** @var ReturnPlanEntryBox|null $returnBox */
        $returnBox = $stockTake->items->first()->returnBox;

        // 拿取退仓计划
        /** @var ReturnPlanEntry $entry */
        $entry = $returnBox->entry;
        $warehouseId = $entry->warehouse_id;
        $this->warehouseId = $warehouseId;

        // 执行上架操作之前，锁定准备上架的这批储位
        $storageManager = new StorageManager();
        // 执行上架操作之前，锁定准备上架的这批储位
        $storageNumberList = $storageManager->getPutAwayContainerAndArea($shelvesData);
        $this->storageNumberList = $storageNumberList;

        // 查看 是否有其他管理员正在执行上架操作
        $storageManager->batchStorageIsLock($storageNumberList, $warehouseId);

        DB::transaction(function () use (
            $shelvesData,
            $storageNumberList,
            $storageManager,
            $stockTakeId,
            &$res,
            $now,
            $warehouseId,
            $entry,
            $returnBox
        ) {
            $userId = $entry->user_id;

            // 储位排他锁
            $storageManager->exclusiveBatchStorageLock(
                StorageManager::SOURCE_TYPE_RETURN_PLAN_ENTRIES,
                $entry->id,
                ReturnPlanEntry::class,
                \auth()->id(),
                $warehouseId,
                $shelvesData
            );

            // 大宗小包合并tag，在这里创建批次记录
            $storageBatch = new PutawayWarehouseStorageBatch();
            $storageBatch->user_id = $userId;
            $storageBatch->warehouse_id = $warehouseId;
            $storageBatch->source = WarehouseStorage::SOURCE_RETURN_PLAN_ENTRY;
            $storageBatch->source_id = $entry->id;
            $storageBatch->put_at = $now;
            $storageBatch->save();

            // 进行尝试占用的判断，查看这批上架是否符合规范
            WarehouseStorage::tryHoldJudge($shelvesData, $warehouseId);
            foreach ($shelvesData as $shelves) {
                $count = $shelves['count'];
                $commodityId = $shelves['commodity_id'];
                $storageArea = $shelves['storage_area'];
                $maxcount = $shelves['maxcount'];
                $containerId = $shelves['container_id'];

                /** @var Commodity|null $commodity */
                $commodity = Commodity::query()
                    ->find($commodityId);
                if (empty($commodity)) {
                    throw new LogicException(
                        Helper::trans('return-plan-entries.commodity-not-exist', ['id' => $commodityId])
                    );
                }
                // 库存变更
                /** @psalm-suppress UndefinedPropertyAssignment */
                $commodity->transferCount = $count;
                $manager = $commodity->getInventoryManager(InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY);
                $manager->setExternalData(
                    array_merge(
                        $shelves,
                        [
                            'container_type' => $shelves['container_type']
                                ?? Warehouse::CONTAINER_AREA_TYPE_DEFAULT,
                            'warehouse_id' => $warehouseId,
                            'stocktake_id' => $stockTakeId,
                            'storageBatch' => $storageBatch,
                            'stocktake_item_id' => $shelves['stocktake_item_id'] ?? null,
                            'now' => $now,
                        ]
                    )
                );
                $manager->setMeta($entry->entryId);
                $manager->setStorageArea($storageArea); // 设置区域
                $manager->setMaxcount($maxcount);  // 最大发货数量
                $manager->setContainerId($containerId);  // 储位编号
                $manager->doInventory();
                $res[$shelves['container_id']] = $manager->result;
            }

                // 执行扣费
                // 保存退仓的一些扣费属性
//                $returnBox->is_inbound_first = $isInboundFirst;
//                $returnBox->save();
                // 这里要设置一个储位编号，没有储位编号所以不设置，只执行后面的检查逻辑
                $returnBox->performCheck();
                $returnBox->charge();

                $storageManager->batchStorageDeleteLock(
                    $storageNumberList,
                    $warehouseId,
                    StorageManager::SOURCE_TYPE_RETURN_PLAN_ENTRIES
                );
        });
        return $res;
    }

    protected function onFailed(Throwable $e): void
    {
        parent::onFailed($e);
        if (isset($this->storageNumberList)) {
            // 解除储位锁定
            $storageManager = new StorageManager();
            $storageManager->batchStorageDeleteLock(
                $this->storageNumberList,
                $this->warehouseId,
                StorageManager::SOURCE_TYPE_RETURN_PLAN_ENTRIES
            );
        }

        // 记录下系统级异常错误信息
        if ($e instanceof \Exception) {
            Helper::writeLog(
                'warehouse_3_0_error_info',
                // @codingStandardsIgnoreLine
                json_encode(['大宗退仓入库上架异常', $e->getMessage(), $e->getTraceAsString()])
            );
        }
    }
}
