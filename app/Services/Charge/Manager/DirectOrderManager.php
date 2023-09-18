<?php

namespace App\Services\Charge\Manager;

use App\DirectOrder;
use App\Exceptions\LogicException;
use App\Helper;
use App\OutboundOrder;
use App\Services\Charge\ChargeItem;
use App\Warehouse;

class DirectOrderManager extends ChargeManager
{
    public function __construct(OutboundOrder $shippingOrder)
    {
        $this->chargeable = DirectOrder::find($shippingOrder->id);
    }

    public function chargeItemsAtOnce()
    {
        return collect([
            $this->getShippingCharge(),
            $this->getSigconCharge(),
            $this->getHandleCharge(),
            $this->getPackingCharge(),
            $this->getServiceCharge(),
            $this->getFuelCharge(),
            $this->getRemotePrice(),
            $this->getOverLongPrice(),
            $this->getOverWeightPrice(),
            $this->getOverLargePrice(),
            $this->getBusySeasonCharge()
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
        $message = '虚拟仓订单' . $orderId . '扣费';
        return $this->executeAtomicCharge($totalPrice, $message, $orderId, $trackingNumber, $meta, $force);
    }

    public function getShippingCharge()
    {
        $shippingCharge = $this->chargeable->getShippingPrice();

        $this->meta['charged_meta'] = ['direct_order'];

        return new ChargeItem(static::getChargeName('CHARGE_NAME_SHIPPING'), $shippingCharge, [
            'discount' => [
                'value' => $this->chargeable->getDirectOrderShippingChargeDiscount(),
                'operator' => '*'
            ]
        ]);
    }

    public function getSigconCharge()
    {
        $chargeName = static::getChargeName('CHARGE_NAME_SIGCON');

        $sigconPrice = $this->chargeable->getShippingChannel()->getSigconPrice();

        if ($this->chargeable->isSigcon() && $sigconPrice) {
            $charge = $sigconPrice;
        } else {
            $charge = null;
        }

        return new ChargeItem($chargeName, $charge);
    }

    public function getHandleCharge()
    {
        $discount = $this->chargeable->getDirectOrderProcessingChargeDiscount();
        // TODO: 加币费用未确认
        $fee = Helper::getCurrencyData([
            Warehouse::CURRENCY_USD => 0.4,
            Warehouse::CURRENCY_CAD => 0.4,
        ], $this->chargeable->currency);

        return new ChargeItem(static::getChargeName('CHARGE_NAME_HANDLE'), $fee, [
            'discount' => [
                'value' => $discount,
                'operator' => "*"
            ]
        ]);
    }

    public function getPackingCharge()
    {
        if ($this->chargeable->package_id > 0) {
            $discount = $this->chargeable->getDirectOrderPackageChargeDiscount();
            $operator = $discount > 0 ? "+" : "-";
            $discount = $discount !== null ? abs($discount) : null;
        } else {
            $operator = '--';
            $discount = '';
        }

        return new ChargeItem(static::getChargeName('CHARGE_NAME_PACKING'), $this->chargeable->packing_charge, [
            'discount' => [
                'value' => $discount,
                'operator' => $operator
            ]
        ]);
    }

    public function getServiceCharge()
    {
        $channel = $this->chargeable->getShippingChannel();

        if (!$channel->getAttribute('service_charge_rate', 0)) {
            return null;
        }

        $shippingChargeBaseOnChannel = $this->chargeable->getShippingPrice();

        return new ChargeItem(static::getChargeName('CHARGE_NAME_SERVICE'), $shippingChargeBaseOnChannel, [
            'rate' => [
                'value' => $this->chargeable->getServiceChargeRate(),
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

        return new ChargeItem(static::getChargeName('CHARGE_NAME_FUEL'), $shippingChargeBaseOnChannel, [
            'rate' => [
                'value' => $fuelRate,
                'operator' => '*'
            ]
        ]);
    }


    /**
     * 偏远附加费
     */
    public function getRemotePrice()
    {

        $channel = $this->chargeable->getShippingChannel();

        $charge = $channel->getRemoteExtraPrice($this->chargeable);
        return new ChargeItem(
            static::getChargeName('CHARGE_NAME_ADDRESS_REMOTE'),
            $charge
        );
    }

    /**
     * 超长附加费
     */
    public function getOverLongPrice()
    {
        $channel = $this->chargeable->getShippingChannel();
        $data = $channel->getExtraPrice($this->chargeable, true);
        return new ChargeItem(
            static::getChargeName('CHARGE_NAME_OVER_LONG'),
            $data['over_long_price']
        );
    }

    /**
     * 超长附加费
     */
    public function getOverWeightPrice()
    {
        $channel = $this->chargeable->getShippingChannel();
        $data = $channel->getExtraPrice($this->chargeable, true);
        return new ChargeItem(
            static::getChargeName('CHARGE_NAME_OVER_WEIGHT'),
            $data['over_weight_price']
        );
    }

    /**
     * 超大件附加费
     */
    public function getOverLargePrice()
    {
        $channel = $this->chargeable->getShippingChannel();
        $data = $channel->getExtraPrice($this->chargeable, true);
        return new ChargeItem(
            static::getChargeName('CHARGE_NAME_OVER_LARGE'),
            $data['over_large_price']
        );
    }

    /**
     * 旺季附加费
     * 收费规则：订单有超长或超重附加费时 旺季附加费收 $4.1 ； 订单有超大附加费时 旺季附加费 $47
     */
    public function getBusySeasonCharge()
    {

        if (!$this->isBusySeason()) {
            return null;
        }
        $overLongPrice = $this->getOverLongPrice();
        $overWeightPrice = $this->getOverWeightPrice();
        $overLargePrice = $this->getOverLargePrice();
        if ($overLongPrice->price() > 0 || $overWeightPrice->price() > 0) {
            return new ChargeItem(
                static::getChargeName('CHARGE_NAME_BUSY_SEASON'),
                $this->getBusySeasonPrice('long_weight')
            );
        } elseif ($overLargePrice->price() > 0) {
            return new ChargeItem(
                static::getChargeName('CHARGE_NAME_BUSY_SEASON'),
                $this->getBusySeasonPrice('large')
            );
        } else {
            return null;
        }
    }
}
