<?php

namespace App\Services\Inventory\Manager;

use App\BulkCommodity;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\Helper;
use App\InventoryLog;
use App\MessageHelper;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\Models\WarehouseStorageTask;
use App\Services\Inventory\BulkWarehouseManager;
use App\Services\Inventory\WarehouseManager;
use App\Warehouse;

/**
 * @deprecated  大宗小包合并，已不存在大小转换业务。此Manager废弃掉
 */
class BulkCommodityManager extends InventoryManager
{
    private $commodity;

    // 库存变更业务: 大宗产品转一般产品
    public function __construct(BulkCommodity $bulkCommodity)
    {
        Helper::deprecatedLog('BulkCommodityManager');
        $this->inventoryable = $bulkCommodity;
        $this->inventoryChangeCount = $bulkCommodity->transferCount;
    }

    public function setCommodity(Commodity $commodity)
    {
        $this->commodity = $commodity;
    }

    public function saveInventories()
    {
        // 取出大宗上架的时间
        // todo: 在这里取不够优雅，需要优化
        $items = BulkWarehouseStorage::getOrderedContainers(
            $this->inventoryable->id,
            $this->externalData['warehouse_id'],
        );

        // 扣减大宗产品库存
        $this->bulkWarehouseManager = new WarehouseManager();
        $res1 = $this->bulkWarehouseManager->outbound(
            $this->inventoryable->id,
            $this->externalData['warehouse_id'],
            $this->inventoryChangeCount,
            InventoryLog::CHANGE_METHOD_TO_COMMON_COMMODITY,
            $this->externalData['source_id'],
            WarehouseStorageTask::SOURCE_BULK_COMMODITY_CHANGE_TYPE
        );

        $res2 = '';

        // 增加一般产品库存
        $shelvesData = $this->externalData['shelvesData'];
        foreach ($shelvesData as $data) {
            // 这里小包上架要按照管理员提交过来的数据进行上架
            $this->warehouseManager = new WarehouseManager();

            $storageArea = $data['storage_area']; // 设置区域
            $maxCount = $data['maxcount'];  // 最大发货数量
            $containerId = $data['container_id'];  // 储位编号
            $count = $data['count']; // 上架数量
            $storageBatch = $this->externalData['storageBatch'];
            $now = $this->externalData['now'];
            $containerType = $data['container_type'] ?? Warehouse::CONTAINER_AREA_TYPE_DEFAULT;

            $res2 = $this->warehouseManager->putAway(
                $this->commodity->id,
                $this->externalData['warehouse_id'],
                $count,
                InventoryLog::CHANGE_METHOD_TO_COMMON_COMMODITY,
                null,
                $items[0]->put_on_at,
                null,
                $containerId,
                $storageArea,
                $maxCount,
                $storageBatch,
                $now,
                $containerType,
            );
        }

        return $res1 && $res2;
    }

    public function doInventorySuccess()
    {
        $bulkCommodity = $this->inventoryable;

        $firstBacklog = WarehousesStorageCommoditiesBacklog::where([
            'commodity_id' => $this->inventoryable->id,
            'warehouse_id' => $this->externalData['warehouse_id'],
            'source_id' => $this->externalData['source_id'],
            'status' => WarehousesStorageCommoditiesBacklog::STATUS_CONFIRM,
        ])->oldest('put_on_at')->first();

        MessageHelper::notifyBulkCommodityToCommon(
            $bulkCommodity->user_id,
            $bulkCommodity->SKU,
            $bulkCommodity->barCode,
            $this->commodity->barCode,
            $this->inventoryChangeCount,
            $this->commodity->storageContainerId($this->externalData['warehouse_id']),
            $firstBacklog->container_id,
            $this->externalData['warehouse_id']
        );
    }
}
