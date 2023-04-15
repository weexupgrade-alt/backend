<?php

namespace App\Services\Charge\Manager;

use App\WeightConverter;
use App\Services\Charge\ChargeItem;

class BulkOrderCustomerLabelManager extends BulkOutboundOrderManager
{
    public function chargeItemsAtOnce()
    {
        return collect([
            $this->getHandleCharge(),
            $this->getPackingCharge(),
        ])->filter(function ($item, $key) {
            return $item && $item->base() > 0;
        })->toArray();
    }

    public function getPackingCharge()
    {
        $charge = 0;

        foreach ($this->chargeable->deliveryBoxes() as $box) {
            if ($box->packingMaterial) {
                $charge += $box->packingMaterial->charge;
            }
        }

        //卡板（托盘）的包材费
        $perTrayCharge = 15;
        $charge += $perTrayCharge * $this->getTrayCount();

        return new ChargeItem(static::getChargeName('CHARGE_NAME_PACKING'), $charge, [
            'discount' => [
                'value' => $this->chargeable->getPackageChargeDiscount(),
                'operator' => "*"
            ]
        ]);
    }

    public function getHandleCharge()
    {
        $charge = 0;

        foreach ($this->chargeable->deliveryBoxes() as $box) {
            $weight = $box->calculateBoxTotalWeight();
            if ($box->packingMaterial) {
                $weight = $box->packingMaterial->weight;
            }

            if ($weight <= 2000) {
                $charge += 1.5;
            } elseif ($weight > 2000 && $weight <= 5000) {
                $charge += 2;
            } else {
                // > 5000 && <= 10000
                $charge += 2.5;
                if ($weight > 10000) {
                    $charge += ceil(($weight - 10000) / 5000) * 0.5;
                }
            }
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
