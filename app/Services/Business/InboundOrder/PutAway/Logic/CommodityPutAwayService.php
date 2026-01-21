<?php

namespace App\Services\Business\InboundOrder\PutAway\Logic;

use App\Exceptions\InventoryException;
use App\Exceptions\LogicException;
use App\Helper;
use App\InboundOrder;
use App\InboundOrderBox;
use App\Services\Business\InboundOrder\PutAway\Validator\CommodityPutAwayValidate;
use App\Services\Business\Inventory\Manager\ScatteredShelvesManager;
use App\Services\Business\Inventory\StorageManager\StorageManager;
use App\Services\Business\ServiceAbstract;
use App\WarehouseStorage;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * 针对提供的需要上架的产品数据，以及对应仓库来进行上架
 * 主要用于零星上架。
 */
class CommodityPutAwayService extends ServiceAbstract
{
    public array $rules = [
        CommodityPutAwayValidate::class
    ];

    public $warehouseId;
    public $storageNumberList;

    /**
     * @throws InventoryException
     * @throws \Throwable
     * @throws LogicException
     */
    public function handle(): array
    {
        $data = $this->data;
        $res = [];
        $shelvesData = $data['shelves_data'];
        $entryId = $data['entry_id'] ?? null;
        $boxId = $data['box_id'] ?? null;
        $isPreprocess = $data['is_preprocess'] ?? null;
        $warehouseId = $data['warehouse_id'];

        $this->warehouseId = $warehouseId;
        // 执行上架操作之前，锁定准备上架的这批储位
        $storageManager = new StorageManager();
        $storageNumberList = $storageManager->getPutAwayContainerAndArea($shelvesData);
        $this->storageNumberList = $storageNumberList;
        // 查看 是否有其他管理员正在执行上架操作
        $storageManager->batchStorageIsLock($storageNumberList, $warehouseId);

        // 这里要看下指定头程箱子上架的情况下，数据是否正确
        // @codingStandardsIgnoreStart
        if ($isPreprocess) {
            $inbound = InboundOrder::query()->where('entryId', $entryId)->first();
            if (!$inbound) {
                throw new LogicException(
                    Helper::trans('scattered-shelves-manager.inbound-order-not-exists'),
                );
            }
            if ($inbound->state == InboundOrder::STATE_DRAFT) {
                throw new LogicException(
                    Helper::trans('scattered-shelves-manager.inbound-order-draft'),
                );
            }
            if ($inbound->entry_type != InboundOrder::TYPE_EXPRESS) {
                throw new LogicException(
                    Helper::trans('scattered-shelves-manager.inbound-order-not-express')
                );
            }
            $box = $inbound->boxes()->where('boxId', $boxId)->first();
            if (!$box) {
                throw new LogicException(
                    Helper::trans('scattered-shelves-manager.inbound-order-box-not-exists'),
                );
            }
            if (
                !in_array($box->state, [
                    InboundOrderBox::STATE_CHECKED,
                    InboundOrderBox::STATE_STOCKTAKE,
                    InboundOrderBox::STATE_RECEIVED,
                ])
            ) {
                throw new LogicException(
                    Helper::trans('scattered-shelves-manager.inbound-order-state-error')
                );
            }
            // 判读一下， 本次需要上架的产品，是否在头程箱子中
            $shelvesCommodityIds = collect($shelvesData)->pluck('commodity_id')->toArray();
            $boxItemCommodityIds = $box->items()->whereIn('commodity_id', $shelvesCommodityIds)->exists();
            if (!$boxItemCommodityIds) {
                throw new LogicException(
                    Helper::trans('scattered-shelves-manager.inbound-order-not-inbound')
                );
            }
        }
        // @codingStandardsIgnoreEnd

        DB::transaction(function () use (
            &$res,
            $storageNumberList,
            $storageManager,
            $warehouseId,
            $shelvesData,
            $isPreprocess,
            $entryId,
            $boxId
        ) {
            // 进行尝试占用的判断，查看这批上架是否符合规范
            WarehouseStorage::tryHoldJudge($shelvesData, $warehouseId);
            // 储位排他锁
            $storageManager->exclusiveBatchStorageLock(
                StorageManager::SOURCE_TYPE_SCATTER_PUTAWAY,
                0,
                '',
                \auth()->id(),
                $warehouseId,
                $shelvesData
            );
            // 执行上架，增加库存
            $res = ScatteredShelvesManager::putAway($shelvesData, $warehouseId, $isPreprocess, $entryId, $boxId);

            // 解除储位锁定
            $storageManager->batchStorageDeleteLock(
                $storageNumberList,
                $warehouseId,
                StorageManager::SOURCE_TYPE_SCATTER_PUTAWAY
            );
        });

        return $res;
    }

    protected function onFailed(Throwable $e): void
    {
        parent::onFailed($e);
        $storageManager = new StorageManager();
        if (isset($this->storageNumberList)) {
            // 解除储位锁定
            $storageManager->batchStorageDeleteLock(
                $this->storageNumberList,
                $this->warehouseId,
                StorageManager::SOURCE_TYPE_SCATTER_PUTAWAY
            );
        }
        // 记录下系统级异常错误信息
        if ($e instanceof \Exception) {
            // @codingStandardsIgnoreLine
            Helper::writeLog('warehouse_3_0_error_info', json_encode(['小包零星上架异常', $e->getMessage(), $e->getTraceAsString()]));
        }
    }
}
