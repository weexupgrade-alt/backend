<?php

namespace App;

use App\Exceptions\LogicException;
use App\Models\ChannelsPriceTable;
use App\Models\ChannelsBlockArea;
use App\Models\ChannelsRemoteExtraTable;
use App\Models\ChannelsZoneTable;
use App\Services\Business\Charge\ChargeItem;
use App\Services\Business\Charge\Manager\ChargeManager;
use App\Services\Business\ShippingChannels\Factories\ShippingChannelFactory;
use App\Services\Global\SingletonPool\PoolShippingChannel;
use App\Services\Internal\Logistics\Carrier;
use Illuminate\Support\Facades\Cache;
use Webit\Util\EvalMath\EvalMath;
use App\Services\Internal\Notify\Feishu;
use App\Helper;

class ShippingChannel
{
    use \App\Traits\WeightConverterTrait;

    public const SERVICE_DELCON = 'DELCON';
    public const SERVICE_SIGCON = 'SIGCON';
    public const COMMON_PARAMETERS = [
        'api',
        'busy_season_price',
        'busy_season_time_slot',
        'chinese_name',
        'english_name',
        'key',
        'name',
        'residential_extra_price',
        'residential_extra_time',
        'enabled_parameters',
        'disabled',
        'warehouse_id',
        'extra_params', // 附加参数
        'over_extra_price_and_rules', // 附加费计算公式
    ];

    /**
     * @var string
     * 渠道名称
     */
    protected string $name;

    /**
     * @var string
     * 渠道标识
     */
    public string $key;

    /**
     * @var string
     * 渠道分类
     */
    public string $class;

    /**
     * @var string
     * 渠道国家
     */
    public string $country;

    /**
     * @var string
     * 渠道中文名称
     */
    protected string $chinese_name;

    /**
     * @var string
     * 渠道英文名称
     */
    protected string $english_name;

    /**
     * 物流地址
     */
    protected $tracking_url = null;

    /**
     * @var string
     * 区域表
     */
    protected string $zone_table = '';
    /**
     * @var string
     * 价格表
     */
    protected string $price_table = '';

    /**
     * @var string
     * 渠道api
     */
    protected string $api;
    /**
     * @var array raw channel config array
     */
    protected $attributes;
    /**
     * @var array charged order array
     */
    protected $chargeable = [];

    /**
     * ShippingChannel constructor.
     * @param $attributes
     */
    public function __construct(array $attributes = [])
    {
        $this->attributes = $attributes;
    }

    // 配置应用方法
    public function applyConfig(array $attributes)
    {
        $this->attributes = $attributes;
    }

    public static function services()
    {
        return [
            static::SERVICE_DELCON,
            static::SERVICE_SIGCON,
        ];
    }

    public function toArray()
    {
        return $this->attributes;
    }

    public function getChargeable()
    {
        return $this->chargeable;
    }

    public function setChargeable($chargeable)
    {
        $this->chargeable = $chargeable;
    }

    /**
     * get channel config file
     *
     * @param string $key
     * @param mixed $default
     * @return mixed
     */
    public function getAttribute($key, $default = null)
    {
        if ($key == 'price_table') {
            return $this->getPriceTable();
        }

        if ($key == 'zone_table') {
            return $this->getZoneTable($default);
        }

        if (isset($this->attributes[$key])) {
            return $this->attributes[$key];
        } else {
            return $default;
        }
    }

    public function setAttribute($key, $value)
    {
        if (!$this->attributes) {
            $this->attributes = [];
        }
        $this->attributes[$key] = $value;
    }

    /**
     * get shipping price from price table with zone and weight
     *
     * @param ShippingOrderInterface $order
     * @param integer $zone
     * @param float $weight
     * @return float|null
     * @throws LogicException
     */
    public function getZoneShippingPrice(ShippingOrderInterface $order, $zone, $weight)
    {
        if ($weight == 0) {
            return 0;
        }

        $priceTable = $this->getPriceTable($order) ?? [];

        foreach ($priceTable as $record) {
            $weightRange = $record['weight'];
            $mather = new RangeMatcher($weightRange);

            if ($mather->matching($weight)) {
                $zone = trim(strtolower($zone));

                try {
                    $originPrice = $record['z' . $zone] ?? $record[$zone];
                } catch (\ErrorException $e) {  /** @phpstan-ignore-line */
                    throw new LogicException(Helper::trans('shipping-channel.get-zone-shipping-price.cant-find-price', ['zone' => $zone]));
                }

                $price = round($originPrice, 2);
                return $price;
            }
        }

        return null;
    }

    /**
     * @param $order
     * @return array|int|mixed|null
     * @throws LogicException
     * 得到超长超重附加费 和 偏远地址附加费组成的数组
     * @deprecated 未查到调用
     */
    public function getExtraPriceWithRemote($order)
    {
        \App\Helper::deprecatedLog('ShippingChannel::getExtraPriceWithRemote');
        $isReturnOrder = $order instanceof ReturnOrder;

        $address = $isReturnOrder ? $order->shipFromAddress() : $order->shipToAddress();
        if (!$address) {
            throw new LogicException(Helper::trans('shipping-channel.common.cant-find-address'), 100);
        }

        $priceTable = [];
        $extraCharge = $this->getExtraPrice($order);
        $priceTable[] = $extraCharge ? $extraCharge->toArray() : [];

        if ($isReturnOrder) {
            return $priceTable;
        }

        $remoteExtraCharge = $this->getRemoteExtraPrice($order);
        $remoteChargeItem = new ChargeItem(
            ChargeManager::getChargeName('CHARGE_NAME_ADDRESS_REMOTE'),
            $remoteExtraCharge
        );
        $priceTable[] = $remoteChargeItem->toArray();
        return $priceTable;
    }

    public function getExtraPrice(ShippingOrderInterface $order, $withOverResults = false)
    {
        $api = $this->getApiClassInstance($order);

        $apiParams = $this->getAttribute('api_params');
        return $api->extraPrice($apiParams, $withOverResults);
    }

    /**
     *
     * 针对特定发货或收获省份/州的额外运费
     * issue #1178
     *
     * @param ShippingOrderInterface $order
     * @return float
     * @throws LogicException
     */
    public function getProvinceExtraPrice(ShippingOrderInterface $order)
    {

        //初始化省份/州附加费
        $extraPrice = 0;

        //特定省份附加费, 针对CA省份额外收取17美金 , 无论发件还是收件
        $provinceExtraPrice = $this->getProvinceExtraPriceValue();

        if (!$provinceExtraPrice) {
            return $extraPrice;
        }

        //获取发发件省/州与收件省/州的地址
        $shipFromAddress = $order->shipFromAddress();
        $shipToAddress = $order->shipToAddress();

        //检查地址是否存在
        if (!$shipFromAddress || !$shipToAddress) {
            throw new LogicException(Helper::trans('shipping-channel.common.cant-find-address'), 100);
        }

        $fromProvince = $order->shipFromAddress()->state;
        $toProvince = $order->shipToAddress()->state;

        //无论发件省还是收件省，任意一个符合配置，则收取额外附加费17美金
        if (isset($provinceExtraPrice['shipFrom'][$fromProvince])) {
            $extraPrice = $provinceExtraPrice['shipTo'][$fromProvince];
        }

        if (isset($provinceExtraPrice['shipTo'][$toProvince])) {
            $extraPrice = $provinceExtraPrice['shipTo'][$toProvince];
        }

        //日志记录
        $orderClass = get_class($order);
        /** @phpstan-ignore-next-line */
        \App\Helper::writeLog("province_extra_price", "class:{$orderClass},id:{$order->id},fromProvince:{$fromProvince},toProvince:{$toProvince},extraPrice:{$extraPrice}");

        return $extraPrice;
    }

    /**
     *
     * 偏远地区附加费
     * issue #1178 2023/03/09重构，增加重量逻辑
     *
     * @param ShippingOrderInterface $order
     * @return float
     * @throws LogicException
     */
    public function getRemoteExtraPrice(ShippingOrderInterface $order)
    {
        //检查收货地址是否存在
        $address = $order->shipToAddress();
        if (!$address) {
            throw new LogicException(Helper::trans('shipping-channel.common.cant-find-address'), 100);
        }

        //收件邮编
        $toPostalCode = $address->postal_code;

        //偏远地区附加费表格
        $remoteExtraTableName = $this->getRemoteExtraZoneTableName();
        //偏远附加费价格
        $remoteExtraPrice = $this->getRemoteExtraPriceValue();
        //偏远地区附加费类型，fixed 按固定，weight 按重量
        $remoteExtraPriceType = $this->getRemoteExtraPriceType();

        //初始化偏远地区附加费
        $extraPrice = 0;

        //没有设置偏远地区附加费，直接返回
        if (!$remoteExtraTableName || !$remoteExtraPrice) {
            return $extraPrice;
        }

        //根据邮编检查是否属于偏远地区
        $zone = $this->getRemoteExtraZoneOfPostalCode($toPostalCode);

        if (!$zone || !isset($remoteExtraPrice[$zone])) {
            return $extraPrice;
        }

        // 判断偏远附加费类型是否为按重量
        if ($remoteExtraPriceType == 'by_weight') {
            //取体积重、产品重、超长重中的最大值，单位磅
            $weight = $this->shippingWeight($order, 'kg');

            //按照每kg价格计算偏远附加费
            $extraPriceByWeight = $remoteExtraPrice[$zone]['per_kg'] * $weight;
            $extraPriceByWeight = round($extraPriceByWeight, 2);

            //最小附加费金额
            $minPrice = $remoteExtraPrice[$zone]['min_price'];

            //如果附加费大于最小金额，按附加费收取，否则按最小金额收取
            $extraPrice += ($extraPriceByWeight > $minPrice) ? $extraPriceByWeight : $minPrice;

            //日志记录
            $class = get_class($order);
            /** @phpstan-ignore-next-line */
            \App\Helper::writeLog("remote_extra_price", "class:{$class},id:{$order->id},postcode:{$toPostalCode},zone:{$zone},weight:{$weight},extraPriceByWeight:{$extraPriceByWeight},min_price:{$minPrice}\n");
        } else {
            //按固定金额计算偏远附加费
            $extraPrice += $remoteExtraPrice[$zone];
        }

        return $extraPrice;
    }

