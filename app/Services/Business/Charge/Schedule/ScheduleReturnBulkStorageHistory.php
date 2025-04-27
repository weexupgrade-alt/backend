<?php

namespace App\Services\Business\Charge\Schedule;

use App\PutawayWarehouseCommodityBatch;
use App\Services\Business\Charge\Manager\ChargeManager;
use App\Services\Business\Charge\Manager\ReturnBulkStorageHistoryManager;

class ScheduleReturnBulkStorageHistory extends ScheduleServer
{
    public static $type = ScheduleServer::TYPE_RETURN_BULK_STORAGE_HISTORY;


    public static $chargeManagerClass = ReturnBulkStorageHistoryManager::class;

    public static $chargeMangerTerm = ChargeManager::CHARGE_TERM_PERIODICALLY;

    public static $chargeableClass = PutawayWarehouseCommodityBatch::class;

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
        $this->warehouseId = $this->chargeable->parentBatch->warehouse_id;
    }
}
