<?php

namespace App\Services\BusinessEvents;

use App\BulkWarehouseStorage;
use App\Exceptions\InventoryException;
use App\Helper;
use App\Services\Notify\NotifyServer;
use App\WarehousesStorage;

class BusinessEventsContainer extends BusinessEventsAbstract
{
    public static function appEnd()
    {

    }
}
