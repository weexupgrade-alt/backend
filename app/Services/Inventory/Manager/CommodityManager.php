<?php

namespace App\Services\Inventory\Manager;

use App\BulkCommodity;
use App\BulkWarehouseBox;
use App\BulkWarehousesPutStorageBatch;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\InventoryLog;
use App\MessageHelper;
use App\ModelLog;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\Models\WarehouseStorageTask;
use App\Services\Inventory\BulkWarehouseManager;
use App\Services\Inventory\Logger\BulkWarehousePutAwayLogBuilder;
use App\Services\Inventory\WarehouseManager;
use App\WarehousesStorage;

class CommodityManager extends InventoryManager
{
    private $bulkCommodity;

    //原储位
//    private $container;

    // 库存变更业务: 一般产品转大宗产品
    public function __construct(Commodity $commodity)
    {
        $this->inventoryable = $commodity;
        $this->inventoryChangeCount = $commodity->transferCount;
        $this->loggerBuilder = new BulkWarehousePutAwayLogBuilder('commodity', InventoryLog::CHANGE_METHOD_TO_BULK_COMMODITY);
    }

    public function setBulkCommodity(BulkCommodity $bulkCommodity)
    {
        $this->bulkCommodity = $bulkCommodity;
    }

    public function saveInventoryLog()
    {
        /** @var BulkWarehousePutAwayLogBuilder $loggerBuilder */
        $loggerBuilder = $this->loggerBuilder;
        $loggerBuilder->setCommodity($this->inventoryable);
        $loggerBuilder->saveLog();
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

        // 增加大宗产品库存(先构造箱子)
        $box = BulkWarehouseBox::putAwayBuild(
            [
                'commodity' => $this->bulkCommodity,
                'count' => $this->inventoryChangeCount
            ],
            $this->externalData['warehouse_id'],
            BulkWarehouseStorage::SOURCE_FROM_COMMODITY
        );

        //创建上架批次记录
        $storageBatch = new BulkWarehousesPutStorageBatch();
        $storageBatch->user_id = $box->userId();
        $storageBatch->warehouse_id = $box->warehouseId();
        $storageBatch->source = $box->sourceFrom();
        $storageBatch->source_id = $this->inventoryable->id;
        $storageBatch->put_at = $firstBacklog['put_on_at'];
        $storageBatch->save();

        // 增加大宗产品库存
        $box->setMeta('commodity_id', $this->bulkCommodity->id);
        $box->setMeta('storageBatch', $storageBatch);
        $this->bulkWarehouseManager = new BulkWarehouseManager($box);
        $this->bulkWarehouseManager->setLogBuilder($this->loggerBuilder);
        $res2 = $this->bulkWarehouseManager->putAway();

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
            collect($this->bulkWarehouseManager->changedStorages)->pluck('container_id')->implode(" "),
            $this->externalData['warehouse_id']
        );
    }
}
