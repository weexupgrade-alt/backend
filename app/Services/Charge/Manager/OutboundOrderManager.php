<?php

namespace App\Services\Charge\Manager;

use App\Exceptions\ChargeException;
use App\Exceptions\LogicException;
use App\Helper;
use App\OutboundOrder;
use App\Warehouse;
use App\WeightConverter;
use App\Services\Charge\ChargeItem;
use Carbon\Carbon;

class OutboundOrderManager extends ChargeManager
{
    //住宅地址附加费 收费时段
    private $residentialPriceTime = ['2022-10-31 00:00:00', '2023-01-15 23:59:59'];

    public function __construct(OutboundOrder $shippingOrder)
    {
        $this->chargeable = $shippingOrder;
        $this->residentialPriceTime = [
            Carbon::parse($this->residentialPriceTime[0]),
            Carbon::parse($this->residentialPriceTime[1]),
        ];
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
            $this->getResidentialExtraPrice(),
            $this->getRemotePrice(),
            $this->getOverLongPrice(),
            $this->getOverWeightPrice(),
            $this->getOverLargePrice(),
            $this->getBusySeasonCharge(),
            $this->getCalsurCharge()
        ])->filter(function ($item, $key) {
            return $item && $item->base() > 0;
        })->toArray();
    }

    private function isManualPriceTable()
    {
        // PAC_SS渠道手动填写生成PriceTable，不走自动计算
        if ($this->chargeable->isUserDefinedChannelOrder()) {
            $priceTable = $this->chargeable->getRawOriginal('price_table');

            if ($this->chargeable->hasScanOrderAt() && !$priceTable) {
                throw new ChargeException("Undefined price table of PAC_SS.");
            }

            return $priceTable;
        }

        return false;
    }

    public function executeChargeAtOnce($force = false)
    {
        $meta = $this->priceTable();
        $totalPrice = $this->totalPrice();
        $orderId = $this->chargeable->orderId;
        $trackingNumber = $this->chargeable->tracking_no;
        $message = '出库订单' . $orderId . '扣费';

        return $this->executeAtomicCharge($totalPrice, $message, $orderId, $trackingNumber, $meta, $force);
    }

    public function doChargeSuccess()
    {
        // $service = app('user_panel');
        // $commodities = $this->chargeable->items();
        // foreach($commodities as $commodity) {
        //     $service->writeProductLog(
        //         $this->getChargeOwner(),
        //         $this->chargeable->warehouse_id,
        //         $commodity->id,
        //         get_class($commodity),
        //         "putaway"
        //     );
        // }
    }

    private function rawShippingCharge()
    {
        $shippingResult = $this->chargeable->getShippingPrice(true);
        $shippingCharge = $shippingResult["shipping_price"];
        $channel = $shippingResult["channel"];

        $this->meta['charged_meta'] = $channel->getChargeable();

        // 价格表价格是否为单位价格
        if ($channel->getAttribute('use_price_unit')) {
            // 取价格表对应的重量单位
            $priceTableUnit = $channel->getAttribute('price_table_weight_unit', 'g');
            // 以价格表重量单位取重量
            $weight = $channel->shippingWeight($this->chargeable, $priceTableUnit);
            // 基础价格是单价，则基础价格要乘以订单重量
            $shippingCharge *= $weight;
        }

        // 基础价格存在最低价，则基础价格要取最低价与计算价格中较大的那个
        $hasLowest = $channel->getAttribute('lowest_price');
        $zone = $channel->getAttribute('zone');
        if ($hasLowest && $zone) {
            $shippingCharge = ($shippingCharge > $hasLowest["z{$zone}"]) ? $shippingCharge : $hasLowest["z{$zone}"];
        }

        return $shippingCharge;
    }

    /**
     * 加州地区附加费
     */
    public function getCalsurCharge()
    {
        $chargeName = static::getChargeName('CHARGE_NAME_CALSUR');
        $calsurCharge = null;
        $options = [];

        $channel = $this->chargeable->getShippingChannel();
        $calsurCharge = $channel->getProvinceExtraPrice($this->chargeable);

        return new ChargeItem($chargeName, $calsurCharge, $options);
    }

    public function getShippingCharge()
    {
        $chargeName = static::getChargeName('CHARGE_NAME_SHIPPING');
        $shippingCharge = null;
        $options = [];

        if ($this->isManualPriceTable()) {
            $shippingCharge = $this->chargeable->getPriceTableItemPrice($chargeName, true);
        } else {
            $shippingCharge = $this->rawShippingCharge();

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
        $chargeName = static::getChargeName('CHARGE_NAME_HANDLE');
        $handleCharge = null;
        $options = [];

        if ($this->isManualPriceTable()) {
            $handleCharge = $this->chargeable->getPriceTableItemPrice($chargeName, true);
        } else {
//            $handleCharge = 1;
            $handleCharge = Helper::getCurrencyData([
                Warehouse::CURRENCY_USD => 1,
                Warehouse::CURRENCY_CAD => 1,
            ], $this->chargeable->currency);

            $options = [
                'discount' => [
                    'value' => $this->chargeable->getProcessingChargeDiscount(),
                    'operator' => "*"
                ]
            ];
        }

        return new ChargeItem($chargeName, $handleCharge, $options);
    }

    public function getPackingCharge()
    {
        $chargeName = static::getChargeName('CHARGE_NAME_PACKING');
        $packingCharge = null;
        $options = [];

        if ($this->isManualPriceTable()) {
            $packingCharge = $this->chargeable->getPriceTableItemPrice($chargeName, true);
        } else {
            $channel = $this->chargeable->getShippingChannel();
            $channelPackingCharge = $channel->getAttribute('charge_packing');
            $packingCharge = $channelPackingCharge ?: $this->chargeable->packing_charge;

            // 如果渠道指定了包材费，即使订单没有选择包材也需要算折扣
            if ($this->chargeable->package_id > 0 || $channelPackingCharge) {
                $discount = $this->chargeable->getPackageChargeDiscount();
                $operator = "*";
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
        $chargeName = static::getChargeName('CHARGE_NAME_SERVICE');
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
        $chargeName = static::getChargeName('CHARGE_NAME_FUEL');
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

    /**
     * 住宅地址附加费
     * ④UPS住宅地址旺季附加费$2.00，收费时间段2022.10.31-2023.1.15；一件代发订单需加收。
     * ⑤FedEx住宅地址旺季附加费$2.40，收费时间段2022.10.31-2023.1.15；一件代发订单需加收。
     */
    public function getResidentialExtraPrice()
    {

        // 非收费时段，无住宅地址附加费
        if (!Carbon::now()->isBetween($this->residentialPriceTime[0], $this->residentialPriceTime[1])) {
            return null;
        }

        // 如果不是住宅地址，不收费
        if ($this->chargeable->shipToAddress()->is_residence != 1) {
            return null;
        }

        // 判断是 ups 还是 fedex
        $shippingChannel = $this->chargeable->getShippingChannel();
        if (empty($shippingChannel)) {
            throw new LogicException("住宅地址附加费：找不到物流渠道");
        }

        if ($shippingChannel->isUPS()) {
            $charge = 2.2;
        } elseif ($shippingChannel->isFEDEX()) {
            $charge = 2.2;
        } elseif ($shippingChannel->isFEDEXLARGE()) {
            $charge = 0.6;
        } elseif ($shippingChannel->isUPSCAD()) {
            $charge = 0;
        } elseif ($shippingChannel->isPOSTCAD()) {
            $charge = 0;
        } else {
            throw new LogicException("住宅地址附加费：不是UPS或者Fedex");
        }

        return new ChargeItem(static::getChargeName('CHARGE_NAME_RESIDENCE'), $charge);
    }


    /**
     * 偏远附加费
     */
    public function getRemotePrice()
    {

        $channel = $this->chargeable->getShippingChannel();
        $charge = $channel->getRemoteExtraPrice($this->chargeable);

        return new ChargeItem(static::getChargeName('CHARGE_NAME_ADDRESS_REMOTE'), $charge);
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
     * 超长附加费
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
