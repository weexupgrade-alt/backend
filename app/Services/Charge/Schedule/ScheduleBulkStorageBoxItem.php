<?php

namespace App\Services\Charge\Schedule;

use App\Services\Charge\Manager\BulkStorageBoxItemManager;
use App\Services\Charge\Manager\ChargeManager;
use App\WarehouseStorageBoxCommodity;

class ScheduleBulkStorageBoxItem extends ScheduleServer
{
    public static $type = ScheduleServer::TYPE_BULK_STORAGE_BOX_ITEM;


    public static $chargeManagerClass = BulkStorageBoxItemManager::class;

    public static $chargeMangerTerm = ChargeManager::CHARGE_TERM_PERIODICALLY;

    public static $chargeableClass = WarehouseStorageBoxCommodity::class;

    /**
     * @param $scheduleSymbol
     * @throws \Exception
     */
    protected function init($chargeable, $scheduleSymbol)
    {
        if (!$chargeable->id) {
            throw new \Exception('chargeable no id');
        }
        $this->chargeable = $chargeable;
        $this->typeId = $this->chargeable->id;
        $this->warehouseId = $this->chargeable->container()->warehouse_id;
    }
}
