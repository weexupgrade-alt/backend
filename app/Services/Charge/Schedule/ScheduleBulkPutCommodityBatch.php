<?php

namespace App\Services\Charge\Schedule;

use App\PutawayWarehouseCommodityBatch;
use App\Services\Charge\Manager\BulkPutCommodityBatchManager;
use App\Services\Charge\Manager\ChargeManager;

/**
 * @deprecated
 */
class ScheduleBulkPutCommodityBatch extends ScheduleServer
{
    public static $type = ScheduleServer::TYPE_BULK_PUT_COMMODITY_BATCH;

    public static $chargeManagerClass = BulkPutCommodityBatchManager::class;

    public static $chargeMangerTerm = ChargeManager::CHARGE_TERM_PERIODICALLY;

    public static $chargeableClass = PutawayWarehouseCommodityBatch::class;

    /**
     * @param $scheduleSymbol
     * @throws \Exception
     */
    protected function init($chargeable, $scheduleSymbol)
    {
        \App\Helper::deprecatedLog('ScheduleBulkPutCommodityBatch');
        if (!$chargeable->id) {
            throw new \Exception('chargeable no id');
        }
        $this->chargeable = $chargeable;
        $this->typeId = $this->chargeable->id;
        $this->warehouseId = $this->chargeable->parentBatch->warehouse_id;
    }
}
