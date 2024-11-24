<?php

namespace App\Services\Charge\Schedule;

use App\Services\Charge\Manager\ChargeManager;
use App\Services\Charge\Manager\CommodityStorageManager;
use App\Services\Charge\Manager\PutCommodityBatchManager;
use App\PutawayWarehouseCommodityBatch;
use App\WarehouseStorageBoxCommodity;

class ScheduleCommodityStorage extends ScheduleServer
{
    public static $type = ScheduleServer::TYPE_COMMODITY_STORAGE;


    // 2024-5-16 大宗小包合并，切换新的扣费manager,
//    public static $chargeManagerClass = CommodityStorageManager::class;
    public static $chargeManagerClass = PutCommodityBatchManager::class;

    public static $chargeMangerTerm = ChargeManager::CHARGE_TERM_PERIODICALLY;

    // 2024-5-16 大宗小包合并，切换新的扣费manager,
//    public static $chargeableClass = WarehousesStorageCommodity::class;
    public static $chargeableClass = PutawayWarehouseCommodityBatch::class;

    /**
     * @param $commodityStorage PutawayWarehouseCommodityBatch
     * @param $scheduleSymbol
     * @throws \Exception
     */
    protected function init($commodityStorage, $scheduleSymbol)
    {
        if (!$commodityStorage->id) {
            throw new \Exception('commodityStorage no id');
        }
        $this->chargeable = $commodityStorage;
        $this->typeId = $this->chargeable->id;
        $this->warehouseId = $this->chargeable->parentBatch->warehouse_id;
    }
}