    // 不发货地区邮编检查，返回是否为不发货地区
    public function isBlockArea($customPostalCode)
    {
        if (!$this->hasBlockArea()) {
            return false;
        }

        $blockKey = $this->getBlockAreaTable();
        $blockArea = ChannelsBlockArea::getData($blockKey);

        if (!$blockArea || !is_array($blockArea)) {
            return false;
        }

        return in_array(substr($customPostalCode, 0, 5), $blockArea, true)
            || in_array(substr($customPostalCode, 0, 3), $blockArea, true);
    }


    /**
     * get this order's shipping price
     *
     * @param ShippingOrderInterface $order
     * @return float|null
     * @throws LogicException
     */
    public function getShippingPrice(ShippingOrderInterface $order)
    {
        $shippingCharge = null;
        $class = get_class($order);
        $isReturnOrder = $order instanceof ReturnOrder;
        $key = $class . "-" . ($order->getOrderId() ?: $order->id);  /** @phpstan-ignore-line */

        // 固定价格
        $res = $this->getPrice();
        if ($res) {
            return $res;
        }

        // 退件订单，运费邮编以发件人为准
        $address = $isReturnOrder ? $order->shipFromAddress() : $order->shipToAddress();
        if (!$address) {
            throw new LogicException(Helper::trans('shipping-channel.common.cant-find-address'), 100);
        }

        $customPostalCode = $address->postal_code;
        $customCountryCode = $address->country ?? 'US';
        $warehouseId = $order->getWarehouseId() ?: null;

        // 不发货地区
        $hitBlockArea = $this->isBlockArea($customPostalCode);
        if ($hitBlockArea) {
            throw new LogicException(Helper::trans('shipping-channel.get-shipping-price.postal-code-not-in-service-area', ['postalCode' => $customPostalCode]));
        }

        // 价格表
        $zone = $this->getShippingZone($customPostalCode, $customCountryCode, $warehouseId);

        $priceTableUnit = $this->getAttribute('price_table_weight_unit', 'oz');
        $calPriceWithoutZone = $this->getAttribute('price_without_zone', false);// msg: gzy 疑似没有使用到这个参数，并且也没有这个参数了
        $shippingWeight = $this->shippingWeight($order, $priceTableUnit);

        // 没有找到zone且价格查询与zone无关
        if (is_null($zone) && $calPriceWithoutZone) {
            throw new LogicException(Helper::trans('shipping-channel.get-shipping-price.cant-find-shipping-zone'), 100);
        }

        if (is_null($zone) || $calPriceWithoutZone) {
            // 设置了价格表 没设置分区表 表明渠道是不分区计价的
            if ($this->isSetPriceTable() && (!$this->isSetZoneTable() || $calPriceWithoutZone)) {
                $shippingCharge = $this->getNoZoneShippingPrice($order, $shippingWeight);
            } else {
                throw new LogicException(Helper::trans('shipping-channel.get-shipping-price.cant-find-shipping-zone'), 100);
            }
        }

        $baseCharge = 0;
        $extraCharge = Carrier::getDefaultExtraPrice();
        $remoteExtraCharge = 0;

        if (!$shippingCharge) {
            $this->setAttribute('zone', $zone);

            $shippingCharge = $baseCharge = $this->getZoneShippingPrice($order, $zone, $shippingWeight);

            if (is_null($shippingCharge)) {
                throw new LogicException(Helper::trans('shipping-channel.get-shipping-price.cant-calc-price'), 200);
            }

            $extraCharge = $this->getExtraPrice($order, true);
            // 退件订单不收取zonea/zoneb附加费

            $remoteExtraCharge = $isReturnOrder ? 0 : $this->getRemoteExtraPrice($order);
        }

        $this->setChargeable(array_merge($this->getChargeable(), [
            "key" => $key,
            "attributes" => $this->toArray(),
            "warehouse" => $warehouseId,
            "address" => $address,
            "zone" => $zone,
            // 扫描实重
            "actual_weight" => data_get($order, 'actual_weight', 0),
            "actual_weight_unit" => 'g',
            // 产品总重
            "items_weight" => $order->itemsWeight(),
            "items_weight_unit" => 'g',
            // 体积重
            "volume_weight" => $this->volumeWeight($order, 'g'),
            "volume_weight_unit" => 'g',
            // 计费重 = max(扫描实重, 体积重, 产品总重)
            "weight" => $shippingWeight,
            "weight_unit" => $priceTableUnit,
            "length" => data_get($order, 'length', 0),
            "width" => data_get($order, 'width', 0),
            "height" => data_get($order, 'height', 0),
            "base_shipping_charge" => $baseCharge,
            "over_long" => data_get($extraCharge, 'over_long'),
            "over_long_weight" => data_get($extraCharge, 'over_long_weight'),
            "over_weight" => data_get($extraCharge, 'over_weight'),
            "extra_shipping_charge" => data_get($extraCharge, 'extra_price'),
            "remote_extra_shipping_charge" => $remoteExtraCharge,
            "shipping_charge" => $shippingCharge,
            "cal_price_without_zone" => $calPriceWithoutZone,
        ]));

        return $shippingCharge;
    }

    /**
     * find witch warehouse id will be use
     *
     * @return int|null
     */
    public function getWarehouseId($postalCode, $countryCode)
    {
        // TODO 2020-07-16 只在1、2、4、8号仓库内执行auto
        $warehouses = Warehouse::whereIn("id", [1, 2, 4, 8])->get();
        $warehouseId = null;
        $compareZone = null;

        foreach ($warehouses as $warehouse) {
            if ($warehouse->country != "US") {
                continue;
            }

            $zone = $this->getShippingZone($postalCode, $countryCode, $warehouse->id);
            // 1 根据邮编自动获取分区 存在唯一的最小分区 则直接返回最小分区所属仓库
            // 2 如存在多个最小分区 且存在唯一自营和至少一个加盟 优先返回自营仓库
            // 3 如存在多个最小分区 且存在多个自营 优先返回序号最大的自营仓库
            // 4 如存在多个最小分区 且不存在自营 且存在多个加盟 优先返回序号最大的加盟仓库
            if ($compareZone == null || $zone < $compareZone || ($zone == $compareZone && $warehouse->type == Warehouse::TYPE_OFFICIAL)) {
                $compareZone = $zone;
                $warehouseId = $warehouse->id;
            }
        }

        if (is_null($warehouseId)) {
            throw new LogicException(Helper::trans('shipping-channel.get-warehouse-id.cant-find-warehouse'), 200);
        }

        //TODO 临时调整，3号仓库转1号仓库
        if ($warehouseId == 3) {
            $warehouseId = 1;
        }

        return $warehouseId;
    }

    /**
     * get shipping zone of this order
     *
     * @return integer|null
     */
    public function getShippingZone($postalCode, $countryCode, $warehouseId)
    {
        if ($this->getAttribute('zone_table', $warehouseId)) {
            if ($this->isInternationalChannel()) {
                // 国际渠道通过国家代码获取分区
                $zone = $this->getZoneOfCountryCode($countryCode, $warehouseId);
                // 有一些国际渠道， 例如DHL_PARCEL_INT_DIRECT_PLT ，还需要根据邮编获取分区
                if (in_array($zone, ['CA-1', 'CA-2', 'CA-3', 'CA-4'])) {
                    $zoneOfPostalCode = $this->getZoneOfPostalCode($postalCode, $warehouseId);
                    return $zoneOfPostalCode;
                } else {
                    return $zone;
                }
            } else {
                // 国内渠道通过邮编获取分区
                return $this->getZoneOfPostalCode($postalCode, $warehouseId);
            }
        } else {
            return null;
        }
    }
    /**
     * 基于GetShippingPrice中的逻辑获取分区
     */
    public function getShippingZoneFromOrder(ShippingOrderInterface $order)
    {
        // 退件订单，运费邮编以发件人为准
        $address = $order instanceof ReturnOrder ? $order->shipFromAddress() : $order->shipToAddress();
        if (!$address) {
            throw new LogicException(Helper::trans('shipping-channel.common.cant-find-address'), 100);
        }
        $customPostalCode = $address->postal_code;
        $customCountryCode = $address->country ?? 'US';
        $warehouseId = $order->getWarehouseId() ?: null;
        // 不发货地区
        $hitBlockArea = $this->isBlockArea($customPostalCode);
        if ($hitBlockArea) {
            throw new LogicException(Helper::trans('shipping-channel.get-shipping-price.postal-code-not-in-service-area', ['postalCode' => $customPostalCode]));
        }
        // 区域
        return $this->getShippingZone($customPostalCode, $customCountryCode, $warehouseId);
    }

