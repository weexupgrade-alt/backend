<?php

namespace App\Services\Inventory\Manager;

use App\BulkCommodity;
use App\BulkWarehouseBox;
use App\BulkWarehousesPutStorageBatch;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\Helper;
use App\InventoryLog;
use App\MessageHelper;
use App\ModelLog;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\Models\WarehouseStorageTask;
use App\Services\Inventory\BulkWarehouseManager;
use App\Services\Inventory\Logger\BulkWarehousePutAwayLogBuilder;
use App\Services\Inventory\WarehouseManager;
use App\Warehouse;
use App\WarehousesStorage;

/**
 * @deprecated  大宗小包合并，已不存在大小转换业务。此Manager废弃掉
 */
class CommodityManager extends InventoryManager
{
    private $bulkCommodity;
    private $changedStorages;

    // 库存变更业务: 一般产品转大宗产品
    public function __construct(Commodity $commodity)
    {
        Helper::deprecatedLog('CommodityManager');
        $this->inventoryable = $commodity;
        $this->inventoryChangeCount = $commodity->transferCount;
    }

    public function setBulkCommodity(BulkCommodity $bulkCommodity)
    {
        $this->bulkCommodity = $bulkCommodity;
    }

    public function saveInventories()
    {
        // 扣减一般产品库存
        $this->warehouseManager = new WarehouseManager();

        // 取得最老的上架时间，作为大宗批次的上架时间
        $firstBacklog = WarehousesStorageCommoditiesBacklog::where([
            'commodity_id' => $this->inventoryable->id,
            'warehouse_id' => $this->externalData['warehouse_id'],
            'source_id' => $this->externalData['source_id'],
            'status' => WarehousesStorageCommoditiesBacklog::STATUS_DRAFT,
        ])->oldest('put_on_at')->first();

        // 或许需要找到更好的统一办法
        $res1 = $this->warehouseManager->outbound(
            $this->inventoryable->id,
            $this->externalData['warehouse_id'],
            $this->inventoryChangeCount,
            InventoryLog::CHANGE_METHOD_TO_BULK_COMMODITY,
            $this->externalData['source_id'],
            WarehouseStorageTask::SOURCE_COMMODITIES_CHANGE_TYPE
        );

        $res2 = '';

        // 增加大宗产品库存
        $shelvesData = $this->externalData['shelvesData'];
        foreach ($shelvesData as $data) {
            // 这里大宗上架要按照管理员提交过来的数据进行上架
            $this->bulkWarehouseManager = new BulkWarehouseManager();

            $storageArea = $data['storage_area']; // 设置区域
            $maxCount = $data['maxcount'];  // 最大发货数量
            $containerId = $data['container_id'];  // 储位编号
            $count = $data['count']; // 上架数量
            $storageBatch = $this->externalData['storageBatch'];
            $now = $this->externalData['now'];
            $containerType = $data['container_type'] ?? Warehouse::CONTAINER_AREA_TYPE_DEFAULT;

            $res2 = $this->bulkWarehouseManager->putAway(
                $this->bulkCommodity->id,
                $this->externalData['warehouse_id'],
                $count,
                BulkWarehouseStorage::SOURCE_FROM_COMMODITY,
                null,
                $firstBacklog['put_on_at'],
                null,
                $containerId,
                $storageArea,
                $maxCount,
                $storageBatch,
                $now,
                $containerType,
            );
            $this->changedStorages[] = $res2;
        }

        return $res1 && $res2;
    }

    public function doInventorySuccess()
    {
        $commodity = $this->inventoryable;

        $firstBacklog = WarehousesStorageCommoditiesBacklog::where([
            'commodity_id' => $this->inventoryable->id,
            'warehouse_id' => $this->externalData['warehouse_id'],
            'source_id' => $this->externalData['source_id'],
            'status' => WarehousesStorageCommoditiesBacklog::STATUS_CONFIRM,
        ])->oldest('put_on_at')->first();

        MessageHelper::notifyCommodityToBulk(
            $commodity->user_id,
            $commodity->SKU,
            $commodity->barCode,
            $this->bulkCommodity->barCode,
            $this->inventoryChangeCount,
            $firstBacklog->container_id,
            collect($this->changedStorages)->pluck('container_id')->implode(" "),
            $this->externalData['warehouse_id']
        );
    }
}
