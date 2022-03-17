<?php

namespace App\Services\Charge\Schedule;

use App\Models\ChargeSchedules;
use App\Services\Charge\Manager\CommodityStorageManager;
use App\WarehousesStorageCommodity;

class ScheduleCommodityStorageDaily extends ScheduleServerDaily
{
    public static $type = ScheduleServer::TYPE_COMMODITY_STORAGE_DAILY;

    protected static $separateTimePoint = '09:00';

    /**
     * @var WarehousesStorageCommodity
     */
    protected $chargeable = null;

    /**
     * @param $commodityStorage WarehousesStorageCommodity
     * @param $scheduleSymbol
     * @throws \Exception
     */
    protected function init($commodityStorage, $scheduleSymbol)
    {
        $this->scheduleSymbol = $scheduleSymbol;

        if(!$commodityStorage->id) throw new \Exception('commodityStorage no id');
        $this->chargeable = $commodityStorage;
        $this->typeId = $this->chargeable->id;
        $this->warehouseId = $this->chargeable->warehouse_id;
    }

    /**
     * @return \App\Services\Charge\Manager\ChargeManager|CommodityStorageManager
     */
    protected function _findChargeManager()
    {
        return new CommodityStorageManager($this->chargeable);
    }
}
