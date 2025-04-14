<?php

namespace App\Services\Business\BusinessEvents;

use App\Helper;
use App\Jobs\Inventory\AvaiInventoryIncreaseJob;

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


    public static function availableIncreaseEvent($userId, $warehouseId, $commodityId, $delay = 60)
    {
        $queue = self::getQueue($userId);
        Helper::writeLog('inventory', 'fireInventoryIncreaseEvent, queue=' . $queue . ' | warehouse=' . $warehouseId . '|commodity=' . $commodityId . "|delay=" . $delay);
        AvaiInventoryIncreaseJob::dispatch($warehouseId, $commodityId, Helper::getCurrentRequestUUidAndUserAndRoleName())
            ->onQueue($queue)
            ->delay(\now()->addSecond($delay));
    }
}
