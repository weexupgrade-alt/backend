<?php

namespace App\Services\Charge\Manager;

use App\Helper;
use App\ReturnOrder;
use App\Services\Charge\ChargeItem;
use App\Warehouse;
use PHPUnit\TextUI\Help;

class ReturnOrderManager extends ChargeManager
{
    public function __construct(ReturnOrder $shippingOrder)
    {
        $this->chargeable = $shippingOrder;
    }

    public function chargeItemsAtOnce()
    {
        return collect(
            [
                $this->getShippingCharge(),
                $this->getFuelCharge(),
                $this->getHandleCharge(),
                $this->getOverLongPrice(),
                $this->getOverWeightPrice(),
                $this->getOverLargePrice(),
                $this->getBusySeasonCharge(),
            ]
        )->filter(function ($item, $key) {
            return $item && $item->base() > 0;
        })->toArray();
    }

    public function executeChargeAtOnce($force = false)
    {
        $meta = $this->priceTable();
        $totalPrice = $this->totalPrice();
        $orderId = $this->chargeable->orderId;
        $trackingNumber = $this->chargeable->tracking_no;
        $message = '退件订单' . $orderId . '扣费';

        return $this->executeAtomicCharge($totalPrice, $message, $orderId, $trackingNumber, $meta, $force);
    }

    public function getShippingCharge()
    {
        $shippingChargeBaseOnChannel = $this->chargeable->getShippingPrice();

        // TODO 使用UPS Ground渠道退件 价格固定加1.5
        if ($this->chargeable->shipping_channel_key === 'UPS_GRD') {
            $shippingChargeBaseOnChannel += 1.5;
        }

        return new ChargeItem(static::getChargeName('CHARGE_NAME_SHIPPING'), $shippingChargeBaseOnChannel, [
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

        return new ChargeItem(static::getChargeName('CHARGE_NAME_FUEL'), $shippingChargeBaseOnChannel, [
            'rate' => [
                'value' => $fuelRate,
                'operator' => '*'
            ]
        ]);
    }


    public function getHandleCharge()
    {
        $chargeName   = static::getChargeName('CHARGE_NAME_HANDLE');
        $handleCharge = null;

        if ($this->chargeable->source == ReturnOrder::SOURCE_ALI) {
            if (Helper::isAliUser($this->chargeable->user_id)) {
                $handleCharge = 2;
            }
        }

        return new ChargeItem($chargeName, $handleCharge);
    }


    /**
     * 超长附加费
     */
    public function getOverLongPrice()
    {
        $channel = $this->chargeable->getShippingChannel();
        $data = $channel->getExtraPrice($this->chargeable, true);
        return new ChargeItem(static::getChargeName('CHARGE_NAME_OVER_LONG'), $data['over_long_price']);
    }

    /**
     * 超重附加费
     */
    public function getOverWeightPrice()
    {
        $channel = $this->chargeable->getShippingChannel();
        $data = $channel->getExtraPrice($this->chargeable, true);
        return new ChargeItem(static::getChargeName('CHARGE_NAME_OVER_WEIGHT'), $data['over_weight_price']);
    }

    /**
     * 超大件附加费
     */
    public function getOverLargePrice()
    {
        $channel = $this->chargeable->getShippingChannel();
        $data = $channel->getExtraPrice($this->chargeable, true);
        return new ChargeItem(static::getChargeName('CHARGE_NAME_OVER_LARGE'), $data['over_large_price']);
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
            $money = $this->getBusySeasonPrice('long_weight');
            $charge = Helper::getCurrencyData([
                Warehouse::CURRENCY_USD => $money,
                Warehouse::CURRENCY_CAD => 0,
            ], $this->chargeable->currency);

            return new ChargeItem(
                static::getChargeName('CHARGE_NAME_BUSY_SEASON'),
                $charge
            );
        } elseif ($overLargePrice->price() > 0) {
            $money = $this->getBusySeasonPrice('large');
            $charge = Helper::getCurrencyData([
                Warehouse::CURRENCY_USD => $money,
                Warehouse::CURRENCY_CAD => 0,
            ], $this->chargeable->currency);

            return new ChargeItem(
                static::getChargeName('CHARGE_NAME_BUSY_SEASON'),
                $charge
            );
        } else {
            return null;
        }
    }
}