    /**
     * get shipping weight
     *
     * if shipping channel has volume weight parameter,
     * using max number of volume weight and order weight
     * to calc order shipping weight
     *
     * @param ShippingOrderInterface $order
     * @param $unit string 单位
     * @return float
     * @throws \Exception
     */
    public function shippingWeight(ShippingOrderInterface $order, $unit = 'lb')
    {
        $overLongWeight = $this->overLongWeight($order, $unit);
        $orderWeight = $this->orderWeight($order, $unit);
        $volumeWeight = $this->volumeWeight($order, $unit);

        // 取体积重、产品重、超长重中的最大值
        return max($volumeWeight, $orderWeight, $overLongWeight);
    }

    public function overLongWeight(ShippingOrderInterface $order, $unit = 'lb')
    {
        $extraCharge = $this->getExtraPrice($order, true);
        $overLongWeight = 0;

        if (empty($extraCharge['over_long_weight'])) {
            return $overLongWeight;
        }

        $overLongWeight = $extraCharge['over_long_weight'];

        if ($unit == 'lb') {
            $overLongWeight = $this->gToLb($overLongWeight);
        } elseif ($unit == 'oz') {
            $overLongWeight = $this->gToOz($overLongWeight);
        } elseif ($unit == 'kg') {
            $overLongWeight = $this->gToKg($overLongWeight);
        } elseif ($unit == 'g') {
            $overLongWeight = $overLongWeight;
        } else {
            throw new LogicException(Helper::trans("shipping-channel.shipping-weight.unknown-unit"));
        }

        return $overLongWeight;
    }

    public function orderWeight(ShippingOrderInterface $order, $unit = 'lb')
    {
        $orderWeight = null;
        // 默认单位为克（g）
        $orderWeightInG = $order->weightG();

        if ($unit == 'lb') {
            $orderWeight = $this->gToLb($orderWeightInG);
        } elseif ($unit == 'oz') {
            $orderWeight = $this->gToOz($orderWeightInG);
        } elseif ($unit == 'kg') {
            $orderWeight = $this->gToKg($orderWeightInG);
        } elseif ($unit == 'g') {
            $orderWeight = $orderWeightInG;
        } else {
            throw new LogicException(Helper::trans("shipping-channel.shipping-weight.unknown-order-unit"));
        }

        return $orderWeight;
    }

    public function volumeWeight(ShippingOrderInterface $order, $unit = 'lb')
    {
        $isReturnOrder = $order instanceof ReturnOrder;
        $volumeWeightParameter = $this->getVolWeightParameter($isReturnOrder);

        if (!$volumeWeightParameter) {
            return 0;
        }

        // 默认单位为克（g）
        $volumeWeight = Helper::getVolumeWeight($order->calcVolume(), $volumeWeightParameter);

        // 批量中转订单，非转运、未选择包材,体积重 = 原体积重 * 1.3  https://github.com/zipto/backend-app/issues/455
        /** @psalm-suppress NoInterfaceProperties */
        if ($order->getOrderType() == OutboundOrder::class && $order->order_type == OutboundOrder::TYPE_TRANSFER && !$order->is_transport && $order->box && !$order->box->packingMaterial) { /** @phpstan-ignore-line */
            $volumeWeight = \bcmul($volumeWeight, 1.3, 2);
        }

        if ($unit == 'lb') {
            $volumeWeight = $this->gToLb($volumeWeight);
        } elseif ($unit == 'oz') {
            $volumeWeight = $this->gToOz($volumeWeight);
        } elseif ($unit == 'kg') {
            $volumeWeight = $this->gToKg($volumeWeight);
        } elseif ($unit == 'g') {
        } else {
            throw new LogicException(Helper::trans("shipping-channel.shipping-weight.unknown-volume-unit"));
        }

        return $volumeWeight;
    }


    /**
     * @param $weight
     * @return float|int
     * @throws \Exception
     * 在获得订单重、体积重、长度重调用到
     */
    protected function gToLb($weight)
    {
        return $this->setFromWeightAndUnit($weight, 'g')->getWeightInUnit('lb');
    }

    protected function gToOz($weight)
    {
        return $this->setFromWeightAndUnit($weight, 'g')->getWeightInUnit('oz');
    }

    protected function gToKg($weight)
    {
        return $this->setFromWeightAndUnit($weight, 'g')->getWeightInUnit('kg');
    }

    /**
     * 获取不分区的运费
     *
     * @param ShippingOrderInterface $order
     * @param $weight
     * @return float|null
     */
    public function getNoZoneShippingPrice(ShippingOrderInterface $order, $weight, $tableType = 'price_table')
    {
        if ($weight == 0) {
            return 0;
        }

        $priceTable = $this->getPriceTable($order, $tableType);

        foreach ($priceTable as $record) {
            $weightRange = $record['weight'];
            $mather = new RangeMatcher($weightRange);

            if ($mather->matching($weight)) {
                $price = round($record['price'], 2);
                return $price;
            }
        }

        return null;
    }

    /**
     * @return bool
     * 是否设置了区域表
     */
    public function isSetZoneTable(): bool
    {
        return !!$this->getAttribute('zone_table', false);
    }

    /**
     * @return bool
     * 是否设置了价格表
     */
    public function isSetPriceTable(): bool
    {
        return !!$this->getAttribute('price_table', false);
    }

    public function getRemoteExtraZoneOfPostalCode($shipToPostalCode)
    {
        $shortPostalCode = substr($shipToPostalCode, 0, 5);
        $zoneTable = $this->getRemoteExtraZoneTable();
        // 这里看偏远地区怎么查， 某些渠道是区间的形式（form-to） 所以要使用区间的形式来查
        // 老的美元区的逻辑不动
        $filterMethod = $this->getRemoteFilterMethod();

        if ($filterMethod == 'interval') {
            foreach ($zoneTable as $records) {
                if (!$records) {
                    continue;
                }

                foreach ($records as $zone => $record) {
                    $mather = new RangeMatcher($record);
                    if ($mather->matching($shipToPostalCode)) {
                        return $zone;
                    }
                }
            }
            return null;
        }

        // 二维数组转一维,并给定特殊的键，并排序
        $zoneATable = array_flip(array_column($zoneTable, 'zonea'));
        $zoneBTable = array_flip(array_column($zoneTable, 'zoneb'));
        $mountainousTable = array_flip(array_column($zoneTable, 'mountainous'));
        $alaskaTable = array_flip(array_column($zoneTable, 'alaska'));
        $hawaiiTable = array_flip(array_column($zoneTable, 'hawaii'));
        $defaultTable = array_flip(array_column($zoneTable, 'default'));

        unset($zoneATable['']);
        unset($zoneBTable['']);
        unset($mountainousTable['']);
        unset($alaskaTable['']);
        unset($hawaiiTable['']);
        unset($defaultTable['']);

        array_walk($zoneATable, function (&$value) {
            $value = 'zonea';
        });
        array_walk($zoneBTable, function (&$value) {
            $value = 'zoneb';
        });
        array_walk($mountainousTable, function (&$value) {
            $value = 'mountainous';
        });
        array_walk($alaskaTable, function (&$value) {
            $value = 'alaska';
        });
        array_walk($hawaiiTable, function (&$value) {
            $value = 'hawaii';
        });
        array_walk($defaultTable, function (&$value) {
            $value = 'default';
        });

        $zoneTable = $zoneATable + $zoneBTable + $mountainousTable + $alaskaTable + $hawaiiTable + $defaultTable;

        $zoneCodeTable = array_keys($zoneTable);
        if (($key = array_search($shortPostalCode, $zoneCodeTable)) !== false) {
            return $zoneTable[$zoneCodeTable[$key]];
        }

        return null;
    }

    public function getZoneOfPostalCode($shipToPostalCode, $warehouseId = null)
    {
        try {
            // 邮编查询分区之前，先将邮编转换为大写在进行查询
            $shipToPostalCode = strtoupper($shipToPostalCode);
            $zoneTable = $this->getZoneTable($warehouseId);
            foreach ($zoneTable as $record) {
                if (!$record) {
                    continue;
                }
                $zipCodeRange = $record['zipcode'];
                $zone = $record['zone'];

                $mather = new RangeMatcher($zipCodeRange);
                $shortPostalCode3 = substr($shipToPostalCode, 0, 3);
                $shortPostalCode5 = substr($shipToPostalCode, 0, 5);

                // 判断邮编地区，前置0的情况应由前3位匹配处理 https://github.com/zipto/backend-app/issues/1760
                if (!starts_with($shipToPostalCode, '0') && ($mather->matching($shipToPostalCode) || $mather->matching($shortPostalCode5))) {
                    return $zone;
                }
                if ($mather->matching($shortPostalCode3)) {
                    return $zone;
                }
            }

            //有前置0的，如上面未匹配到则重新使用5位来匹配下
            if (starts_with($shipToPostalCode, '0')) {
                foreach ($zoneTable as $record) {
                    if (!$record) {
                        continue;
                    }
                    $zipCodeRange = $record['zipcode'];
                    $zone = $record['zone'];

                    $mather = new RangeMatcher($zipCodeRange);
                    $shortPostalCode5 = substr($shipToPostalCode, 0, 5);
                    if ($mather->matching($shortPostalCode5)) {
                        return $zone;
                    }
                }
            }

            return null;
        } catch (\Exception $e) {
            throw new LogicException(Helper::trans('shipping-channel.get-zone-of-postal-code.cant-find-zone'));
        }
    }

