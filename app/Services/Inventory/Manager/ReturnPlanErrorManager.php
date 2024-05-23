<?php

namespace App\Services\Inventory\Manager;

use App\BulkCommodity;
use App\BulkWarehouseBox;
use App\BulkWarehousesPutStorageBatch;
use App\BulkWarehouseStorage;
use App\InventoryLog;
use App\ModelLog;
use App\ReturnPlanEntryBox;
use App\Services\Inventory\BulkWarehouseManager;
use App\Services\Inventory\Logger\BulkWarehousePutAwayLogBuilder;
use Carbon\Carbon;

class ReturnPlanErrorManager extends InventoryManager
{
    // 库存变更业务: 大宗产品 异常货物上架
    public function __construct(BulkCommodity $bulkCommodity)
    {
        $this->inventoryable = $bulkCommodity;
        $this->inventoryChangeCount = $bulkCommodity->transferCount;
        $this->loggerBuilder = new BulkWarehousePutAwayLogBuilder('commodity', InventoryLog::CHANGE_METHOD_RETURN_PLAN_ERROR);
    }

    public function saveInventoryLog()
    {
        /** @var BulkWarehousePutAwayLogBuilder $loggerBuilder */
        $loggerBuilder = $this->loggerBuilder;
        $loggerBuilder->saveLog();
    }

    public function saveInventories()
    {
        $box = BulkWarehouseBox::putAwayBuild(
            [
                'commodity' => $this->inventoryable,
                'count' => $this->inventoryChangeCount
            ],
            $this->externalData['warehouse_id'],
            BulkWarehouseStorage::SOURCE_RETURN_PLAN_ENTRY,
            $this->externalData['tracking']
        );

        //创建上架批次记录 ; 并在后续确定需要创建boxItem的时候才save。
        $entryBox = ReturnPlanEntryBox::query()
            ->where('trackingNumber', $this->externalData['tracking'])
            ->first();
        $storageBatch = new BulkWarehousesPutStorageBatch();
        $storageBatch->user_id = $box->userId();
        $storageBatch->warehouse_id = $box->warehouseId();
        $storageBatch->source = $box->sourceFrom();
        $storageBatch->source_id = $entryBox ? $entryBox->entry_id : null;
        $storageBatch->put_at = Carbon::now();

        $box->setMeta('storageBatch', $storageBatch);
        $this->bulkWarehouseManager = new BulkWarehouseManager($box);
        $this->bulkWarehouseManager->setLogBuilder($this->loggerBuilder);
        $this->result = $this->bulkWarehouseManager->putAway();

        return $this->result;
    }
}
