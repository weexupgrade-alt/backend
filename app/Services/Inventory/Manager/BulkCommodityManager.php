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
use App\Services\Inventory\Logger\ModelLogger;
use App\Services\Inventory\WarehouseManager;

class BulkCommodityManager extends InventoryManager
{
    private $commodity;

    // 库存变更业务: 大宗产品转一般产品
    public function __construct(BulkCommodity $bulkCommodity)
    {
        $this->inventoryable = $bulkCommodity;
        $this->inventoryChangeCount = $bulkCommodity->transferCount;
    }

    public function setCommodity(Commodity $commodity)
    {
        $this->commodity = $commodity;
    }

    public function saveInventoryLog()
    {
        $containers = collect($this->bulkWarehouseManager->changedStorages)->pluck('container')->all();
        $containerIds = collect($this->bulkWarehouseManager->changedStorages)->pluck('container_id')->all();

        foreach ($this->bulkWarehouseManager->changedCount as $changed) {
            $meta = is_array($this->meta) ? $this->meta : [$this->meta];
            $meta = array_merge([
                'commodity_id' => $this->inventoryable->id,
                'before_count' => $changed['beforeCount'],
                'after_count' => $changed['afterCount'],
                'container_id' => $containerIds,
                'container' => $containers,
            ], $meta);

            $logger = ModelLogger::getInstance();
            $logger->setMeta($meta);
            $logger->setBulkCommodity($this->inventoryable);
            $changed['type']  == InventoryLog::METHOD_PUTAWAY && $logger->setAddQuantity($changed['count']);
            $changed['type']  == InventoryLog::METHOD_OUTBOUND && $logger->setDeduceQuantity($changed['count']);
            $logger->setBeforeQuantity($changed['beforeCount']);

            $params = [
                'event' => InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE,
                'meta' => $meta,
                'warehouse_id' => $this->externalData['warehouse_id'],
                'change_method' => InventoryLog::CHANGE_METHOD_TO_COMMON_COMMODITY,
                'add_quantity'  => $changed['type']  == InventoryLog::METHOD_PUTAWAY ? $changed['count'] : 0,
                'deduce_quantity'  => $changed['type']  == InventoryLog::METHOD_OUTBOUND ? $changed['count'] : 0,
                'before_quantity' => $changed['beforeCount'],
                'after_quantity' => $changed['afterCount'],
                'commodity_id' => $this->inventoryable->id,
                'commodity_name' => $this->inventoryable->declareChineseName,
                'commodity_barcode' => $this->inventoryable->barCode,
                'user_id' =>  $this->inventoryable->user_id,
                'container_id' => implode(',', $containerIds),
                'container' => implode(',', $containers),
            ];

            $log = ModelLog::build($params);
            $this->inventoryable->logs()->save($log);
        }
    }

    public function saveInventories()
    {
        // 扣减大宗产品库存
        $box = BulkWarehouseBox::outboundBuild([
            'commodity' => $this->inventoryable,
            'count' => $this->inventoryChangeCount
        ], $this->externalData['warehouse_id']);
        $this->bulkWarehouseManager = new BulkWarehouseManager($box);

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

        // 增加一般产品库存
        $this->warehouseManager = new WarehouseManager();
        $res2 = $this->warehouseManager->putAway(
            $this->commodity->id,
            $this->externalData['warehouse_id'],
            $this->inventoryChangeCount,
            InventoryLog::CHANGE_METHOD_TO_COMMON_COMMODITY,
            null,
            $items[0]->put_on_at
        );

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
            $this->commodity->storageContainerId(),
            $this->bulkWarehouseManager->changedStorages
        );
    }
}