    public function getZoneOfCountryCode($queryCountryCode, $warehouseId = null)
    {
        $zoneTable = $this->getZoneTable($warehouseId);

        foreach ($zoneTable as $record) {
            $countryCode = $record['countrycode'];
            $zone = $record['zone'];

            if ($countryCode == $queryCountryCode) {
                return $zone;
            }
        }

        return null;
    }

    public function getRemoteExtraZoneTable()
    {
        $zoneTableName = $this->getRemoteExtraZoneTableName();
        $key = $this->getAttribute('key');
        $warehouseId = null;
        return ChannelsRemoteExtraTable::getData($key, $warehouseId, $zoneTableName);
    }

    /**
     * 获取偏远地区邮编表文件名
     * @return mixed
     */
    public function getRemoteExtraZoneTableName()
    {
        return $this->getAttribute('remote_extra_table');
    }

    /**
     * read channel zone table
     */
    public function getZoneTable($warehouseId = null)
    {
        // 无分区表
        if (!isset($this->attributes['zone_table'])) {
            return null;
        }

        // 分区表数组
        if (is_array($this->attributes['zone_table'])) {
            return $this->attributes['zone_table'];
        }

        // 开始从数据库拿取分区表文件
        $key = $this->getAttribute('key');
        // 分仓文件
        if ($this->getAttribute('use_warehouse_zone', 'false') != 'true') {
            $warehouseId = null;
        } else {
            // 有分仓但没有指定仓库ID 默认用1号仓库
            $warehouseId = $warehouseId ?: 1;
        }

        // 优先拿取缓存数据
        /** @phpstan-ignore-next-line */
        $zoneTable = ChannelsZoneTable::getData($key, $warehouseId, $this->attributes['zone_table'] ?? null);
        if (!$zoneTable) {
            return [];
        }
        return $zoneTable;
    }

    /**
     * find witch price table data will be use
     *
     * if use save it's custom price table using it
     * other wist using pre config price table
     * @return array|null
     */
    public function getPriceTable(ShippingOrderInterface|null $order = null, $tableType = 'price_table')
    {
        if (isset($this->attributes[$tableType])) {
            if (is_array($this->attributes[$tableType])) {
                //价格表数组
                return $this->attributes[$tableType];
            } else {
                // 从数据库 or 缓存拿取价格表
                $key = $this->getAttribute('key');
                $warehouseId = null;
                $priceTable = ChannelsPriceTable::getData($key, $warehouseId, $this->attributes['price_table'] ?? null);
                return $priceTable;
            }
        } else {
            return null;
        }
    }


    /**
     * get api instance
     *
     * @param $order \App\ShippingOrderInterface
     * @return \App\Services\Internal\Logistics\Carrier
     */
    public function getApiClassInstance(ShippingOrderInterface $order)
    {
        $apiName = $this->getAttribute('api');
        $apiParams = $this->getApiParams();
        $switch = isset($apiParams['switch']) ? $apiParams['switch'] : [];

        foreach ($switch as $every) {
            // 指定订单类，是否支持渠道接口配置根据用户ID切换
            $inClass = in_array(get_class($order), $every['class']);
            // 订单归属用户如果在切换渠道之内
            $inUsers = in_array($order->user_id, $every['users']);  /** @phpstan-ignore-line */
            $forAllUsers = $every['users'][0] == '*';

            if ($inClass && ($forAllUsers || $inUsers)) {
                // 类名与用户ID符合要求，第一个满足的API提取规则直接返回
                if ($every['rule'] == 'absolute') {
                    $apiName = $every['api'];
                    break;
                } elseif ($every['rule'] == 'random') {
                    if (!is_array($every['api'])) {
                        $every['api'] = [$every['api']];
                    }
                    $apiName = $every['api'][rand(0, count($every['api']) - 1)];
                    break;
                } elseif ($every['rule'] == 'percent') {
                    $apis = [];
                    foreach ($every['api'] as $percent => $name) {
                        for ($i = 0; $i < $percent; $i++) {
                            $apis[] = $name;
                        }
                    }
                    shuffle($apis);
                    $apiName = $apis[rand(0, count($apis) - 1)];
                    break;
                }
            }
        }

        $apiClass = config('shipping.api.' . $apiName)['class'];
        $api = new $apiClass($this, $order, $apiParams);

        return $api;
    }

    public function getMaxInWeightAndVolumeWeight($weight, $length, $width, $height, $isReturnOrder = false)
    {
        $volumeWeight = Helper::getVolumeWeight($length * $width * $height, $this->getVolWeightParameter($isReturnOrder));
        return max($weight, $volumeWeight);
    }

    public function getVolumeWeight($length, $width, $height)
    {
        $volume = $length * $width * $height;
        $volumeWeightParameter = $this->getVolWeightParameter();

        if (is_null($volumeWeightParameter)) {
            return null;
        }

        return round($volume / $volumeWeightParameter, 2) * 1000;
    }

    /**
     * 获取体积参数
     * 默认 获取文件数据，子类可根据具体渠道需求重写
     * vol_weight_parameter
     * @param bool $isReturnOrder 是否退件
     */
    public function getVolWeightParameter($isReturnOrder = false)
    {
        return $this->getAttribute('vol_weight_parameter') ?? null;
    }

    public function weightConvert($weight, $unit = 'g')
    {
        return $this->setFromWeightAndUnit($weight, $unit)->getWeightInUnit('g');
    }

    public function labelImageParams()
    {
        return $this->labelParamsToString('label_image_params') . 'resize,w_1200,limit_0/crop,w_1200,h_1800';
    }

    public function labelWaterMarkQueryParams()
    {
        return $this->labelParamsToString('label_watermark_params');
    }

    public function labelParamsToString($key)
    {

        $config = $this->getAttribute($key);

        if (is_null($config)) {
            return null;
        }
        $res = '';

        foreach ($config as $k => $v) {
            if ($k == 'rotate') {
                $res .= $k . ',' . $v . '/';
            } else {
                $res .= ',' . $k . '_' . $v;
            }
        }

        return $res;
    }

    public function getTrackUrl($trackingNo)
    {
        $trackingUrl = $this->tracking_url;

        if ($trackingUrl) {
            return $trackingUrl . $trackingNo;
        }

        return null;
    }

    /**
     * @param $trackingNo
     * @return string|null
     * 获取跟踪链接
     */
    public function getTrackingUrl($trackingNo)
    {
        $trackingUrl = $this->tracking_url;

        if ($trackingUrl) {
            return $trackingUrl . $trackingNo;
        }

        return null;
    }

    // 转同类渠道小包
    public function transform2NormalPackage()
    {
        $packages = [
            'DHL_EC_EXP_PLUS' => 'DHL_EC_EXP',
            'ZIPTO_PS' => 'ZIPTO_LTWT',
            'ZIPTO_EXP_PLUS' => 'ZIPTO_EXP',
        ];

        if (in_array($this->getAttribute('key'), array_keys($packages))) {
            return $packages[$this->getAttribute('key')];
        }

        return null;
    }

    // 转同类渠道大包
    public function transform2PlusPackage()
    {
        $packages = [
            'DHL_EC_EXP' => 'DHL_EC_EXP_PLUS',
            'ZIPTO_LTWT' => 'ZIPTO_PS',
            'ZIPTO_EXP' => 'ZIPTO_EXP_PLUS',
        ];

        if (in_array($this->getAttribute('key'), array_keys($packages))) {
            return $packages[$this->getAttribute('key')];
        }

        return null;
    }

    /**
     * 是否可以转换渠道
     * 默认 否，子类可根据具体渠道需求重写
     * @return bool
     */
    public function canTransformPackage(): bool
    {
        // 去掉渠道显性判断 DHL_EC_EXP 1. 是否可以转换渠道
        // 去掉渠道显性判断 DHL_EC_EXP_PLUS 1. 是否可以转换渠道
        // 去掉渠道显性判断 ZIPTO_LTWT 1. 是否可以转换渠道
        // 去掉渠道显性判断 ZIPTO_EXP 2. 是否可以转换渠道
        // 去掉渠道显性判断 ZIPTO_EXP_PLUS 1. 是否可以转换渠道
        return $this->attributes['can_transform_package'];
    }

    public static function packageChannelKeys()
    {
        return [
            'DHL_EC_EXP',
            'DHL_EC_EXP_PLUS',
            'ZIPTO_LTWT',
            'ZIPTO_PS',
            'ZIPTO_EXP',
            'ZIPTO_EXP_PLUS'
        ];
    }

