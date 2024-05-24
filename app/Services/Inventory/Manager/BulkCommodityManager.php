<?php

namespace App\Services\Inventory\Manager;

use App\BulkCommodity;
use App\BulkWarehouseBox;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\InventoryLog;
use App\MessageHelper;
use App\ModelLog;
use App\Services\Inventory\BulkWarehouseManager;
use App\Services\Inventory\Logger\BulkWarehouseOutboundLogBuilder;
use App\Services\Inventory\WarehouseManager;
use App\Warehouse;

class BulkCommodityManager extends InventoryManager
{
    private $commodity;

    // 库存变更业务: 大宗产品转一般产品
    public function __construct(BulkCommodity $bulkCommodity)
    {
        $this->loggerBuilder = new BulkWarehouseOutboundLogBuilder('commodity', InventoryLog::CHANGE_METHOD_TO_COMMON_COMMODITY);
        $this->inventoryable = $bulkCommodity;
        $this->inventoryChangeCount = $bulkCommodity->transferCount;
    }

    public function setCommodity(Commodity $commodity)
    {
        $this->commodity = $commodity;
    }

    public function saveInventoryLog()
    {
        $this->loggerBuilder->saveLog();
    }

    public function saveInventories()
    {
        // 扣减大宗产品库存
        $box = BulkWarehouseBox::outboundBuild([
            'commodity' => $this->inventoryable,
            'count' => $this->inventoryChangeCount
        ], $this->externalData['warehouse_id']);
        $this->bulkWarehouseManager = new BulkWarehouseManager($box);
        $this->bulkWarehouseManager->setLogBuilder($this->loggerBuilder);

        // 取出大宗上架的时间
        // todo: 在这里取不够优雅，需要优化
        $isTransport = $box->isTransport();
        $entryBoxIds = $box->getMeta('entryBoxIds');
        $items = BulkWarehouseStorage::getOrderedContainers(
            $this->inventoryable->id,
            $this->externalData['warehouse_id'],
            $isTransport,
            $entryBoxIds
        );

        $res1 = $this->bulkWarehouseManager->outbound();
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
        MessageHelper::notifyBulkCommodityToCommon(
            $bulkCommodity->user_id,
            $bulkCommodity->SKU,
            $bulkCommodity->barCode,
            $this->commodity->barCode,
            $this->inventoryChangeCount,
            $this->commodity->storageContainerId($this->externalData['warehouse_id']),
            $this->bulkWarehouseManager->changedStorages,
            $this->externalData['warehouse_id']
        );
    }
}
