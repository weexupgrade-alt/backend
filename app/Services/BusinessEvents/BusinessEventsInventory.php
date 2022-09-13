<?php

namespace App\Services\BusinessEvents;


use App\Exceptions\InventoryException;
use App\Helper;
use App\Jobs\Inventory\AvaiInventoryIncreaseJob;
use App\Services\Notify\NotifyServer;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;

class BusinessEventsInventory extends BusinessEventsAbstract
{
    public static function availableIncreaseEvent($userId, $warehouseId, $commodityId)
    {
        $queue = 'inventory_';
        $i = (int)substr($userId, -1);
        if ($i == 0 || ($i % 2) === 0) {
            $queue .= '2';
        }else {
            $queue .= '1';
        }
        Helper::writeLog('inventory', 'fireInventoryIncreaseEvent, queue='.$queue.' | warehouse='.$warehouseId.'|commodity='.$commodityId);
        AvaiInventoryIncreaseJob::dispatch($warehouseId, $commodityId)
            ->onQueue($queue)
            ->afterCommit();
    }
}