    public static function channelsByKeys($keys, $userId, $warehouseId)
    {
        return collect($keys)->map(function ($key) use ($userId, $warehouseId) {
            return static::get($key, $userId, $warehouseId);
        });
    }


    /**
     * @return array|mixed|null
     */
    public function getBusySeasonPrice()
    {
        return $this->getAttribute('busy_season_price') ?? null;
    }

    /**
     * 旺季附加费收费时间段
     */
    public function getBusySeasonTimeSlot()
    {
        return $this->getAttribute('busy_season_time_slot');
    }

    /**
     * 是否收取住宅地址旺季附加费
     * @deprecated 未查到有调用 未有对应渠道配置
     */
    public function supportResidentialExtraPrice()
    {
        return false;
    }

    /**
     * 住宅地址旺季附加费收费时间段
     */
    public function getResidentialExtraTime()
    {
        return $this->getAttribute('residential_extra_time') ?? null;
    }

    /**
     * 获取住宅地址旺季附加费收费金额
     * 默认不支持，其他渠道如果支持需要重写该方法进行支持
     * residential_extra_price
     * @return mixed
     * @throws LogicException
     */
    public function getResidentialExtraPrice()
    {
        throw new LogicException(Helper::trans('shipping-channel.get-residential-extra-price.not-supported', ['key' => $this->getAttribute('key')]));
    }

    public function getSigconPrice()
    {
        return $this->getAttribute('sigcon_price') ?? null;
    }

    public function isPlusPackage()
    {
        $key = $this->getAttribute('key');
        return ends_with($key, ['PLUS', '+']) || $key == 'ZIPTO_PS';
    }

    /**
     * @return bool
     * 是否是DHL渠道
     * 由 DHL 渠道子类重写
     */
    public function isDHL(): bool
    {
        return $this->attributes['is_dhl'];
    }

    /**
     * @param $weight
     * @param $length
     * @param $width
     * @param $height
     * @return array
     */
    public function available($weight, $length, $width, $height)
    {
        $errors = [];

        // 长度从默认单位转换为渠道单位
        $length = $length ?? 0;
        $width = $width ?? 0;
        $height = $height ?? 0;

        // 重量从默认单位转换为渠道单位
        $weightResult = $this->weightAvailable($this->weightConvert($weight));
        if (isset($weightResult['error'])) {
            $errors[] = $weightResult['error'];
        }

        // 长度验证
        $lengthResult = $this->lengthAvailable($length);
        if (isset($lengthResult['error'])) {
            $errors[] = $lengthResult['error'];
        }

        // 宽度验证
        $widthResult = $this->widthAvailable($width);
        if (isset($widthResult['error'])) {
            $errors[] = $widthResult['error'];
        }

        // 高度验证
        $heightResult = $this->heightAvailable($height);
        if (isset($heightResult['error'])) {
            $errors[] = $heightResult['error'];
        }

        // 最长边、第二长边、第三长边验证
        for ($i = 0; $i < 3; $i++) {
            $side = $this->longestSideAvailable($length, $width, $height, $i);
            if (isset($side['error'])) {
                $errors[] = $side['error'];
            }
        }

        // 尺寸验证
        $dimensionResult = $this->dimensionAvailable($length, $width, $height);
        if (isset($dimensionResult['error'])) {
            $errors[] = $dimensionResult['error'];
        }

        // 体积验证
        $volumeResult = $this->volumeAvailable($length, $width, $height);
        if (isset($volumeResult['error'])) {
            $errors[] = $volumeResult['error'];
        }

        return $errors;
    }

    public function weightAvailable($weight)
    {
        return $this->availableFinder($weight, 'weight_limit', 'g');
    }

    public function widthAvailable($width)
    {
        return $this->availableFinder($width, 'width_limit', 'cm');
    }

    public function lengthAvailable($length)
    {
        return $this->availableFinder($length, 'length_limit', 'cm');
    }

    public function heightAvailable($height)
    {
        return $this->availableFinder($height, 'height_limit', 'cm');
    }

    public function longestSideAvailable($length, $width, $height, $position = 0)
    {
        $sides = [$length, $width, $height];
        rsort($sides);
        list($length, $width, $height) = $sides;

        if ($position === 0) {
            // 最长边
            return $this->availableFinder($length, 'longest_side', 'cm');
        } elseif ($position === 1) {
            // 第二长边
            return $this->availableFinder($width, 'second_long_side', 'cm');
        } elseif ($position === 2) {
            // 第三长边
            return $this->availableFinder($height, 'third_long_side', 'cm');
        }

        throw new LogicException(Helper::trans('shipping-channel.longest-side-available.cant-find-position', ['position' => $position]));
    }

    public function volumeAvailable($length, $width, $height)
    {
        $volumeEquation = $this->getVolumeEquation();
        $volumeLimit = $this->getVolumeLimit();
        /** @var string|null $volumeLimit */
        if (is_null($volumeLimit)) {
            return $this->matchSuccess();
        }

        $m = new EvalMath();
        $equation = 'f(L,W,H) = ' . $volumeEquation;

        $equation = str_replace('L', 'x', $equation);
        $equation = str_replace('W', 'y', $equation);
        $equation = str_replace('H', 'z', $equation);

        $m->evaluate($equation);
        $result = $m->evaluate("f({$length}, {$width}, {$height})");

        if ($this->matchRange($result, $volumeLimit)) {
            return $this->matchSuccess();
        } else {
            return $this->matchError($result, $volumeEquation . $volumeLimit, 'volume_limit');
        }
    }

    public function dimensionAvailable($length, $width, $height)
    {
        $dimensionEquation = $this->getDimensionEquation();
        $dimensionLimit = $this->getDimensionLimit();

        if (is_null($dimensionEquation) || is_null($dimensionLimit)) {
            return $this->matchSuccess();
        }

        $m = new EvalMath();
        $equation = 'f(L,W,H) = ' . $dimensionEquation;

        $equation = str_replace('L', 'x', $equation);
        $equation = str_replace('W', 'y', $equation);
        $equation = str_replace('H', 'z', $equation);

        $m->evaluate($equation);
        $result = $m->evaluate("f({$length}, {$width}, {$height})");

        if ($this->matchRange($result, $dimensionLimit)) {
            return $this->matchSuccess();
        } else {
            return $this->matchError($result, $dimensionEquation . $dimensionLimit, 'dimension_limit');
        }
    }

    protected function matchRange($tester, $range)
    {
        $mather = new RangeMatcher($range);

        return $mather->matching($tester);
    }

    protected function availableFinder($tester, $attribute, $unit = null)
    {
        $limit = $this->getAttribute($attribute);
        if (is_null($limit)) {
            return $this->matchSuccess();
        }

        if ($this->matchRange($tester, $limit)) {
            return $this->matchSuccess();
        } else {
            return $this->matchError($tester, $limit, $attribute, $unit);
        }
    }

    protected function matchError($tester, $limit, $attribute, $unit = null)
    {
        return [
            'state' => 'ERROR',
            'error' => [
                'tester' => $tester . $unit,
                'limit' => $limit . $unit,
                'attribute' => $this->attributeHuman($attribute),
            ]
        ];
    }

    protected function attributeHuman($attribute)
    {
        // @codingStandardsIgnoreStart
        switch ($attribute) {
            case 'weight_limit':
                return Helper::trans('shipping-channel.attribute-human.weight-limit');
            case 'volume_limit':
                return Helper::trans('shipping-channel.attribute-human.volume-limit');
            case 'longest_side':
                return Helper::trans('shipping-channel.attribute-human.longest-side');
            case 'second_long_side':
                return Helper::trans('shipping-channel.attribute-human.second-long-side');
            case 'third_long_side':
                return Helper::trans('shipping-channel.attribute-human.third-long-side');
            case 'length_limit':
                return Helper::trans('shipping-channel.attribute-human.length-limit');
            case 'width_limit':
                return Helper::trans('shipping-channel.attribute-human.width-limit');
            case 'height_limit':
                return Helper::trans('shipping-channel.attribute-human.height-limit');
            case 'dimension_limit':
                return Helper::trans('shipping-channel.attribute-human.dimension-limit');
            default:
                return $attribute;
        }
        // @codingStandardsIgnoreEnd
    }

    protected function matchSuccess()
    {
        return [
            'state' => 'SUCCESS'
        ];
    }

    public function validateMeta($shippingChannelMeta)
    {
        $apiParams = $this->getApiParams();

        if (!isset($apiParams['requiredMeta'])) {
            return true;
        }

        if (!is_array($apiParams['requiredMeta'])) {
            $apiParams['requiredMeta'] = [$apiParams['requiredMeta']];
        }

        foreach ($apiParams['requiredMeta'] as $metaItem) {
            if (!isset($shippingChannelMeta[$metaItem])) {
                throw new LogicException(Helper::trans("shipping-channel.validate-meta.required-meta-item", ['metaItem' => $metaItem]));
            }
        }
    }

    /**
     * read csv file to array
     * @param $fileName
     * @return array
     */
    public static function readCsv($fileName)
    {
        $file = fopen($fileName, 'r');
        $index = 0;
        $res = [];
        $keys = [];

        while (($line = fgetcsv($file)) !== false) {
            if ($index == 0) {
                //header
                foreach ($line as $key) {
                    $keys[] = strtolower(str_replace("\xEF\xBB\xBF", '', trim($key)));
                }
            } else {
                $lineItem = [];
                foreach ($line as $index => $value) {
                    $lineItem[$keys[$index]] = $value;
                }

                $res[] = $lineItem;
            }
            $index += 1;
        }
        fclose($file);

        return $res;
    }

