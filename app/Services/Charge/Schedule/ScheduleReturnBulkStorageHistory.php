<?php

namespace App\Services\Charge\Schedule;

use App\BulkStorageHistory;
use App\Services\Charge\Manager\ChargeManager;
use App\Services\Charge\Manager\ReturnBulkStorageHistoryManager;

class ScheduleReturnBulkStorageHistory extends ScheduleServer
{
    public static $type = ScheduleServer::TYPE_RETURN_BULK_STORAGE_HISTORY;

    public static $separateTimePoint = '17:00'; //注意时区。需求是UTC 09:00

    public static $chargeManagerClass = ReturnBulkStorageHistoryManager::class;

    public static $chargeMangerTerm = ChargeManager::CHARGE_TERM_PERIODICALLY;

    public static $chargeableClass = BulkStorageHistory::class;

    /**
     * @param $scheduleSymbol
     * @throws \Exception
     */
    protected function init($chargeable, $scheduleSymbol)
    {
        if(!$chargeable->id) throw new \Exception('chargeable no id');
        $this->chargeable = $chargeable;
        $this->typeId = $this->chargeable->id;
        $this->warehouseId = $this->chargeable->container->warehouse_id;
    }
}
