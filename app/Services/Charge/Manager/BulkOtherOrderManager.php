<?php

namespace App\Services\Charge\Manager;

use App\Services\Charge\ChargeItem;

class BulkOtherOrderManager extends BulkOutboundOrderManager
{
    public function chargeItemsAtOnce()
    {
        return collect([
            $this->getShippingCharge(),
            $this->getShippingAdditionalCharge(),
            $this->getHandleCharge(),
            $this->getPackingCharge(),
            $this->getChangeBarcodeCharge(),
            $this->getCategoryCharge(),
            $this->getPickUpSelfCharge()
        ])->filter(function ($item, $key) {
            return $item && $item->base() > 0;
        })->toArray();
    }

    public function getChangeBarcodeCharge()
    {
        $charge = 0;
        $perTagCharge = 0.5;

        foreach ($this->chargeable->deliveries as $delivery) {
            foreach ($delivery->items as $item) {
                if ($item->new_barcode) {
                    $charge += $perTagCharge * $item->count;
                }
            }
        }

        return new ChargeItem(static::CHARGE_NAME_CHANGE_BARCODE, $charge, [
            'discount' => [
                'value' => $this->chargeable->getChangeBarcodeChargeDiscount(),
                'operator' => "*"
            ]
        ]);
    }

    public function getHandleCharge()
    {
        $charge = 4 * $this->chargeable->deliveryBoxes()->count();

        //卡板（托盘）的处理费
        $perTrayCharge = 5;
        $charge += $perTrayCharge * $this->getTrayCount();

        return new ChargeItem(static::CHARGE_NAME_HANDLE, $charge, [
            'discount' => [
                'value' => $this->chargeable->getProcessingChargeDiscount(),
                'operator' => "*"
            ]
        ]);
    }

    public function getPickUpSelfCharge()
    {
        $charge = 0;

        foreach ($this->chargeable->deliveries as $delivery) {
            if ($delivery->shipping_channel_key == 'custom_channel') {
                $charge += 2 * $delivery->boxes->count();
            }
        }

        return new ChargeItem(static::CHARGE_NAME_PICKUP_SELF, $charge, [
            'discount' => [
                'value' => $this->chargeable->getPickupSelfChargeDiscount(),
                'operator' => "*"
            ]
        ]);
    }
}
