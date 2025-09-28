<?php

namespace App\Services\Business\Charge\Manager;

use App\Jobs\Charge\CompareChargeJob;
use App\ReturnOrder;
use App\Services\Business\Charge\ChargeItem;
use App\Services\Internal\UserPanel\UserPanelService;

class ReturnOrderManager extends ChargeManager
{
    public const PACKAGE_NAME_RETURN_ORDER = 'return_order';

    public function __construct(ReturnOrder $shippingOrder)
    {
        $this->chargeable = $shippingOrder;
    }

    public function chargeItemsAtOnceParallel()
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

    public function chargeItemsAtOnce()
    {
        if ($this->chargeable->isUserDefinedChannelOrder()) {
            // 自选渠道不计算
            return collect();
        }
        $service = app('user_panel');

        $length = $this->chargeable->length;
        $width = $this->chargeable->width;
        $height = $this->chargeable->height;
        $weight = $this->chargeable->weight;
        $totalVolume = ReturnOrder::getTotalVolume($this->chargeable);
        $postalCode = $this->chargeable->getCustomPostalCode() ?? '';
        $countryCode = $this->chargeable->getCustomCountryCode() ?? '';
        // 计费需要计算的额外参数
        $extraParam = [
            'shipping_channel_key' => $this->chargeable->shipping_channel_key,
            'postal_code' => $postalCode,
            'country_code' => $countryCode,
            'length' => $length,
            'width' => $width,
            'height' => $height,
            'weight' => $weight,
            'total_volume' => $totalVolume,
            'chargeable_id' => (string)$this->chargeable->id,
            'chargeable_class' => get_class($this->chargeable),
        ];
        $packageTable = $service->getChargePackages(
            self::PACKAGE_NAME_RETURN_ORDER,
            UserPanelService::PACKAGE_TYPE_RETURN_ORDER,
            UserPanelService::CHARGE_TYPE_AT_ONCE,
            $this->chargeable->currency,
            $this->chargeable->user_id,
            $this->chargeable->warehouse_id,
            $extraParam
        );

        return collect($packageTable)->filter(function ($item, $key) {
            return $item && $item->base() > 0;
        })->toArray();
    }
    public function doChargeSuccess()
    {
        CompareChargeJob::dispatch($this->chargeable, $this->totalPrice())->onQueue('compare-charge');
    }

    public function executeChargeAtOnce($force = false)
    {
        $meta = $this->priceTable();
        $totalPrice = $this->totalPrice();
        $orderId = $this->chargeable->orderId;
        $trackingNumber = $this->chargeable->tracking_no;
        // @codingStandardsIgnoreLine
        $message = '退件订单' . $orderId . '扣费';
        $meta['eng_message'] = 'ReturnOrder ' . $orderId . ' Charge';

        return $this->executeAtomicCharge($totalPrice, $message, $orderId, $trackingNumber, $meta, $force);
    }

    public function getShippingCharge()
    {
        $shippingChargeBaseOnChannel = $this->chargeable->getShippingPrice();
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
        $channel = $this->chargeable->getShippingChannel();
        if ($channel) {
            $channelPrice = $channel->getBusySeasonPrice();
            $calcType = $channelPrice['calculate_type'] ?? '';

            if ($calcType == 'over_price') {
                $overLongPrice = $this->getOverLongPrice();
                $overWeightPrice = $this->getOverWeightPrice();
                $overLargePrice = $this->getOverLargePrice();

                if ($overLongPrice->price() > 0 || $overWeightPrice->price() > 0) {
                    $charge = $this->getBusySeasonOverPrice($channelPrice, 'long_weight');
                    return new ChargeItem(
                        static::getChargeName('CHARGE_NAME_BUSY_SEASON'),
                        $charge
                    );
                } elseif ($overLargePrice->price() > 0) {
                    $charge = $this->getBusySeasonOverPrice($channelPrice, 'large');
                    return new ChargeItem(
                        static::getChargeName('CHARGE_NAME_BUSY_SEASON'),
                        $charge
                    );
                }
            }

            if ($calcType == 'weight_stage') {
                $shippingResult = $this->chargeable->getShippingPrice(true);
                $shippingZone = array_get($shippingResult, 'chargeable.zone');
                $shippingWeight = array_get($shippingResult, 'chargeable.weight');
                $charge = $this->getBusySeasonWeightStage($channelPrice, $shippingZone, $shippingWeight, false);
                return new ChargeItem(
                    static::getChargeName('CHARGE_NAME_BUSY_SEASON'),
                    $charge
                );
            }
        }
        return null;
    }

    /**
     * 是否允许计费为零
     */
    public function isZeroPermitted()
    {
        // 自选渠道
        if ($this->chargeable->isUserDefinedChannelOrder()) {
            return true;
        }

        // 多次扣费，且来源不是 ali 允许为零
        if ($this->chargeTerm == ChargeManager::CHARGE_TERM_MUTIPLE) {
            if ($this->chargeable->source != ReturnOrder::SOURCE_ALI) {
                return true;
            }
        }
        return false;
    }
}
