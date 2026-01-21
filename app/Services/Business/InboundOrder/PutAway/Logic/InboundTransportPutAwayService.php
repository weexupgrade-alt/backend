<?php

namespace App\Services\Business\InboundOrder\PutAway\Logic;

use App\Exceptions\LogicException;
use App\Helper;
use App\InboundOrder;
use App\Services\Business\InboundOrder\PutAway\Logic\CommonLogic\CommonPutAwayLogic;
use App\Services\Business\InboundOrder\PutAway\Validator\InboundTransportPutAwayValidate;
use App\Services\Business\Inventory\StorageManager\StorageManager;
use App\Services\Business\ServiceAbstract;
use App\WarehouseStorage;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * 头程转运上架，
 * 针对提供的清点数据，以及需要上架的箱子数据来进行上架。
 */
class InboundTransportPutAwayService extends ServiceAbstract
{
    public array $rules = [
        InboundTransportPutAwayValidate::class
    ];

    public int $warehouseId;
    public mixed $storageNumberList;

    /**
     * @throws LogicException
     */
    public function run(): array
    {
        $data = $this->data;

        $id = $data['id'];
        $res = null;

        /** @var InboundOrder $entry */
        $entry = InboundOrder::query()->where('id', $id)->first();

        // 转运头程占据转运专用的箱子储位或卡车储位
        /** @var bool|null $isTransport */
        $isTransport = true;

        // 上架数据
        if (!$entry) {  /** @phpstan-ignore-line */
            throw new LogicException(Helper::trans('admin-warehouse-entries.count-detail.not-found'));
        }
        $this->warehouseId = $entry->warehouse_id;

        // 上架数据
        $shelvesData = $data['shelves_data'];
        // 上架对应清点单id
        $stockTakeId = $data['stocktake_id'];

        // 是否为卡车批次以及实到的卡板数（每个卡板包含多个箱子，每个卡板对应一个卡车储位）
        $isTruck = $entry->is_truck ?? null;
        $arrivedTruckCount = $entry->arrived_truck_count ?? null;

        // 验证上架数据和清点数据是否一致
        StorageManager::validateStockTakeAndPutAwayDataAgree(
            $stockTakeId,
            $shelvesData,
            $isTransport,
            $isTruck,
            $arrivedTruckCount
        );

        /**
         * 货柜规格相关的判断与录入放到了清点环节
         */

        /**
         * 大宗货物独有逻辑，大宗货物不能上架流通区
         */
//        StorageManager::tempBulkEntriesPutAwayNotRack($shelvesData);

        // 执行上架操作之前，锁定准备上架的这批储位
        $storageManager = new StorageManager();
        $storageNumberList = $storageManager->getPutAwayContainerAndArea($shelvesData);
        $this->storageNumberList = $storageNumberList;
        // 查看 是否有其他管理员正在执行上架操作
        $storageManager->batchStorageIsLock($storageNumberList, $entry->warehouse_id);

        // 执行头程上架操作
        $res = CommonPutAwayLogic::inboundPutAway(
            $storageManager,
            $storageNumberList,
            $entry,
            $shelvesData,
            $stockTakeId,
            $isTransport
        );
        // 上架成功 提送客户微信通知
        CommonPutAwayLogic::inboundPutAwaySendWx($entry);

        return $res;
    }

    protected function onFailed(Throwable $e): void
    {
        parent::onFailed($e);
        // 异常之后 解除储位锁定
        // 解除储位锁定
        if (isset($this->storageNumberList)) {
            $storageManager = new StorageManager();
            $storageManager->batchStorageDeleteLock(
                $this->storageNumberList,
                $this->warehouseId,
                StorageManager::SOURCE_TYPE_PUTAWAY
            );
        }
        // 记录下系统级异常错误信息
        if ($e instanceof \Exception) {
            Helper::writeLog(
                'warehouse_3_0_error_info',
                // @codingStandardsIgnoreLine
                json_encode(['小包头程上架异常', $e->getMessage(), $e->getTraceAsString()])
            );
        }
    }
}
