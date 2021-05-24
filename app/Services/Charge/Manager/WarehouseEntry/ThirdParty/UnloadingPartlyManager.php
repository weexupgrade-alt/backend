<?php

namespace App\Services\Charge\Manager\WarehouseEntry\ThirdParty;

use App\WarehouseEntry;

class UnloadingPartlyManager extends UnloadingFullManager
{
    public function __construct(WarehouseEntry $entry)
    {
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
}