    /**
     * 从 key 获取 shipping channel 对象
     *
     * @param string $key 渠道标识
     * @param int|null $userId 用户 ID
     * @param int|null $warehouseId 仓库 ID
     * @param bool $noException 如果为 true，则不会抛出异常
     * @return ShippingChannel|null 返回渠道对象
     * @throws LogicException
     */
    public static function get($key, $userId = null, $warehouseId = null, $noException = false)
    {
        if (!$key) {
            if ($noException) {
                return null;
            } else {
                throw new LogicException(Helper::trans("exceptions.invalid-shipping-channel", ['key' => $key]));
            }
        }
        // 获取渠道的配置信息 从数据库获取
        // 从中心缓存渠道表数据，会直接从缓存中读取到数据
        $channelConfig = ChannelsConfig::query()->where('key', $key)->first();
        if ($channelConfig) {
            $channelConfig = $channelConfig->toArray();
        } else {
            $channelsConfig = Cache::remember('channels_config', 1, function () {
                return ChannelsConfig::query()->get();
            });
            $channelsConfig = $channelsConfig->keyBy('key')->toArray();
            if (!isset($channelsConfig[$key])) {
                if ($noException) {
                    return null;
                } else {
                    throw new LogicException(Helper::trans("exceptions.invalid-shipping-channel", ['key' => $key]));
                }
            }

            $channelConfig = $channelsConfig[$key];
        }
        $channelConfig['key'] = $key;

        // 获取面板配置
        $panelConfig = [];
        if ($userId && $warehouseId) {
            $service = app('user_panel');
            $panelConfig = $service->getVendorConfig($userId, $warehouseId, $key) ?: [];
            $panelConfig = collect($panelConfig)->filter()->all();
        }

        // 合并配置
        $finalConfig = collect($channelConfig);
        $attributes = $finalConfig->replaceRecursive($panelConfig)->toArray();

        // 记录仓库 id
        $attributes['warehouse_id'] = $warehouseId;

        // 使用工厂类创建渠道实例
        $channel = ShippingChannelFactory::create($key);
        // 将配置应用到渠道对象
        $channel->applyConfig($attributes);

        // 过滤掉未启用的参数
        $channel->filterDisabledParameters();

        return $channel;
    }

    /**
     * 从池中获取 shipping channel 对象
     *
     * @param string $key 渠道标识
     * @param int|null $userId 用户 ID
     * @param int|null $warehouseId 仓库 ID
     * @param bool $noException 如果为 true，则不会抛出异常
     * @return ShippingChannel|null 返回渠道对象
     */
    public static function getFromPool($key, $userId = null, $warehouseId = null, $noException = false)
    {
        $singletonId = $key . '|' . (string)$userId . '|' . (string)$warehouseId;
        $sPool = PoolShippingChannel::i();

        if (!$sPool->exists($singletonId)) {
            // 使用工厂类来创建渠道对象
            $channel = static::get($key, $userId, $warehouseId, $noException);
            $sPool->set($singletonId, $channel);
        }

        return $sPool->get($singletonId);
    }

    public static function all($userId = null, $warehouseId = null, $filterDisabledParameters = true)
    {
        $service = app('user_panel');
        // 获取渠道的配置信息 从数据库获取
        $rawConfig = ChannelsConfig::query()->get();
        $rawConfig = $rawConfig->keyBy('key')->toArray();
        $channels = [];

        foreach (array_keys($rawConfig) as $channelName) {
            $channelConfig = $rawConfig[$channelName];
            $channelConfig['key'] = $channelName;

            $panelConfig = [];
            if ($userId && $warehouseId) {
                $panelConfig = $service->getVendorConfig($userId, $warehouseId, $channelName);
                $panelConfig = collect($panelConfig)->filter()->all();
            }

            $finalConfig = collect($channelConfig);
            $attributes = $finalConfig->replaceRecursive($panelConfig)->toArray();

            // 记录仓库 id
            $attributes['warehouse_id'] = $warehouseId;

            $channel = ShippingChannelFactory::create($channelName);
            $channel->applyConfig($attributes);

            if ($filterDisabledParameters) {
                // 过滤掉未启用的参数
                $channel->filterDisabledParameters();
            }

            $channels[] = $channel;
        }
        return collect($channels);
    }

    /**
     * 检测订单的产品与包材重量是否符合渠道限制
     * @return string|LogicException
     */
    public function verifyOrderShippingLimits($order)
    {

        $packingMaterialsConfig = config('packing_materials');

        // 仅一件代发订单进行检测
        if ($order->order_type != null && !in_array($order->order_type, $packingMaterialsConfig['order_type'])) {
            return 'skipped';
        }

        $warehouse = Warehouse::query()->find($order->getWarehouseId());

        $weight = ShippingOrder::itemsSumWeightWithPackage($order->items, $order->package_type, $warehouse);

        $dimensions = ShippingOrder::getDimensions($order);
        $length = $dimensions['length'];
        $width = $dimensions['width'];
        $height = $dimensions['height'];

        $weight = $this->getMaxInWeightAndVolumeWeight($weight, $length, $width, $height);

        $errors = $this->available($weight, $length, $width, $height);

        // @codingStandardsIgnoreStart
        if (!empty($errors)) {
            // @codingStandardsIgnoreStart
            $errorMsg = "<br>**错误信息**: " . json_encode($errors, JSON_UNESCAPED_UNICODE);
            $packageType = $order->package_type;
            $packingMaterialsConfig = config('packing_materials');
            $packageMap = $packingMaterialsConfig['package_map'][$warehouse->currency] ?? [];
            $materialType = $packageMap[$packageType] ?? null;
            if ($materialType) {
                $allPackingMaterials = Cache::remember('allPackingMaterials', 60, function () {
                    return PackingMaterial::all(); // 从数据库中获取所有包材
                });
                $packingMaterial = $allPackingMaterials
                    ->where('currency', $warehouse->currency)
                    ->where('type', $materialType)
                    ->sortBy('weight')
                    ->first();
                if ($packingMaterial) {
                    $errorMsg .= "<br>**包材**：" . $packingMaterial->chinese_name . "<br>**包材重量**: " . $packingMaterial->weight;
                } else {
                    $errorMsg .= "<br>**包材**：无";
                }
            } else {
                $errorMsg .= "<br>**包材**：无";
            }
            $errorMsg .= "<br>**渠道**: " . $order->shipping_channel_key;
            $errorMsg .= "<br>**客户ID**: {$order->user_id}<br>**仓库**: {$warehouse->code}<br>**产品列表**:";
            // @codingStandardsIgnoreEnd

            $commodities = array_map(function ($item) {
                return [
                    'count' => $item['count'],
                    'id' => $item['commodity']['id'],
                    'SKU' => $item['commodity']['SKU'],
                    'barCode' => $item['commodity']['barCode'],
                    'weight' => $item['commodity']['weight'],
                    'length' => $item['commodity']['length'],
                    'width' => $item['commodity']['width'],
                    'height' => $item['commodity']['height'],
                ];
            }, $order->items->toArray());

            $errorMsg .= json_encode($commodities);
            \App\Helper::writeLog('outbound-order-shipping-channel-verify-erros', $errorMsg);
            // 观察一周无异常，关闭飞书推送，仅保留日志
            // Feishu::sendNotifyText('一件代发订单保存失败，产品与包材的尺寸重量超过渠道限制。' . $errorMsg);
            throw new LogicException(Helper::trans('shipping-channel.verify-order-shipping-limits.over-limit'));
        }
        // @codingStandardsIgnoreEnd

        return 'passed';
    }

    /**
     * 验证第三方账号
     * 默认通过，子类可根据具体渠道需求重写
     * @return true|null
     */
    public function validateThirdPartyAccount(OutboundOrder $order): bool|null
    {
        return null;
    }

    /**
     * 是否允许修改地址
     * 默认允许，子类可根据具体渠道需求重写
     * @return bool
     */
    public function canChangeAddress(OutboundOrder $order): bool
    {
        return true;
    }

    /**
     * 是否自动获取 label
     * 默认否，子类可根据具体渠道需求重写
     * @return bool
     */
    public function isAutoGetLabel(): bool
    {
        return $this->attributes['is_auto_get_label'];
    }

    /**
     * 获取 label image 时是否裁剪图片
     * 默认否，子类可根据具体渠道需求重写
     * @return bool
     */
    public function isResizeWhenGetLabelImage(): bool
    {
        return $this->attributes['is_resize_when_get_label_image'];
    }

    /**
     * 获取物流查询公司
     * 默认 null，子类可根据具体渠道需求重写
     * @return string|null
     */
    public function getTrackingQueryCompany(): ?string
    {
        return $this->attributes['tracking_query_company'] ?? null;
    }

    /**
     * 是否为 api 设置 bill thrid party 信息
     * 默认 否，子类可根据具体渠道需求重写
     * @return bool
     */
    public function isSetBillThirdPartyInApi(): bool
    {
        return $this->attributes['is_set_bill_third_party_in_api'];
    }

