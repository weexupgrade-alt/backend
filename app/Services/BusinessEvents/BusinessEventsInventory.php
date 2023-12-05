<?php

namespace App\Services\BusinessEvents;

use App\Helper;
use App\Jobs\Inventory\AvaiInventoryIncreaseJob;
use App\OutboundOrder;

class BusinessEventsInventory extends BusinessEventsAbstract
{
    public static function availableIncreaseEvent($userId, $warehouseId, $commodityId, $type = OutboundOrder::class, $delay = 60)
    {
        $queue = 'inventory_';
        $i = (int)substr($userId, -1);
        if ($i == 0 || ($i % 2) === 0) {
            $queue .= '2';
        } else {
            $queue .= '1';
        }
        Helper::writeLog('inventory', 'fireInventoryIncreaseEvent, queue=' . $queue . ' | warehouse=' . $warehouseId . '|commodity=' . $commodityId . '|type=' . $type . "|delay=" . $delay);
        AvaiInventoryIncreaseJob::dispatch($warehouseId, $commodityId, $type)
            ->onQueue($queue)
            ->delay(\now()->addSecond($delay));
    }
}
