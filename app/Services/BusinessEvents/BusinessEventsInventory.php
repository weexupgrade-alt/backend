<?php

namespace App\Services\BusinessEvents;

use App\Helper;
use App\Jobs\Inventory\AvaiInventoryIncreaseJob;
use App\OutboundOrder;

class BusinessEventsInventory extends BusinessEventsAbstract
{
    public static function getQueue($userId)
    {
        $i = (int)substr($userId, -1);
        if ($i == 0 || ($i % 2) === 0) {
            return 'inventory_2';
        } else {
            return 'inventory_1';
        }
    }


    public static function availableIncreaseEvent($userId, $warehouseId, $commodityId, $type = OutboundOrder::class, $delay = 60)
    {
        $queue = self::getQueue($userId);
        Helper::writeLog('inventory', 'fireInventoryIncreaseEvent, queue=' . $queue . ' | warehouse=' . $warehouseId . '|commodity=' . $commodityId . '|type=' . $type . "|delay=" . $delay);
        AvaiInventoryIncreaseJob::dispatch($warehouseId, $commodityId, $type)
            ->onQueue($queue)
            ->delay(\now()->addSecond($delay));
    }
}
