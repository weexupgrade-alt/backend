<?php

namespace App\Services\Business\Charge\Manager;

use App\Exceptions\ChargeException;
use App\Exceptions\LogicException;
use App\Helper;
use App\Jobs\Charge\CompareChargeJob;
use App\OutboundOrder;
use App\RangeMatcher;
use App\Services\Business\Charge\ChargeItem;
use App\Services\Internal\UserPanel\UserPanelService;
use App\ShippingChannel;
use App\Warehouse;
use Carbon\Carbon;

class OutboundOrderManager extends ChargeManager
{
    public const PACKAGE_NAME_OUTBOUND_ORDER = 'outbound_order';

    private $chargeItemsAtOnceData = null; // 优化扣费速度
    private $chargeItemsAtOnceDataParallel = null;
    private $chargedMeta = [];

    public function __construct(OutboundOrder $shippingOrder)
    {
        $this->chargeable = $shippingOrder;
    }

    public function chargeItemsAtOnceParallel()
    {
        if (!$this->chargeItemsAtOnceDataParallel) {
            $this->chargeItemsAtOnceDataParallel = collect([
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
        return $this->chargeItemsAtOnceDataParallel;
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
        // @codingStandardsIgnoreLine
        $message = '出库订单' . $orderId . '扣费';
        $meta['eng_message'] = 'OutboundOrder ' . $orderId . ' Charge';

        return $this->executeAtomicCharge($totalPrice, $message, $orderId, $trackingNumber, $meta, $force);
    }

    public function chargeItemsAtOnce()
    {
        if (!$this->chargeItemsAtOnceData) {
            // 基础信息参数，保存到 charged_meta 中
            $length = $this->chargeable->length;
            $width = $this->chargeable->width;
            $height = $this->chargeable->height;
            $weight = $this->chargeable->weight;
            $address = $this->chargeable->shipToAddress();
            $totalVolume = OutboundOrder::getTotalVolume($this->chargeable);

            $baseMeta = [
                'address' => $address,
                'length' => $length,
                'width' => $width,
                'height' => $height,
                'actual_weight' => $weight,
                'total_volume' => $totalVolume,
            ];

            if ($this->isManualPriceTable()) {
                // 手动设置的价格表
                $priceItem = [
                    static::getChargeName('CHARGE_NAME_SHIPPING'),
                    static::getChargeName('CHARGE_NAME_HANDLE'),
                    static::getChargeName('CHARGE_NAME_PACKING'),
                    static::getChargeName('CHARGE_NAME_SERVICE'),
                    static::getChargeName('CHARGE_NAME_FUEL'),
                ];
                $manualPriceTable = [];
                foreach ($priceItem as $itemName) {
                    $manualPriceTable[] = new ChargeItem($itemName, $this->chargeable->getPriceTableItemPrice($itemName, true));
                }
                $this->syncChargedMeta($baseMeta);
                $this->chargeItemsAtOnceData = collect($manualPriceTable)->filter(function ($item, $key) {
                    return $item && $item->base() > 0;
                })->toArray();
            } else {
                $service = app('user_panel');

                $postalCode = $this->chargeable->getCustomPostalCode() ?? '';
                $countryCode = $this->chargeable->getCustomCountryCode() ?? '';
                $isSigcon = $this->chargeable->isSigcon() ?? false;
                $isResicence = isset($address->is_residence) ? $address->is_residence == 1 : false;
                $shipToState = $address->state ?? '';
                $shipFromState = $this->chargeable->shipFromAddress()->state ?? '';
                $packingCharge = $this->chargeable->packing_charge ?? 0;

                $orderWeight = $weight;
                $trayCount = $this->getTrayCount();
                if ($this->chargeable->packingMaterial) {
                    $orderWeight += $this->chargeable->packingMaterial->weight;
                }
                $orderItemsCount = $this->chargeable->countItems();
                // 计费需要计算的额外参数
                $extraParam = [
                    'shipping_channel_key' => $this->chargeable->shipping_channel_key,
                    'postal_code' => $postalCode,
                    'country_code' => $countryCode,
                    'is_sigcon' => $isSigcon,
                    'is_residence' => $isResicence,
                    'ship_to_state' => $shipToState,
                    'ship_from_state' => $shipFromState,
                    'packing_material_charge' => $packingCharge,
                    'length' => $length,
                    'width' => $width,
                    'height' => $height,
                    'weight' => $weight,
                    'total_volume' => $totalVolume,
                    'chargeable_id' => (string)$this->chargeable->id,
                    'chargeable_class' => get_class($this->chargeable),
                    // 处理费
                    'order_weight' => (float)$orderWeight,
                    'tray_count' => $trayCount,
                    'order_items_count' => $orderItemsCount,
                    'order_type' => $this->chargeable->order_type
                ];

                $res = $service->getChargePackages(
                    self::PACKAGE_NAME_OUTBOUND_ORDER,
                    UserPanelService::PACKAGE_TYPE_OUTBOUND_ORDER,
                    UserPanelService::CHARGE_TYPE_AT_ONCE,
                    $this->chargeable->currency,
                    $this->chargeable->user_id,
                    $this->chargeable->warehouse_id,
                    $extraParam,
                    true
                );
                $priceTable = isset($res['price_table']) ? $res['price_table'] : $res;
                $metaData = $res['meta_data'] ?? [];

                $this->syncChargedMeta(array_merge($baseMeta, [
                    'zone' => array_get($metaData, 'shipping_zone', ''),
                    'weight' => array_get($metaData, 'shipping_weight', 0),
                    'volume_weight' => array_get($metaData, 'volume_weight', 0),
                    'over_long_weight' => array_get($metaData, 'over_weight', 0),
                    'over_long' => array_get($metaData, 'is_over_long', false),
                    'over_weight' => array_get($metaData, 'is_over_weight', false),
                    'shipping_charge' => array_get($metaData, 'base_shipping_charge', 0),
                    'base_shipping_charge' => array_get($metaData, 'base_shipping_charge', 0),
                    'extra_shipping_charge' => array_sum([array_get($metaData, 'over_long_price', 0), array_get($metaData, 'over_weight_price', 0), array_get($metaData, 'over_large_price', 0)]),
                    'remote_extra_shipping_charge' => array_get($metaData, 'remote_extra_shipping_charge', 0),
                ]));
                $this->chargeItemsAtOnceData = $priceTable;
            }
        }
        return $this->chargeItemsAtOnceData;
    }

    public function doChargeSuccess()
    {
        CompareChargeJob::dispatch($this->chargeable, $this->totalPrice())->onQueue('compare-charge');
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
        $hasLowest = $channel->getLowestPrice();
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
            //美金： 美中IL1 $0.8/订单，其他仓$1/订单（加元都为零）
            $handleCharge = Helper::getCurrencyData([
                Warehouse::CURRENCY_USD => 1,
                Warehouse::CURRENCY_CAD => 0,
            ], $this->chargeable->currency);

            if ($this->chargeable->warehouse_id == 1) {
                $handleCharge = Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 0.8,
                    Warehouse::CURRENCY_CAD => 0,
                ], $this->chargeable->currency);
            }

            // 加元： 第一步，按订单内货物总数，货物总数为1的，继续收固定费用1，超过货物总数1的额外数量，每件0.3；（美金都是零）
            $handleCharge += Helper::getCurrencyData([
                Warehouse::CURRENCY_USD => 0,
                Warehouse::CURRENCY_CAD => 1,
            ], $this->chargeable->currency);

            if ($this->chargeable->countItems() > 1) {
                $moreItems = $this->chargeable->countItems() - 1;
                $handleCharge += Helper::getCurrencyData([
                        Warehouse::CURRENCY_USD => 0,
                        Warehouse::CURRENCY_CAD => 0.3,
                    ], $this->chargeable->currency) * $moreItems;
            }

            // 第二步，按订单重量，即现三方单的阶梯式计费，另外得到一个处理费总数（包含卡板计算得到的费用）；
            $charge = 0;

            $weight = $this->chargeable->weight;
            if ($this->chargeable->packingMaterial) {
                $weight += $this->chargeable->packingMaterial->weight;
            }
            // TODO: 加币费用未确认
            if ($weight <= 500) {
                $charge += Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 0.8,
                    Warehouse::CURRENCY_CAD => 4,
                ], $this->chargeable->currency);
            } elseif ($weight > 500 && $weight <= 1000) {
                $charge += Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 1,
                    Warehouse::CURRENCY_CAD => 4,
                ], $this->chargeable->currency);
            } elseif ($weight > 1000 && $weight <= 2000) {
                $charge += Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 1.5,
                    Warehouse::CURRENCY_CAD => 4,
                ], $this->chargeable->currency);
            } elseif ($weight > 2000 && $weight <= 3000) {
                $charge += Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 1.8,
                    Warehouse::CURRENCY_CAD => 4,
                ], $this->chargeable->currency);
            } elseif ($weight > 3000 && $weight <= 5000) {
                $charge += Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 2,
                    Warehouse::CURRENCY_CAD => 4,
                ], $this->chargeable->currency);
            } elseif ($weight > 5000 && $weight <= 10000) {
                $charge += Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 2.5,
                    Warehouse::CURRENCY_CAD => 4,
                ], $this->chargeable->currency);
            } elseif ($weight > 10000 && $weight <= 15000) {
                $charge += Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 3,
                    Warehouse::CURRENCY_CAD => 4,
                ], $this->chargeable->currency);
            } elseif ($weight > 15000 && $weight <= 20000) {
                $charge += Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 3.5,
                    Warehouse::CURRENCY_CAD => 4,
                ], $this->chargeable->currency);
            } else {
                // $weight > 20000 && $weight <= 25000
                $charge += Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 4,
                    Warehouse::CURRENCY_CAD => 4,
                ], $this->chargeable->currency);
                // > 25000 部分的重量，累加金额
                if ($weight > 25000) {
                    $money = ceil(($weight - 25000) / 5000) * 0.5;
                    $charge += Helper::getCurrencyData([
                        Warehouse::CURRENCY_USD => $money,
                        Warehouse::CURRENCY_CAD => 4,
                    ], $this->chargeable->currency);
                }
            }

            //卡板（托盘）的处理费
            $perTrayCharge = Helper::getCurrencyData([
                Warehouse::CURRENCY_USD => 5,
                Warehouse::CURRENCY_CAD => 10,
            ], $this->chargeable->currency);
            $charge += $perTrayCharge * $this->getTrayCount();

            // 2026年12月1日之前沿用历史处理费（加元：固定 1，美金：美中IL1 $0.8/订单，其他仓$1/订单）
            // @codingStandardsIgnoreLine
            if (Carbon::now()->lt(Helper::generateFutureTiming('2026-12-01', '新版处理费收取（加元）'))) {
                $handleCharge = Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => $handleCharge,
                    Warehouse::CURRENCY_CAD => 1,
                ], $this->chargeable->currency);
            } else {
                //2026年2月1日后 （加元：取第一步，第二步以数额较大的那个为最终处理费，美金：美中IL1 $0.8/订单，其他仓$1/订单）
                $handleCharge = Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => $handleCharge,
                    Warehouse::CURRENCY_CAD => max($handleCharge, $charge),
                ], $this->chargeable->currency);
            }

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
            $channelPackingCharge = $channel->getChargePacking();
            $packingCharge = $channelPackingCharge !== null ? $channelPackingCharge : $this->chargeable->packing_charge;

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

    // 2024-06-05 ZIPTO_HD_LTL 超规格附加费
    private function getLongestSideExtraPrice()
    {
        $channel = $this->chargeable->getShippingChannel();
        $chargeSetting = $channel->getChargeService();
        if (!$chargeSetting) {
            return 0;
        }

        $longestSidePrice = 0;
        if (isset($chargeSetting['longest_side'])) {
            $longestSide = max($this->chargeable->length, $this->chargeable->width, $this->chargeable->height);
            foreach ($chargeSetting['longest_side'] as $sideRange => $perCharge) {
                $mather = new RangeMatcher($sideRange);
                if ($mather->matching($longestSide)) {
                    $longestSidePrice += $perCharge;
                    break;
                }
            }
        }
        return $longestSidePrice;
    }

    // 2024-06-05 ZIPTO_HD_LTL 纽约城区政府附加费
    private function getPostalCodeExtraPrice()
    {
        $channel = $this->chargeable->getShippingChannel();
        $chargeSetting = $channel->getChargeService();
        if (!$chargeSetting) {
            return 0;
        }

        $postalCodePrice = 0;
        if (isset($chargeSetting['postal_code'])) {
            $postalCode = $this->chargeable->shipToAddress()->postal_code;
            foreach ($chargeSetting['postal_code'] as $codeRange => $perCharge) {
                $range = explode('-', $codeRange);
                if ($postalCode >= $range[0] && $postalCode <= $range[1]) {
                    $postalCodePrice += $perCharge;
                    break;
                }
            }
        }
        return $postalCodePrice;
    }

    public function getServiceCharge()
    {
        $chargeName = static::getChargeName('CHARGE_NAME_SERVICE');
        $serviceCharge = null;
        $options = [];

        if ($this->isManualPriceTable()) {
            $serviceCharge = $this->chargeable->getPriceTableItemPrice($chargeName, true);
        } else {
            $serviceCharge = 0;
            // 根据邮编多收取服务费
            $serviceCharge += $this->getPostalCodeExtraPrice();
            // 根据订单包裹边长多收取服务费
            $serviceCharge += $this->getLongestSideExtraPrice();

            // 2024-02-22 去除，https://github.com/zipto/backend-app/issues/2288
            // if ($channel->getAttribute('service_charge_rate', 0)) {
            //    $serviceCharge = $this->rawShippingCharge();
            //    $options = [
            //        'rate' => [
            //            'value' => $this->chargeable->getServiceChargeRate(),
            //            'operator' => '*'
            //        ]
            //    ];
            // }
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

            /**
             * 如果为 ZIPTO_HD_LTL 渠道，燃油附加费单独计算
             * 计算公式为：(运费+服务费+偏远地址附加费+加州地区附加费)*燃油费费率
             * 运费，服务费使用折扣后的最终金额计算
             */
            /** @var ShippingChannel $shippingChannel */
            $shippingChannel = $this->chargeable->getShippingChannel();

            // 去掉渠道显性判断 ZIPTO_HD_LTL 2. 是否单独计算燃油附加费
            if ($shippingChannel && $shippingChannel->calcFuelSurchargeSeparate()) { /** @phpstan-ignore-line */
                // 运费
                $shippingCharge = $this->getShippingCharge()->price() ?? 0;
                // 纽约城区政府附加费
                $serviceCharge = $this->getPostalCodeExtraPrice() ?? 0;
                // 偏远地址附加费
                $remotePrice = $this->getRemotePrice()->price() ?? 0;
                // 加州地区附加费
                $calsurPrice = $this->getCalsurCharge()->price() ?? 0;
                $fuelCharge = $shippingCharge + $serviceCharge + $remotePrice + $calsurPrice;
            } else {
                // 拿取运费最终价格进行计算
                $fuelCharge = $this->getShippingCharge()->price() ?? 0;
            }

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
        // 不在住宅旺季附加费收费时间段内，不收费
        if (!$this->isResidentialExtraTime()) {
            return null;
        }

        // 如果不是住宅地址，不收费
        if ($this->chargeable->shipToAddress()->is_residence != 1) {
            return null;
        }

        /** @var ShippingChannel $shippingChannel */
        $shippingChannel = $this->chargeable->getShippingChannel();
        if (empty($shippingChannel)) { /** @phpstan-ignore-line */
            throw new LogicException(Helper::trans('outbound-order.get-residential-extra-price.shipping-channel-not-found'));
        }

        // 判断是 ups 还是 fedex
        // 此处保持之前逻辑，只有 ups 和 fedex 才收住宅地址附加费，其他进行报错
        /**
         * 现在所有渠道都在配置文件里面 填写的有住址地址附加费，都是0，
         * 如果后续其他渠道也需要收住宅地址附加费，需要在配置文件里面改写，并且删除下面的判断
         * @wangdeer 如果某个渠道支持住宅地址附加费，需要在对应的渠道类重写 getResidentialExtraPrice 方法进行支持
         */
        // 去掉渠道显性判断 FedEx_GRD 2. 是否收住宅地址附加费
        // 去掉渠道显性判断 FedEx_GRD_LARGE 2. 是否收住宅地址附加费
        // 去掉渠道显性判断 UPS_2_DAY_AIR 2. 是否收住宅地址附加费
        // 去掉渠道显性判断 UPS_CAD_GRD 2. 是否收住宅地址附加费
        // 去掉渠道显性判断 UPS_GRD 2. 是否收住宅地址附加费
        // 去掉渠道显性判断 UPS_Mail_Innovations_Return 2. 是否收住宅地址附加费
        $charge = $shippingChannel->getResidentialExtraPrice();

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
     * 收费规则：订单有超长或超重附加费时，收超长超重旺季附加费；订单有超大附加费时，收超大旺季附加费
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
                $charge = $this->getBusySeasonWeightStage($channelPrice, $shippingZone, $shippingWeight);
                return new ChargeItem(
                    static::getChargeName('CHARGE_NAME_BUSY_SEASON'),
                    $charge
                );
            }
        }
        return null;
    }

    protected function getTrayCount()
    {
        return $this->chargeable->meta['tray_count'] ?? 0;
    }

    protected function syncChargedMeta($extra = [])
    {
        if (empty($this->chargedMeta)) {
            $order = $this->chargeable;
            $channel = $this->chargeable->getShippingChannel();
            $this->chargedMeta = [
                "key" => get_class($order) . "-" . ($order->getOrderId() ?: $order->id),
                "attributes" => $channel->toArray(),
                "warehouse" => $order->warehouse_id,
                "address" => [],
                "zone" => '',
                // 扫描实重
                "actual_weight" => 0,
                "actual_weight_unit" => 'g',
                // 产品总重
                "items_weight" => $order->itemsWeight(),
                "items_weight_unit" => 'g',
                // 体积重
                'volume_weight' => 0,
                "volume_weight_unit" => 'g',
                // 计费重 = max(扫描实重, 体积重, 产品总重)
                'weight' => 0,
                'weight_unit' => $channel->getPriceTableWeightUnit(),
                "length" => 0,
                "width" => 0,
                "height" => 0,
                "base_shipping_charge" => 0,
                "over_long" => false,
                "over_long_weight" => 0,
                "over_weight" => false,
                "extra_shipping_charge" => 0,
                "remote_extra_shipping_charge" => 0,
                "shipping_charge" => 0,
                "cal_price_without_zone" => false,
            ];
        }

        $this->chargedMeta = array_merge($this->chargedMeta, $extra);
        $this->meta['charged_meta'] = $this->chargedMeta;
    }
}
