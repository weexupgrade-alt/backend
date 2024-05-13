<?php

namespace App\Services\Inventory;

use App\BulkCommodity;
use App\BulkWarehouseBox;
use App\BulkWarehouseStorage;
use App\Exceptions\InventoryException;
use App\InventoryLog;
use App\Services\Inventory\Logger\BulkCommodityLogBuilder;
use App\Services\Inventory\Logger\BulkWarehouseInventoryBuilder;
use App\Services\Inventory\Logger\BulkWarehouseInventoryLogger;

class BulkWarehouseManager
{
    private $bulkWarehouseBox;

    public $changedCount = [];
    public $changedStorages = [];

    protected BulkWarehouseInventoryBuilder $logBuilder;

    public function __construct(BulkWarehouseBox $box)
    {
        $this->bulkWarehouseBox = $box;
    }

    public function setLogBuilder($logBuilder)
    {
        $this->logBuilder = $logBuilder;
    }

    // 库存上架
    public function putAway()
    {
        $saved = true;

        \DB::transaction(function () use (&$saved) {
            // 储位变更
            // 大宗/退仓 储位/Box/BoxItems的占用
            $changed = BulkWarehouseStorage::putAway($this->bulkWarehouseBox);
            $this->changedStorages = array_merge($this->changedStorages, [$changed]);

            //构造日志
            $this->logBuilder->setChangedStorages($this->changedStorages);

            $warehouseId = $this->bulkWarehouseBox->warehouseId();

            // 库存数变更
            // 大宗产品warehouse total mounted count数增减
            foreach ($this->bulkWarehouseBox->items() as $boxItem) {
                $count = $boxItem['count'];
                /** @var BulkCommodity $commodity */
                $commodity = BulkCommodity::find($boxItem['commodity_id']);
                list($beforeCount, $afterCount) = $commodity->addWarehouseMountedCount($count, $warehouseId);

                $this->changedCount[] = [
                    'commodity' => $commodity,
                    'warehouseId' => $warehouseId,
                    'beforeCount' => $beforeCount,
                    'afterCount' => $afterCount,
                    'type' => InventoryLog::METHOD_PUTAWAY,
                    'count' => $count,
                ];

                $log = new BulkWarehouseInventoryLogger();
                $log->setBulkCommodity($commodity);
                $log->setWarehouseId($warehouseId);
                $log->setBeforeQuantity($beforeCount);
                $log->setAddQuantity($count);
                $this->logBuilder->setChangedLog($log);

                $saved = $saved && true;
            };
        });

        return $saved;
    }

    // 库存扣减
    public function outbound()
    {
        $saved = true;

        \DB::transaction(function () use (&$saved) {
            $warehouseId = $this->bulkWarehouseBox->warehouseId();
            $isTransport = $this->bulkWarehouseBox->isTransport();

            foreach ($this->bulkWarehouseBox->items() as $boxItem) {
                $deduceCount = $boxItem['count'];
                $commodity = BulkCommodity::find($boxItem['commodity_id']);

                // 储位数变更
                $warehouseMountedCount = $commodity->warehouseMountedCountRealTime($warehouseId);

                // 需要扣减的库存数和实际储位中的库存数 不够就报错
                if ($deduceCount > $warehouseMountedCount) {
                    throw new InventoryException(__('exceptions.out-of-stock', ['SKU' => $commodity->SKU, 'needCount' => $deduceCount, 'totalCount' => $warehouseMountedCount]));
                }
                $beforeCount = $warehouseMountedCount;

                // 转运订单只能从关联的「头程箱子」对应的「储位箱子」中取货
                $entryBoxIds = $this->bulkWarehouseBox->getMeta('entryBoxIds');
                $changed = BulkWarehouseStorage::outbound($commodity->id, $warehouseId, $deduceCount, $isTransport, $entryBoxIds, $this->bulkWarehouseBox->getContainerId(), $this->bulkWarehouseBox->sourceFrom(), $this->bulkWarehouseBox->getBoxId());
                $this->changedStorages = array_merge($this->changedStorages, $changed);
                //构造日志
                $this->logBuilder->setChangedStorages($this->changedStorages);
                // 扣减仓库统计库存数
                \App\Helper::WriteLog('zipto_sales', "[BulkStorage] " . $boxItem['commodity_id'] . ": " . $beforeCount . " (" . $warehouseId . ")");
                $commodity->deduceWarehouseMountedCount($deduceCount, $warehouseId);

                $this->changedCount[] = [
                    'commodity' => $commodity,
                    'warehouseId' => $warehouseId,
                    'beforeCount' => $beforeCount,
                    'afterCount' => $beforeCount - $deduceCount,
                    'type' => InventoryLog::METHOD_OUTBOUND,
                    'count' => $deduceCount,
                ];

                $log = new BulkWarehouseInventoryLogger();
                $log->setBulkCommodity($commodity);
                $log->setWarehouseId($warehouseId);
                $log->setBeforeQuantity($beforeCount);
                $log->setDeduceQuantity($deduceCount);
                $this->logBuilder->setChangedLog($log);

                $saved = $saved && true;
            }
        });

        return $saved;
    }
}
