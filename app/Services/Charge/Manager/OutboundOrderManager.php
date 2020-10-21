<?php

namespace App\Services\Charge\Manager;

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
            $this->getHandleCharge(),
            $this->getPackingCharge(),
            $this->getServiceCharge(),
            $this->getFuelCharge(),
        ])->filter(function ($item, $key) {
            return $item && $item->base() > 0;
        })->toArray();
    }

    // 从价格表取价格，「拦截」ChargeService计算价格，用于计费前手动写入价格到价格表
    private function priceTableExists()
    {
        // disablePriceTableExists存在且为true，忽略priceTable，永远返回false不存在
        if (isset($this->chargeable->disablePriceTableExists) && $this->chargeable->disablePriceTableExists) {
            return false;
        }

        return $this->chargeable->getRawOriginal('price_table');
    }

    public function executeChargeAtOnce()
    {
        $meta = $this->priceTable();
        $totalPrice = $this->totalPrice();
        $orderId = $this->chargeable->orderId;
        $message = '出库订单' . $orderId . '扣费';

        return $this->executeAtomicCharge($totalPrice, $message, $orderId, $meta);
    }

    public function getShippingCharge()
    {
        $chargeName = static::CHARGE_NAME_SHIPPING;
        $shippingCharge = null;

        if ($this->priceTableExists()) {
            $shippingCharge = $this->chargeable->getPriceTableItemPrice($chargeName, true);
        } else {
            $shippingResult = $this->chargeable->getShippingPrice(true);
            $shippingCharge = $shippingResult["shipping_price"];
            $channel = $shippingResult["channel"];
            $chargeable = $shippingResult["chargeable"];

            $this->chargeable->saveChargedMeta($chargeable);

            // 基础价格是单价，则基础价格要乘以订单重量
            if ($channel->getAttribute('use_price_unit')) {
                $priceTableUnit = $channel->getAttribute('price_table_weight_unit', 'g');
                $shippingCharge *= (new WeightConverter($this->chargeable->weight, 'g'))->getWeightInUnit($priceTableUnit);
            }

            // 基础价格存在最低价，则基础价格要取最低价于计算价格中较大的那个
            $hasLowest = $channel->getAttribute('lowest_price');
            $zone = $channel->getAttribute('zone');
            if ($hasLowest && $zone) {
                $shippingCharge = ($shippingCharge > $hasLowest["z{$zone}"]) ? $shippingCharge : $hasLowest["z{$zone}"];
            }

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
                            array(
                                "options" => array(
                                    "min_range" => (int) $arr[0],
                                    "max_range" => (int) $arr[1]
                                )
                            )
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
        }

        return new ChargeItem($chargeName, $shippingCharge, [
            'discount' => [
                'value' => $this->chargeable->getShippingChargeDiscount(),
                'operator' => '*'
            ]
        ]);
    }

    public function getHandleCharge()
    {
        $chargeName = static::CHARGE_NAME_HANDLE;
        $handleCharge = null;

        if ($this->priceTableExists()) {
            $handleCharge = $this->chargeable->getPriceTableItemPrice($chargeName, true);
        } else {
            $handleCharge = 0.8;
        }

        $discount = $this->chargeable->getProcessingChargeDiscount();

        $operator = $discount > 0 ? "+" : "-";
        $discount = $discount !== null ? abs($discount) : null;

        return new ChargeItem($chargeName, $handleCharge, [
            'discount' => [
                'value' => $discount,
                'operator' => $operator
            ]
        ]);
    }

    public function getPackingCharge()
    {
        $chargeName = static::CHARGE_NAME_PACKING;
        $packingCharge = null;

        if ($this->priceTableExists()) {
            $packingCharge = $this->chargeable->getPriceTableItemPrice($chargeName, true);
        } else {
            $channel = $this->chargeable->getShippingChannel();
            $packingCharge = $channel->getAttribute('charge_packing') ?? $this->chargeable->packing_charge;
        }

        if ($this->chargeable->package_id > 0) {
            $discount = $this->chargeable->getPackageChargeDiscount();
            $operator = $discount > 0 ? "+" : "-";
            $discount = $discount !== null ? abs($discount) : null;
        } else {
            $operator = '--';
            $discount = '';
        }

        return new ChargeItem($chargeName, $packingCharge, [
            'discount' => [
                'value' => $discount,
                'operator' => $operator
            ]
        ]);
    }

    public function getServiceCharge()
    {
        $chargeName = static::CHARGE_NAME_SERVICE;
        $serviceCharge = null;
        $options = [];

        if ($this->priceTableExists()) {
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
                $serviceCharge = $this->chargeable->getShippingPrice();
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

        if ($this->priceTableExists()) {
            $fuelCharge = $this->chargeable->getPriceTableItemPrice($chargeName, true);
        } else {
            $fuelRate = $this->chargeable->getFuleRate();

            if (!$fuelRate) {
                return null;
            }

            $fuelCharge = $this->chargeable->getShippingPrice();
            $options = [
                'rate' => [
                    'value' => $fuelRate,
                    'operator' => '*'
                ]
            ];
        }

        return new ChargeItem(static::CHARGE_NAME_FUEL, $fuelCharge, $options);
    }
}
