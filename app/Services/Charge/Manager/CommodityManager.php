<?php

namespace App\Services\Charge\Manager;

use App\Commodity;
use App\Services\Charge\ChargeItem;

class CommodityManager extends ChargeManager
{
    public function __construct(Commodity $commodity)
    {
        $this->chargeable = $commodity;
    }

    public function chargeItemsMutiple()
    {
        return collect([
            $this->getChangeBarcodeCharge(),
        ])->filter(function ($item, $key) {
            return $item && $item->base() > 0;
        })->toArray();
    }

    public function executeChargeMutiple()
    {
        $totalPrice = $this->totalPrice();
        $message = "Common to Bulk, SKU: {$this->chargeable->SKU}, Count: {$this->chargeable->transferCount}";
        return $this->executeAtomicCharge($totalPrice, $message);
    }

    public function getChangeBarcodeCharge()
    {
        $charge = 0.3 * $this->chargeable->transferCount;
        return new ChargeItem(static::getChargeName('CHARGE_NAME_CHANGE_BARCODE'), $charge);
    }
}
