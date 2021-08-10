<?php

namespace App\Services\Charge\Manager;

use App\Exceptions\ChargeException;
use App\OutboundOrder;
use App\WeightConverter;
use App\Services\Charge\ChargeItem;

class OutboundOrderManager extends ChargeManager
{
    public function __construct(OutboundOrder $shippingOrder)
    {
        $this->chargeable = $shippingOrder;
    }

    public function chargeItemsAtOnce()
    {
        return collect([
            $this->getShippingCharge(),
            $this->getSigconCharge(),
            $this->getShippingAdditionalCharge(),
            $this->getHandleCharge(),
            $this->getPackingCharge(),
            $this->getServiceCharge(),
            $this->getFuelCharge(),
        ])->filter(function ($item, $key) {
            return $item && $item->base() > 0;
        })->toArray();
    }

    private function isManualPriceTable()
    {
        // PAC_SS渠道手动填写生成PriceTable，不走自动计算
        if ($this->chargeable->isUserDefinedChannelOrder()) {
            $priceTable = $this->chargeable->getRawOriginal('price_table');

            if (!$priceTable) {
                throw new ChargeException("Undefined price table of PAC_SS.");
            }

            return $priceTable;
        }

        return false;
    }

    public function executeChargeAtOnce()
    {
        $meta = $this->priceTable();
        $totalPrice = $this->totalPrice();
        $orderId = $this->chargeable->orderId;
        $message = '出库订单' . $orderId . '扣费';

        return $this->executeAtomicCharge($totalPrice, $message, $orderId, $meta);
    }

    private function rawShippingCharge()
    {
        $shippingResult = $this->chargeable->getShippingPrice(true);
        $shippingCharge = $shippingResult["shipping_price"];
        $channel = $shippingResult["channel"];

        $this->meta['charged_meta'] = $channel->getChargeable();

        // 基础价格是单价，则基础价格要乘以订单重量
        if ($channel->getAttribute('use_price_unit')) {
            $priceTableUnit = $channel->getAttribute('price_table_weight_unit', 'g');
            $shippingCharge *= (new WeightConverter($this->chargeable->weight, 'g'))->getWeightInUnit($priceTableUnit);
        }

        // 基础价格存在最低价，则基础价格要取最低价与计算价格中较大的那个
        $hasLowest = $channel->getAttribute('lowest_price');
        $zone = $channel->getAttribute('zone');
        if ($hasLowest && $zone) {
            $shippingCharge = ($shippingCharge > $hasLowest["z{$zone}"]) ? $shippingCharge : $hasLowest["z{$zone}"];
        }

        return $shippingCharge;
    }

    public function getShippingCharge()
    {
        $chargeName = static::CHARGE_NAME_SHIPPING;
        $shippingCharge = null;
        $options = [];

        if ($this->isManualPriceTable()) {
            $shippingCharge = $this->chargeable->getPriceTableItemPrice($chargeName, true);
        } else {
            $shippingCharge = $this->rawShippingCharge();

            // TODO 渠道单独设置，待处理
            if ($this->chargeable->getShippingChannel()->getAttribute('api') == 'zipto_exp') {
                $discounts = $this->chargeable->getWeightDiscount();
                $orderWeight = $this->chargeable->weightG();

                $discount = null;
                if (!empty($discounts)) {
                    foreach ($discounts as $key => $item) {
                        $arr = explode('-', $key);
                        if (filter_var(
                            (int) $orderWeight,
                            FILTER_VALIDATE_INT,
                            [
                                "options" => [
                                    "min_range" => (int) $arr[0],
                                    "max_range" => (int) $arr[1]
                                ]
                            ]
                        ) == true) {
                            $discount = $item;
                            break;
                        }
                    }
                }

                $operator = $discount > 0 ? "+"  : "-";
                $discount = $discount !== null ? abs($discount) : null;

                return new ChargeItem($chargeName, $shippingCharge, [
                    'discount' => [
                        'value' => $discount,
                        'operator' => $operator
                    ]
                ]);
            }

            $options = [
                'discount' => [
                    'value' => $this->chargeable->getShippingChargeDiscount(),
                    'operator' => '*'
                ]
            ];
        }

        return new ChargeItem($chargeName, $shippingCharge, $options);
    }

    public function getSigconCharge()
    {
        $chargeName = static::CHARGE_NAME_SIGCON;

        $sigconPrice = $this->chargeable->getShippingChannel()->getSigconPrice();

        if ($this->chargeable->isSigcon() && $sigconPrice) {
            $charge = $sigconPrice;
        } else {
            $charge = null;
        }

        return new ChargeItem($chargeName, $charge);
    }

