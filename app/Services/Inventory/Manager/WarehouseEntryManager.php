<?php

namespace App\Services\Inventory\Manager;

use App\Commodity;
use App\WarehouseEntryBoxItem;
use App\InventoryLog;
use App\Services\Inventory\WarehouseManager;

class WarehouseEntryManager extends InventoryManager
{
    // 库存变更业务: 一般产品 头程入库
    public function __construct(Commodity $commidity)
    {
        $this->inventoryable = $commidity;
        $this->inventoryChangeCount = $commidity->transferCount;
    }

    public function saveInventories()
    {
        $this->warehouseManager = new WarehouseManager();
         //TODO 灰度发布 功能是否上线的开关
        $flag = true;
        if($flag) {
            $this->result = $this->warehouseManager->putAway(
                $this->inventoryable->id,
                $this->externalData['warehouse_id'],
                $this->inventoryChangeCount,
                InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
                $this->meta
            );
        }else {
            $this->result = $this->warehouseManager->oldPutAway(
                $this->inventoryable->id,
                $this->externalData['warehouse_id'],
                $this->inventoryChangeCount,
                InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY,
                $this->meta
            );
        }


        return $this->result;
    }

    public function doInventorySuccess()
    {
        $boxItem = WarehouseEntryBoxItem::where([
            'commodity_id' => $this->externalData['id'],
            'box_id' => $this->externalData['boxid']
        ])->first();

        $boxItem->check($this->externalData['count'], $this->externalData['unqualified_count']);
    }
}
