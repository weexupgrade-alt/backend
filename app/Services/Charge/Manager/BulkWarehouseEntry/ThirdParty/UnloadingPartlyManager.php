<?php

namespace App\Services\Charge\Manager\BulkWarehouseEntry\ThirdParty;

use App\BulkWarehouseEntry;

class UnloadingPartlyManager extends UnloadingFullManager
{
    public function __construct(BulkWarehouseEntry $bulkEntry)
    {
        $this->chargeable = $bulkEntry;
        $this->containerStandard = $bulkEntry->container_standard;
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