    public function getShippingAdditionalCharge()
    {
        $chargeName = static::CHARGE_NAME_SHIPPING_ADDITIONAL;
        $channel = $this->chargeable->getShippingChannel();

        $charge = $channel->getExtraPrice($this->chargeable);

        return new ChargeItem($chargeName, $charge);
    }

    public function getHandleCharge()
    {
        $chargeName = static::CHARGE_NAME_HANDLE;
        $handleCharge = null;
        $options = [];

        if ($this->isManualPriceTable()) {
            $handleCharge = $this->chargeable->getPriceTableItemPrice($chargeName, true);
        } else {
            $handleCharge = 0.8;
            $discount = $this->chargeable->getProcessingChargeDiscount();
            $operator = $discount > 0 ? "+" : "-";
            $discount = $discount !== null ? abs($discount) : null;

            $options = [
                'discount' => [
                    'value' => $discount,
                    'operator' => $operator
                ]
            ];
        }

        return new ChargeItem($chargeName, $handleCharge, $options);
    }

    public function getPackingCharge()
    {
        $chargeName = static::CHARGE_NAME_PACKING;
        $packingCharge = null;
        $options = [];

        if ($this->isManualPriceTable()) {
            $packingCharge = $this->chargeable->getPriceTableItemPrice($chargeName, true);
        } else {
            $channel = $this->chargeable->getShippingChannel();
            $packingCharge = $channel->getAttribute('charge_packing') ?? $this->chargeable->packing_charge;

            if ($this->chargeable->package_id > 0) {
                $discount = $this->chargeable->getPackageChargeDiscount();
                $operator = $discount > 0 ? "+" : "-";
                $discount = $discount !== null ? abs($discount) : null;
            } else {
                $operator = '--';
                $discount = '';
            }

            $options = [
                'discount' => [
                    'value' => $discount,
                    'operator' => $operator
                ]
            ];
        }

        return new ChargeItem($chargeName, $packingCharge, $options);
    }

    public function getServiceCharge()
    {
        $chargeName = static::CHARGE_NAME_SERVICE;
        $serviceCharge = null;
        $options = [];

        if ($this->isManualPriceTable()) {
            $serviceCharge = $this->chargeable->getPriceTableItemPrice($chargeName, true);
        } else {
            $channel = $this->chargeable->getShippingChannel();

            // 单独配置的服务费附加选项
            $serviceChargeSetting = $channel->getAttribute('charge_service');

            if ($serviceChargeSetting) {
                $serviceCharge = 0;
                // 根据邮编多收取服务费
                if (isset($serviceChargeSetting['postal_code'])) {
                    $postalCode = $this->chargeable->shipToAddress()->postal_code;
                    foreach ($serviceChargeSetting['postal_code'] as $codeRange => $perCharge) {
                        $range = explode('-', $codeRange);
                        if ($postalCode >= $range[0] && $postalCode <= $range[1]) {
                            $serviceCharge += $perCharge;
                            break;
                        }
                    }
                }

                // 根据订单包裹边长多收取服务费
                if (isset($serviceChargeSetting['longest_side'])) {
                    $longestSide = max($this->chargeable->length, $this->chargeable->width, $this->chargeable->height);
                    foreach ($serviceChargeSetting['longest_side'] as $sideRange => $perCharge) {
                        $range = explode('-', $sideRange);
                        if ($longestSide >= $range[0] && $longestSide < $range[1]) {
                            $serviceCharge += $perCharge;
                            break;
                        }
                    }
                }
            }

            if ($channel->getAttribute('service_charge_rate', 0)) {
                $serviceCharge = $this->rawShippingCharge();
                $options = [
                    'rate' => [
                        'value' => $this->chargeable->getServiceChargeRate(),
                        'operator' => '*'
                    ]
                ];
            }
        }

        return new ChargeItem($chargeName, $serviceCharge, $options);
    }

    public function getFuelCharge()
    {
        $chargeName = static::CHARGE_NAME_FUEL;
        $fuelCharge = null;
        $options = [];

        if ($this->isManualPriceTable()) {
            $fuelCharge = $this->chargeable->getPriceTableItemPrice($chargeName, true);
        } else {
            $fuelRate = $this->chargeable->getFuleRate();

            if (!$fuelRate) {
                return null;
            }

            $fuelCharge = $this->rawShippingCharge();
            $options = [
                'rate' => [
                    'value' => $fuelRate,
                    'operator' => '*'
                ]
            ];
        }

        return new ChargeItem($chargeName, $fuelCharge, $options);
    }
}
