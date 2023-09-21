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
use App\Services\Inventory\BulkWarehouseManager;
use App\Services\Inventory\Logger\CommodityLogBuilder;
use App\Services\Inventory\WarehouseManager;
use App\WarehousesStorage;

class CommodityManager extends InventoryManager
{
    private $bulkCommodity;

    //原储位
    private $container;

    // 库存变更业务: 一般产品转大宗产品
    public function __construct(Commodity $commodity)
    {
        $this->inventoryable = $commodity;
        $this->inventoryChangeCount = $commodity->transferCount;
        $this->loggerBuilder = new CommodityLogBuilder();
    }

    public function setBulkCommodity(BulkCommodity $bulkCommodity)
    {
        $this->bulkCommodity = $bulkCommodity;
    }

    public function saveInventoryLog()
    {
        $this->loggerBuilder->setCommodity($this->inventoryable);
        $this->loggerBuilder->saveLog();
    }

    public function saveInventories()
    {
        // 扣减一般产品库存
        $this->warehouseManager = new WarehouseManager();

        //读取到储位及最早的上架时间
        $this->container = WarehousesStorage::findContainer($this->inventoryable->id, $this->externalData['warehouse_id']);
        $put_on_at = $this->container->storageCommodity()
            ->whereNull('released_at')
            ->where('mounted_count', '>', 0)
            ->where('commodity_id', $this->inventoryable->id)
            ->value('put_on_at') ?? \now();

        /**
         * @wuhuaji_notice 在做小转大时，这里传参会有变化，需要传入一个 sourceId，到时再看
         */
        $res1 = $this->warehouseManager->outbound(
            $this->inventoryable->id,
            $this->externalData['warehouse_id'],
            $this->inventoryChangeCount,
            InventoryLog::CHANGE_METHOD_TO_BULK_COMMODITY,
            null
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
        //$storageBatch->type = $box->storageType();
        $storageBatch->source = $box->sourceFrom();
        $storageBatch->source_id = $this->inventoryable->id;
        $storageBatch->put_at = $put_on_at;
        $storageBatch->save();

        // 增加大宗产品库存
        $box->setMeta('commodity_id', $this->bulkCommodity->id);
        //$box->setMeta('put_on_at', $put_on_at);
        $box->setMeta('storageBatch', $storageBatch);
        $this->bulkWarehouseManager = new BulkWarehouseManager($box);
        $this->bulkWarehouseManager->setLogBuilder($this->loggerBuilder);
        $res2 = $this->bulkWarehouseManager->putAway();

        //记录dAONGoing
        return $res1 && $res2;
    }

    public function doInventorySuccess()
    {
        $commodity = $this->inventoryable;
        MessageHelper::notifyCommodityToBulk(
            $commodity->user_id,
            $commodity->SKU,
            $commodity->barCode,
            $this->bulkCommodity->barCode,
            $this->inventoryChangeCount,
            $this->container->container_id,
            collect($this->bulkWarehouseManager->changedStorages)->pluck('container_id')->implode(" "),
            $this->externalData['warehouse_id']
        );
    }
}
