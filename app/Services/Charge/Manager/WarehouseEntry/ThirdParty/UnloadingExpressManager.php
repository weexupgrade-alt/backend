<?php

namespace App\Services\Charge\Manager\WarehouseEntry\ThirdParty;

use App\Services\Charge\ChargeItem;
use App\WarehouseEntry;

class UnloadingExpressManager extends UnloadingFullManager
{
    public function __construct(WarehouseEntry $entry)
    {
        parent::__construct($entry);
        $this->chargeable = $entry;
        $this->containerStandard = $entry->container_standard;
    }

    public function chargeItemsAtOnce()
    {
        return collect([
            $this->getUnloadingBoxes(),
            $this->getUnloadingSkus(),
        ])->filter(function ($item, $key) {
            return $item && $item->base() > 0;
        })->toArray();
    }

    // TODO 缺折扣
    public function getUnloadingBoxes()
    {
        $name = static::getChargeName('CHARGE_NAME_UNLOADING_BOXES');
        $charge = 0;

        return new ChargeItem($name, $charge);
    }

    // TODO 缺折扣
    public function getUnloadingSkus()
    {
        $name = static::getChargeName('CHARGE_NAME_UNLOADING_SKUS');
        $charge = 0;

        return new ChargeItem($name, $charge);
    }
}
