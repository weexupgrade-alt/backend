<?php

namespace App\Services\Charge\Manager;

use App\Services\Charge\ChargeItem;

class BulkVCOrderManager extends BulkOutboundOrderManager
{
    public function chargeItemsAtOnce()
    {
        return collect([
            $this->getHandleCharge(),
            $this->getPackingCharge(),
            $this->getChangeBarcodeCharge(),
            $this->getCategoryCharge(),
        ])->filter(function ($item, $key) {
            return $item && $item->base() > 0;
        })->toArray();
    }

    public function getHandleCharge()
    {
        $deliveriesCount = $this->chargeable->deliveries->count();
        $charge = 100;
        $perCharge = 10;

        if ($deliveriesCount > 10) {
            $charge += ($deliveriesCount - 10) * $perCharge;
        }

        //卡板（托盘）的处理费
        $perTrayCharge = 5;
        $charge += $perTrayCharge * $this->getTrayCount();

        return new ChargeItem(static::getChargeName('CHARGE_NAME_HANDLE'), $charge, [
            'discount' => [
                'value' => $this->chargeable->getProcessingChargeDiscount(),
                'operator' => "*"
            ]
        ]);
    }
}
