<?php

namespace App\Services\Inventory;

use App\BulkCommodity;
use App\BulkWarehouseBox;
use App\BulkWarehouseStorage;
use App\Exceptions\InventoryException;
use App\InventoryLog;

class BulkWarehouseManager
{



    private $bulkWarehouseBox;

    public $changedCount = [];
    public $changedStorages = [];

    public function __construct(BulkWarehouseBox $box)
    {
        $this->bulkWarehouseBox = $box;
    }

    // 设置库存
    public function setCount($commodityID, $count)
    {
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

            $warehouseId = $this->bulkWarehouseBox->warehouseId();

            // 库存数变更
            // 大宗产品StorageCount数增减
            foreach ($this->bulkWarehouseBox->items() as $boxItem) {
                $count = $boxItem['count'];
                $commodity = BulkCommodity::find($boxItem['commodity_id']);

                $warehouse = $commodity->warehouses()->where('warehouse_id', $warehouseId)->lockForUpdate()->first();
                //$warehouse = $commodity->warehouses()->where('warehouse_id', $warehouseId)->first();

                if (!$warehouse) {
                    throw new InventoryException(__("exceptions.commodity-not-found-in-warehouse", [
                        'warehouseId' => $warehouseId,
                        'commodityId' => $commodity->id
                    ]));
                }

                $beforeCount = $warehouse->storage_count ?? 0;
                $afterCount = $beforeCount + $count;

                $this->changedCount[] = [
                    'commodity' => $commodity,
                    'warehouseId' => $warehouseId,
                    'beforeCount' => $beforeCount,
                    'afterCount' => $afterCount,
                    'type' => InventoryLog::METHOD_PUTAWAY,
                    'count' => $count,
                ];

                $warehouse->storage_count = $afterCount;

                if (!$warehouse->save()) {
                    throw new InventoryException('StorageCount保存失败');
                }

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
                $count = $boxItem['count'];
                $commodity = BulkCommodity::find($boxItem['commodity_id']);

                $warehouse = $commodity->warehouses()->where('warehouse_id', $warehouseId)->lockForUpdate()->first();

                if (!$warehouse) {
                    throw new InventoryException("仓库{$warehouseId}未找到产品{$commodity->id}");
                }

                // 库存数变更
                $beforeCount = $warehouse->storage_count ?? 0;
                \App\Helper::WriteLog('zipto_sales', "[BulkStorage] " . $boxItem['commodity_id'] . ": " . $beforeCount . " (" . $warehouseId . ")");
                $afterCount = $beforeCount - $count;

                $this->changedCount[] = [
                    'commodity' => $commodity,
                    'warehouseId' => $warehouseId,
                    'beforeCount' => $beforeCount,
                    'afterCount' => $afterCount,
                    'type' => InventoryLog::METHOD_OUTBOUND,
                    'count' => $count,
                ];

                $warehouse->storage_count = $afterCount;

                if (!$warehouse->save()) {
                    throw new InventoryException('StorageCount保存失败');
                }

                // 储位数变更
                $warehouseStorageCount = $commodity->warehouseStorageCount($warehouseId);
                // 该产品在退仓储位中占据的库存数为0
                if ($warehouseStorageCount <= 0) {
                    continue;
                }

                // 需要扣减的库存数和退仓储位中的库存数 取小的进行扣减
                if ($count > $warehouseStorageCount) {
                    $deduceCount = $warehouseStorageCount;
                } else {
                    $deduceCount = $count;
                }

                // 转运订单只能从关联的「头程箱子」对应的「储位箱子」中取货
                $entryBoxIds = $this->bulkWarehouseBox->getMeta('entryBoxIds');
                $changed = BulkWarehouseStorage::outbound($commodity->id, $warehouseId, $deduceCount, $isTransport, $entryBoxIds);


                $this->changedStorages = array_merge($this->changedStorages, $changed);
                $saved = $saved && true;
            }
        });

        return $saved;
    }
}
