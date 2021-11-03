<?php

namespace App\Services\Charge\Manager;

use App\ReturnOrder;
use App\Services\Charge\ChargeItem;

class ReturnOrderManager extends ChargeManager
{
    public function __construct(ReturnOrder $shippingOrder)
    {
        $this->chargeable = $shippingOrder;
    }

    public function chargeItemsAtOnce()
    {
        return collect([
            $this->getShippingCharge(),
            $this->getFuelCharge(),
        ])->filter(function ($item, $key) {
            return $item && $item->base() > 0;
        })->toArray();
    }

    public function executeChargeAtOnce()
    {
        $meta = $this->priceTable();
        $totalPrice = $this->totalPrice();
        $orderId = $this->chargeable->orderId;
        $trackingNumber = $this->chargeable->tracking_no;
        $message = '退件订单' . $orderId . '扣费';

        return $this->executeAtomicCharge($totalPrice, $message, $orderId, $trackingNumber, $meta);
    }

    public function getShippingCharge()
    {
        $shippingChargeBaseOnChannel = $this->chargeable->getShippingPrice();

        // TODO 使用UPS Ground渠道退件 价格固定加1.5
        if ($this->chargeable->shipping_channel_key === 'UPS_Grd') {
            $shippingChargeBaseOnChannel += 1.5;
        }

        return new ChargeItem(static::CHARGE_NAME_SHIPPING, $shippingChargeBaseOnChannel, [
            'discount' => [
                'value' => $this->chargeable->getShippingChargeDiscount(),
                'operator' => '*'
            ]
        ]);
    }

    public function getFuelCharge()
    {
        $fuelRate = $this->chargeable->getFuleRate();

        if (!$fuelRate) {
            return null;
        }

        $shippingChargeBaseOnChannel = $this->chargeable->getShippingPrice();

        return new ChargeItem(static::CHARGE_NAME_FUEL, $shippingChargeBaseOnChannel, [
            'rate' => [
                'value' => $fuelRate,
                'operator' => '*'
            ]
        ]);
    }
}