    /**
     * 是否支持退件
     * 默认 否，子类可根据具体渠道需求重写
     * @return bool
     */
    public function isSupportReturnOrder(): bool
    {
        return $this->attributes['is_support_return_order'];
    }

    /**
     * 费用项目是否为空
     * 默认 否，子类可根据具体渠道需求重写
     * @return bool
     */
    public function isChargeEmpty(OutboundOrder $order): bool
    {
        return false;
    }

    /**
     * 是否允许执行扣费
     * 默认 是，子类可根据具体渠道需求重写
     * @return bool
     */
    public function canExecCharge(OutboundOrder $order): bool
    {
        return true;
    }

    /**
     * 是否用户自定义渠道
     * 默认 否，子类可根据具体渠道需求重写
     * @return bool
     */
    public function isUserDefined(): bool
    {
        return $this->attributes['is_user_defined'];
    }

    /**
     * 是否可以手动修改订单
     * 默认 否，子类可根据具体渠道需求重写
     * @return bool
     */
    public function canEditOrderManually(): bool
    {
        return $this->attributes['can_edit_order_manually'];
    }

    /**
     * 是否可以和其他渠道一起分拣
     * 默认 可以，子类可根据具体渠道需求重写
     * @return bool
     */
    public function canSortWithOtherChannel(): bool
    {
        return $this->attributes['can_sort_with_other_channel'];
    }

    /**
     * 是否 osm 渠道
     * 默认 否，子类可根据具体渠道需求重写
     * @return bool
     */
    public function isOsmChannel(): bool
    {
        return $this->attributes['is_osm_channel'];
    }

    /**
     * 是否需要合规
     * 默认 否，子类可根据具体渠道需求重写
     * @return bool
     */
    public function needCompliance(): bool
    {
        return $this->attributes['need_compliance'];
    }

    /**
     * 是否单独计算燃油附加费
     * 默认 否，子类可根据具体渠道需求重写
     * @return bool
     */
    public function calcFuelSurchargeSeparate(): bool
    {
        return $this->attributes['calc_fuel_surcharge_separate'];
    }

    /**
     * 计算扫描「实际」重量
     * 默认返回原始重量，子类可根据具体渠道需求重写
     * @return mixed
     */
    public function calcActualWeight(OutboundOrder $order, $actualWeight): mixed
    {
        return $actualWeight;
    }

    /**
     * 是否可以退回草稿
     * 默认 是，子类可根据具体渠道需求重写
     * @return bool
     */
    public function canCancelConfirm(): bool
    {
        return $this->attributes['can_cancel_confirm'];
    }

    /**
     * 是否是国际渠道
     * international_channel
     * 默认 否，子类可根据具体渠道需求重写
     * @return bool
     */
    public function isInternationalChannel(): bool
    {
        return $this->attributes['international_channel'];
    }

    /**
     * 是否是国内渠道
     * 默认 否，子类可根据具体渠道需求重写
     * @return bool
     */
    public function isDomesticChannel(): bool
    {
        return $this->attributes['domestic_channel'];
    }

    /**
     * @return array
     * 获取渠道 API 参数
     * api_params
     */
    public function getApiParams(): array
    {
        return $this->getAttribute('api_params') ?? [];
    }

    /**
     * @return bool
     * 是否使用仓库分区
     * use_warehouse_zone
     * 默认 否，子类可根据具体渠道需求重写
     */
    public function isUseWarehouseZone(): bool
    {
        return $this->getAttribute('use_warehouse_zone') ?? false;
    }

    /**
     * @return bool
     * 是否价格表每个区间的价格都是单价，需要乘以克数
     * 默认 否，子类可根据具体渠道需求重写
     * use_price_unit
     */
    public function isUsePriceUnit(): bool
    {
        return $this->attributes['use_price_unit'];
    }

    /**
     * 获取渠道的长度限制
     * length_limit
     */
    public function getLengthLimit()
    {
        return $this->getAttribute('length_limit') ?? null;
    }

    /**
     * 获取渠道的宽限制
     * width_limit
     */
    public function getWidthLimit()
    {
        return $this->getAttribute('width_limit') ?? null;
    }

    /**
     * 获取渠道的高限制
     * height_limit
     */
    public function getHeightLimit()
    {
        return $this->getAttribute('height_limit') ?? null;
    }

    /**
     * 获取渠道的尺寸方程
     * dimension_equation
     */
    public function getDimensionEquation()
    {
        return $this->getAttribute('dimension_equation') ?? null;
    }

    /**
     * 获取渠道的尺寸限制
     * dimension_limit
     */
    public function getDimensionLimit()
    {
        return $this->getAttribute('dimension_limit') ?? null;
    }

    /**
     * 获取渠道的尺寸限制单位
     * dimension_limit_unit
     */
    public function getDimensionLimitUnit(): string
    {
        return 'cm';
    }

    /**
     * 获取渠道的价格重量单位
     * price_table_weight_unit
     */
    public function getPriceTableWeightUnit(): string
    {
        return $this->getAttribute('price_table_weight_unit') ?? 'g';
    }

    /**
     * 获取渠道的重量限制
     * weight_limit
     */
    public function getWeightLimit()
    {
        return $this->getAttribute('weight_limit') ?? null;
    }

    /**
     * 获取渠道的重量限制单位
     * weight_limit_unit
     */
    public function getWeightLimitUnit(): string
    {
        return 'g';
    }

    /**
     * 获取三边第一边数据
     */
    public function getLongestSide()
    {
        return $this->getAttribute('longest_side') ?? null;
    }

    /**
     * 获取三边第二边数据
     * second_long_side
     */
    public function getSecondLongSide()
    {
        return $this->getAttribute('second_long_side') ?? null;
    }

    /**
     * 获取三边第三边数据
     * third_long_side
     */
    public function getThirdLongSide()
    {
        return $this->getAttribute('third_long_side') ?? null;
    }

    /**
     * 偏远地区附加费类型
     * 默认 null，子类可根据具体渠道需求重写
     * remote_extra_price_type
     */
    public function getRemoteExtraPriceType(): ?string
    {
        return $this->attributes['remote_extra_price_type'] ?? null;
    }

    /**
     * 获取水印标签参数
     */
    public function getLabelWatermarkParams()
    {
        return $this->attributes['label_watermark_params'] ?? null;
    }

    /**
     * 获取标签图片参数
     */
    public function getLabelImageParams()
    {
        return $this->attributes['label_image_params'] ?? null;
    }

    /**
     * 是否支持出库
     * 默认 否，子类可根据具体渠道需求重写
     * outbound_channel
     */
    public function isOutboundChannel(): bool
    {
        return $this->getAttribute('outbound_channel') ?? false;
    }

    /**
     * 是否支持退件
     * 默认 否，子类可根据具体渠道需求重写
     * return_channel
     */
    public function isReturnChannel(): bool
    {
        return $this->getAttribute('return_channel') ?? false;
    }

    /**
     * @return bool
     * 是否存在不发货地区配置
     * has_block_area
     * 默认 否，子类可根据具体渠道需求重写
     */
    public function hasBlockArea(): bool
    {
        return $this->getAttribute('has_block_area') ?? false;
    }

    /**
     * @return string
     * 获取不发货地区表
     * 默认 default，子类可根据具体渠道需求重写
     * block_area_table
     */
    public function getBlockAreaTable(): string
    {
        return $this->attributes['block_area_table'];
    }

    /**
     * 获取偏远分区筛选条件
     * remote_filter_method
     * 默认 single，子类可根据具体渠道需求重写
     */
    public function getRemoteFilterMethod(): string
    {
        return $this->attributes['remote_filter_method'];
    }

    /**
     * @return bool
     * 是否被禁用
     * 默认 否，子类可根据具体渠道需求重写
     */
    public function isDisabled(): bool
    {
        return $this->getAttribute('disabled') ?? false;
    }

    /**
     * 获取体积公式
     * 默认 L*W*H，子类可根据具体渠道需求重写
     * volume_equation
     */
    public function getVolumeEquation(): string
    {
        return $this->attributes['volume_equation'];
    }

    /**
     * 获取体积限制
     * 默认 null，子类可根据具体渠道需求重写
     */
    public function getVolumeLimit(): ?string
    {
        return $this->attributes['volume_limit'] ?? null;
    }

    /**
     * 获取燃油费率
     */
    public function getFuleRate()
    {
        return $this->getAttribute('fule_rate') ?? null;
    }

    /**
     * ZipToHdLtlChannel特有 获取保底最低价 - 价格表每个区间计算出的价格小于最低价，则使用最低价
     * 默认 []，子类可根据具体渠道需求重写
     */
    public function getLowestPrice()
    {
        return $this->getAttribute('lowest_price') ?? null;
    }

    /**
     * ZipToHdLtlChannel特有 包材费固定
     * 默认 null，子类可根据具体渠道需求重写
     */
    public function getChargePacking()
    {
        return $this->getAttribute('charge_packing') ?? null;
    }

    /**
     * ZipToHdLtlChannel特有 // 服务费
     * 默认 []，子类可根据具体渠道需求重写
     * charge_service
     */
    public function getChargeService()
    {
        return $this->getAttribute('charge_service') ?? null;
    }

