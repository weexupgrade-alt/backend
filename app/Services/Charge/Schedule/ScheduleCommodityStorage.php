<?php

namespace App\Services\Charge\Schedule;

use App\Services\Charge\Manager\ChargeManager;
use App\Services\Charge\Manager\CommodityStorageManager;
use App\WarehousesStorageCommodity;

class ScheduleCommodityStorage extends ScheduleServer
{
    public static $type = ScheduleServer::TYPE_COMMODITY_STORAGE;

    public static $separateTimePoint = '17:00'; //注意时区。需求是UTC 09:00

    public static $chargeManagerClass = CommodityStorageManager::class;

    public static $chargeMangerTerm = ChargeManager::CHARGE_TERM_PERIODICALLY;

    public static $chargeableClass = WarehousesStorageCommodity::class;

    /**
     * @param $commodityStorage WarehousesStorageCommodity
     * @param $scheduleSymbol
     * @throws \Exception
     */
    protected function init($commodityStorage, $scheduleSymbol)
    {
        if(!$commodityStorage->id) throw new \Exception('commodityStorage no id');
        $this->chargeable = $commodityStorage;
        $this->typeId = $this->chargeable->id;
        $this->warehouseId = $this->chargeable->warehouse_id;
    }
}
