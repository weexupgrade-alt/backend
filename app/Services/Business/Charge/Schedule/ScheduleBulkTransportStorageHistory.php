<?php

namespace App\Services\Business\Charge\Schedule;

use App\Services\Business\Charge\Manager\BulkTransportStorageHistoryManager;
use App\Services\Business\Charge\Manager\ChargeManager;
use App\WarehouseStorageHistory;

class ScheduleBulkTransportStorageHistory extends ScheduleServer
{
    public static $type = ScheduleServer::TYPE_BULK_TRANSPORT_STORAGE_HISTORY;


    public static $chargeManagerClass = BulkTransportStorageHistoryManager::class;

    public static $chargeMangerTerm = ChargeManager::CHARGE_TERM_PERIODICALLY;

    public static $chargeableClass = WarehouseStorageHistory::class;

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
        $this->warehouseId = $this->chargeable->container->warehouse_id;
    }
}
