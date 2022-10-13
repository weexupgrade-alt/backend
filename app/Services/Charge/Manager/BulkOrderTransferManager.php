<?php

namespace App\Services\Charge\Manager;

use App\BulkOutboundOrder;
use App\Services\Charge\ChargeItem;
use App\Exceptions\ChargeException;

class BulkOrderTransferManager extends BulkOutboundOrderManager
{
    public function chargeItemsAtOnce()
    {
        $shippingCharge = $this->getShippingCharge();
        $pickupSelfCharge = $this->getPickUpSelfCharge();

        // 运费与自提费必有一个
        if (
            in_array($this->chargeable->state, BulkOutboundOrder::hasStableChargeStates()) &&
            $shippingCharge->base() <= 0 &&
            $pickupSelfCharge->base() <= 0
        ) {
            throw new ChargeException("FBA大宗订单 " . $this->chargeable->state . " 运费与自提费不可同时为0");
        }

        return collect([
            $shippingCharge,
            $this->getShippingAdditionalCharge(),
            $this->getHandleCharge(),
            $this->getPackingCharge(),
            $this->getChangeBarcodeCharge(),
            $this->getCategoryCharge(),
            $pickupSelfCharge,
        ])->filter(function ($item, $key) {
            return $item && $item->base() > 0;
        })->toArray();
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
            if ($delivery->custom_channel == 1) {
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
