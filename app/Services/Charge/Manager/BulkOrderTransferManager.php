<?php

namespace App\Services\Charge\Manager;

use App\BulkOutboundOrder;
use App\Services\Charge\ChargeItem;
use App\Exceptions\ChargeException;

class BulkOrderTransferManager extends BulkOutboundOrderManager
{
    public function validate()
    {
        $shippingCharge = $this->getShippingCharge();
        $pickupSelfCharge = $this->getPickUpSelfCharge();

        // 运费与自提费必有一个
        if ($shippingCharge->base() <= 0 && $pickupSelfCharge->base() <= 0) {
            throw new ChargeException(static::class . " 大宗订单 " . $this->chargeable->getOrderId() . " 运费与自提费不可同时为0");
        }
        return true;
    }

    public function chargeItemsAtOnce()
    {
        return collect([
            $this->getShippingCharge(),
            $this->getHandleCharge(),
            $this->getPackingCharge(),
            $this->getChangeBarcodeCharge(),
            $this->getCategoryCharge(),
            $this->getPickUpSelfCharge(),
            $this->getRemotePrice(),
            $this->getOverLongPrice(),
            $this->getOverWeightPrice(),
            $this->getOverLargePrice(),
            $this->getBusySeasonCharge()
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

        return new ChargeItem(static::getChargeName('CHARGE_NAME_HANDLE'), $charge, [
            'discount' => [
                'value' => $this->chargeable->getProcessingChargeDiscount(),
                'operator' => "*"
            ]
        ]);
    }

    public function getPickUpSelfCharge()
    {
        $charge = 0;
        $trayCount = $this->chargeable->meta['tray_count'] ?? 0; // 托盘数量

        foreach ($this->chargeable->deliveries as $delivery) {
            if ($delivery->custom_channel == 1) {
                if ($delivery->isTruckChannel()) { // 渠道为卡车，按每个托盘 $20 收取自提费
                    $charge += 20 * $trayCount;
                } else {
                    $charge += 2 * $delivery->boxes->count();
                }
            }
        }

        return new ChargeItem(static::getChargeName('CHARGE_NAME_PICKUP_SELF'), $charge, [
            'discount' => [
                'value' => $this->chargeable->getPickupSelfChargeDiscount(),
                'operator' => "*"
            ]
        ]);
    }

    public function getCategoryCharge()
    {
        if ($this->chargeable->canTransport()) {
            return null;
        }

        $charge = 0;
        // 品类数小于gateCount不计费
        $gateCount = 2;

        foreach ($this->chargeable->deliveryBoxes() as $box) {
            if ($box->items->count() <= $gateCount) {
                continue;
            }

            $charge += 1 * $box->items->count();
        }

        return new ChargeItem(static::getChargeName('CHARGE_NAME_CATEGORY'), $charge);
    }
}
