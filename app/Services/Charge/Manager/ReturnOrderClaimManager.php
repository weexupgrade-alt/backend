<?php

namespace App\Services\Charge\Manager;

use App\OutboundOrder;
use App\Services\Charge\ChargeItem;

class ReturnOrderClaimManager extends ChargeManager
{
    public function __construct(OutboundOrder $shippingOrder)
    {
        $this->chargeable = $shippingOrder;
    }

    public function chargeItemsAtOnce()
    {
        return collect([
            $this->getHandleCharge(),
        ])->filter(function ($item, $key) {
            return $item && $item->base() > 0;
        })->toArray();
    }

    public function executeChargeAtOnce($force = false)
    {
        $meta = $this->priceTable();
        $totalPrice = $this->totalPrice();
        $orderId = $this->chargeable->orderId;
        $trackingNumber = $this->chargeable->tracking_no;
        $message = '出库单' .  $orderId . '认领退件';

        return $this->executeAtomicCharge($totalPrice, $message, $orderId, $trackingNumber, $meta, $force);
    }

    public function getHandleCharge()
    {
        $charge = 0.5 * $this->chargeable->transferCount;
        return new ChargeItem(static::getChargeName('CHARGE_NAME_HANDLE'), $charge);
    }
}