    /**
     * 获取 price 仅 USPS_PM_FR_LB 支持
     */
    public function getPrice()
    {
        return $this->getAttribute('price') ?? null;
    }

    /**
     * 获取偏远附加费
     * remote_extra_price
     */
    public function getRemoteExtraPriceValue()
    {
        return $this->getAttribute('remote_extra_price') ?? null;
    }

    /**
     * //特定发件或收件省/州附加运费 ZIPTO_HD_LTL
     * province_extra_price
     */
    public function getProvinceExtraPriceValue()
    {
        return $this->getAttribute('province_extra_price') ?? null;
    }

    public function getEnabledParameters()
    {
        return $this->getAttribute('enabled_parameters') ?? [];
    }

    /**
     * 过滤掉未启用的参数
     * @return void
     */
    private function filterDisabledParameters()
    {
        // 只保留「通用参数」和「已启用参数」
        $this->attributes = array_intersect_key($this->attributes, array_flip(array_merge(
            ShippingChannel::COMMON_PARAMETERS,
            $this->attributes['enabled_parameters']
        )));
    }

    /**
     * 将区域表的数据以原始格式返回
     * @return string|array
     */
    public function getZoneTableJson()
    {
        // 无分区表 或 分区表是数组
        if (!isset($this->attributes['zone_table']) || is_array($this->attributes['zone_table'])) {
            return [];
        }

        $key = $this->getAttribute('key');
        $warehouseId = null;
        // 分仓文件
        if ($this->getAttribute('use_warehouse_zone', 'false') == 'true') {
            // 有分仓但没有指定仓库ID 默认用1号仓库
            $warehouseId = $this->getAttribute('warehouse_id') ?? 1;
        }

        // 如果是从文件来获取分区表的话，这里直接从文件拿取数据
        if (ChannelsZoneTable::$isUserPanelGetDataForFile) {
            $zoneTableName = $this->attributes['zone_table'] . $warehouseId;
            $zoneTableFilePath = config_path() . '/shipping/zone_tables/' . $zoneTableName . '.csv';

            if (!file_exists($zoneTableFilePath)) {
                return [];
            }
            return file_get_contents($zoneTableFilePath);
        }
        // 否则的话，从缓存以及数据库拿取数据
        /** @phpstan-ignore-next-line */
        $zoneTable = ChannelsZoneTable::getData($key, $warehouseId, $this->attributes['zone_table'] ?? null);

        if (!$zoneTable) {
            return [];
        }
        // 拼接一下数据，按照之前的数据格式返回
        $strTitle = '';
        $str = '';
        foreach ($zoneTable as $row) {
            if (strlen($strTitle) == 0) {
                foreach ($row as $key => $value) {
                    $strTitle .= $key . ',';
                }
                $strTitle = rtrim($strTitle, ',');
            }
            $str .= implode(',', $row) . PHP_EOL;
        }
        // 按照之前的数据格式返回。
        return $strTitle . PHP_EOL . $str;
    }

    /**
     * 将价格表的数据以原始格式返回
     * @return string|array
     */
    public function getPriceTableJson()
    {
        // 从数据库or缓存拿取价格表
        $key = $this->getAttribute('key');
        $warehouseId = null;
        // 根据配置，选择用户面板是从文件获取数据还是从缓存和数据库获取数据
        if (ChannelsPriceTable::$isUserPanelGetDataForFile) {
            $priceTableFilePath = config_path() . '/shipping/price_tables/' . $this->price_table . '.csv';
            if (!file_exists($priceTableFilePath)) {
                return [];
            }
            return file_get_contents($priceTableFilePath);
        }
        $priceTable = ChannelsPriceTable::getData($key, $warehouseId, $this->attributes['price_table'] ?? null);
        if (!$priceTable) {
            return [];
        }

        $strTitle = '';
        $str = '';
        foreach ($priceTable as $row) {
            if (strlen($strTitle) == 0) {
                foreach ($row as $key => $value) {
                    $strTitle .= $key . ',';
                }
                $strTitle = rtrim($strTitle, ',');
            }
            $str .= implode(',', $row) . PHP_EOL;
        }
        // 按照之前的数据格式返回。
        return $strTitle . PHP_EOL . $str;
    }


    /**
     * 获取退件价格表
     * @return string|array
     */
    public function getReturnOrderPriceTableJson()
    {
        return '';
    }

    /**
     * 将偏远地区表的数据以原始格式返回
     * @return string|array
     */
    public function getRemoteExtraZoneTableJson()
    {
        // 从数据库or缓存拿取价格表
        $key = $this->getAttribute('key');
        $warehouseId = null;
        $zoneTableName = $this->getRemoteExtraZoneTableName();

        // 根据配置，选择用户面板是从文件获取数据还是从缓存和数据库获取数据
        if (ChannelsRemoteExtraTable::$isUserPanelGetDataForFile) {
            $zoneTableFilePath = config_path() . '/shipping/zone_tables/remote_extra/' . $zoneTableName . '.csv';
            if (!file_exists($zoneTableFilePath)) {
                return [];
            }

            return file_get_contents($zoneTableFilePath);
        }
        $zoneTableFilePath = $this->getRemoteExtraZoneTable();
        if (!$zoneTableFilePath) {
            return [];
        }

        $strTitle = '';
        $str = '';
        foreach ($zoneTableFilePath as $row) {
            if (strlen($strTitle) == 0) {
                foreach ($row as $key => $value) {
                    $strTitle .= $key . ',';
                }
                $strTitle = rtrim($strTitle, ',');
            }
            $str .= implode(',', $row) . PHP_EOL;
        }
        // 按照之前的数据格式返回。
        return $strTitle . PHP_EOL . $str;
    }

    /**
     * 将不发货地区表的数据以原始格式返回
     * @return string|array
     */
    public function getBlockAreaTableJson()
    {
        if (!$this->hasBlockArea()) {
            return [];
        }
        $blocKey = $this->getAttribute('block_area_table');
        // 如果用户面板从文件获取数据的话，直接返回
        if (ChannelsBlockArea::$isUserPanelGetDataForFile) {
            return config('shipping.block_area')[$blocKey] ?? [];
        }
        $data = ChannelsBlockArea::query()
            ->where('key', $blocKey)
            ->first();
        return $data->block_area ?? [];
    }

    /**
     * 将附加参数的数据以 Array 格式返回
     * @return array
     */
    public function getExtraParamsJson()
    {
        return $this->getAttribute('extra_params') ?? [];
    }

    /**
     * 将超长、超重、超大附加费的数据以 Array 格式返回
     * @return array
     */
    public function getOverExtraPriceJson()
    {
        return $this->getAttribute('over_extra_price_and_rules') ?? [
            'over_long_rule'    => [],
            'over_long_price'   => [],
            'over_weight_rule'  => [],
            'over_weight_price' => [],
            'over_large_rule'   => [],
            'over_large_price'  => [],
        ];
    }

    /**
     * 获取 Array 格式的数据
     * @return array
     */
    public function getDataJson()
    {
        $attributeData = [
            'name'               => $this->getAttribute('key'),
            'price'              => $this->getAttribute('price') ?? 0,
            'has_block_area'     => $this->hasBlockArea(),
            'outbound_channel'   => $this->getAttribute('outbound_channel') ?? false,
            'return_channel'     => $this->getAttribute('return_channel') ?? false,
        ];
        $defaultData = [
            'use_price_unit'               => $this->isUsePriceUnit(),
            'lowest_price'                 => $this->getLowestPrice(),
            'calc_fuel_surcharge_separate' => $this->calcFuelSurchargeSeparate(),
            'vol_weight_parameter'         => $this->getVolWeightParameter(),
            'price_table_weight_unit'      => $this->getPriceTableWeightUnit(),
            'remote_extra_price'           => $this->getRemoteExtraPriceValue(),
            'remote_extra_price_type'      => $this->getRemoteExtraPriceType(),
            'busy_season_time_slot'        => $this->getBusySeasonTimeSlot(),
            'busy_season_price'            => $this->getBusySeasonPrice(),
            'sigcon_price'                 => $this->getSigconPrice(),
            'fuel_rate'                    => $this->getFuleRate(),
            'charge_service'               => $this->getChargeService(),
            'charge_packing'               => $this->getChargePacking(),
            'province_extra_price'         => $this->getProvinceExtraPriceValue(),
            'residential_extra_time'       => $this->getResidentialExtraTime(),
            'zone_table'                   => $this->getZoneTableJson(),
            'price_table'                  => $this->getPriceTableJson(),
            'return_order_price_table'     => $this->getReturnOrderPriceTableJson(),
            'remote_extra_table'           => $this->getRemoteExtraZoneTableJson(),
            'default_block_area'           => $this->getBlockAreaTableJson(),
        ];

        try {
            // 有些渠道此处会抛出异常
            $defaultData['residential_extra_price'] = $this->getResidentialExtraPrice();
        } catch (\Throwable $th) {
            $defaultData['residential_extra_price'] = 0;
        }
        $overPriceData = $this->getOverExtraPriceJson();
        $extraData = $this->getExtraParamsJson();

        return array_merge($attributeData, $defaultData, $overPriceData, $extraData);
    }
}
