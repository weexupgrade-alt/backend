<?php

namespace App\Services\Charge\Manager;

use App\Services\Charge\ChargeItem;

class BulkVEOrderManager extends BulkOutboundOrderManager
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
        $perCharge = 3.5;

        $charge = $perCharge * $this->chargeable->deliveryBoxes()->count();

        //卡板（托盘）的处理费
        $perTrayCharge = 5;
        $charge += $perTrayCharge * $this->getTrayCount();

        $discount = $this->getProcessingChargeDiscount();
        $operator = $discount > 0 ? "+"  : "-";
        $discount = $discount !== null ? abs($discount) : null;
        return new ChargeItem(static::CHARGE_NAME_HANDLE, $charge, [
            'discount' => [
                'value' => $discount,
                'operator' => $operator
            ]
        ]);
    }

    public function getPackingCharge()
    {
        $charge = 0;

        foreach ($this->chargeable->deliveryBoxes() as $box) {
            if ($box->packingMaterial && $box->packingMaterial->name == '自定义') {
                $charge += $box->packingMaterial->charge;
            }
        }

        //托盘 包材费
        $perTrayCharge = 15;
        $charge += $perTrayCharge * $this->getTrayCount();

        $discount = $this->getPackageChargeDiscount();
        $operator = $discount > 0 ? "+"  : "-";
        $discount = $discount !== null ? abs($discount) : null;
        return new ChargeItem(static::CHARGE_NAME_PACKING, $charge, [
            'discount' => [
                'value' => $discount,
                'operator' => $operator
            ]
        ]);
    }
}
