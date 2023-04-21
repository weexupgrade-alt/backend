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
use App\Services\Inventory\Logger\ReturnPlanErrorLogBuilder;
use Carbon\Carbon;

class ReturnPlanErrorManager extends ReturnPlanEntryManager
{
    // 库存变更业务: 大宗产品 异常货物上架
    public function __construct(BulkCommodity $bulkCommodity)
    {
        $this->inventoryable = $bulkCommodity;
        $this->inventoryChangeCount = $bulkCommodity->transferCount;
        $this->loggerBuilder = new ReturnPlanErrorLogBuilder();
    }

    public function saveInventoryLog()
    {
        $this->loggerBuilder->saveLog();
        $containers = collect($this->bulkWarehouseManager->changedStorages)->pluck('container_id')->all();
        $containerIds = collect($this->bulkWarehouseManager->changedStorages)->pluck('id')->all();

        foreach ($this->bulkWarehouseManager->changedCount as $changed) {
            $meta = is_array($this->meta) ? $this->meta : [$this->meta];
            $meta = array_merge([
                'commodity_id' => $this->inventoryable->id,
                'before_count' => $changed['beforeCount'],
                'after_count' => $changed['afterCount'],
                'container_id' => $containerIds,
                'container' => $containers,
            ], $meta);

            $params = [
                'event' => InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE,
                'meta' => $meta,
                'warehouse_id' => $this->externalData['warehouse_id'],
                'change_method' => InventoryLog::CHANGE_METHOD_RETURN_PLAN_ERROR,
                'add_quantity'  => $this->inventoryChangeCount,
                'before_quantity' => $changed['beforeCount'],
                'after_quantity' => $changed['afterCount'],
                'commodity_id' => $this->inventoryable->id,
                'commodity_name' => $this->inventoryable->declareChineseName,
                'commodity_barcode' => $this->inventoryable->barCode,
                'user_id' => $this->inventoryable->user_id,
                'container_id' => implode(',', $containerIds),
                'container' => implode(',', $containers),
            ];
            $log = ModelLog::build($params);
            $this->inventoryable->logs()->save($log);
        }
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
        ;
        $storageBatch->put_at = Carbon::now();

        $box->setMeta('storageBatch', $storageBatch);
        $this->bulkWarehouseManager = new BulkWarehouseManager($box);
        $this->bulkWarehouseManager->setLogBuilder($this->loggerBuilder);
        $this->result = $this->bulkWarehouseManager->putAway();

        return $this->result;
    }
}
