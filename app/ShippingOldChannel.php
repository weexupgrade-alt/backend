<?php

namespace App;

use App\Exceptions\LogicException;
use App\Services\Business\Charge\ChargeItem;
use App\Services\Business\Charge\Manager\ChargeManager;
use App\Services\Business\ShippingChannels\Factories\ShippingChannelFactory;
use App\Services\Global\SingletonPool\PoolShippingChannel;
use App\Services\Internal\Logistics\Carrier;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Support\Facades\Cache;
use Webit\Util\EvalMath\EvalMath;

class ShippingOldChannel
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
    ];

    /**
     * @var string
     * 渠道名称
     */
    protected string $name;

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
     * ShippingOldChannel constructor.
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
     * @param integer $zone
     * @param float $weight
     * @return float|null
     * @throws LogicException
     */
    public function getZoneShippingPrice($zone, $weight)
    {
        if ($weight == 0) {
            return 0;
        }

        $priceTable = $this->getPriceTable() ?? [];

        foreach ($priceTable as $record) {
            $weightRange = $record['weight'];
            $mather = new RangeMatcher($weightRange);

            if ($mather->matching($weight)) {
                /** @psalm-suppress InvalidScalarArgument */
                $zone = trim(strtolower($zone));

                try {
                    $originPrice = $record['z' . $zone] ?? $record[$zone];
                } catch (\ErrorException $e) { /** @phpstan-ignore-line */
                    throw new LogicException('Cant find price of shipping zone ' . $zone);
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
        \App\Helper::deprecatedLog('ShippingOldChannel::getExtraPriceWithRemote');
        $class = get_class($order);
        $isReturnOrder = $class == ReturnOrder::class;

        $address = $isReturnOrder ? $order->shipFromAddress() : $order->shipToAddress();
        if (!$address) {
            throw new LogicException('Cant find order address...', 100);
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
        $provinceExtraPrice = $this->getAttribute('province_extra_price');

        if (!$provinceExtraPrice) {
            return $extraPrice;
        }

        //获取发发件省/州与收件省/州的地址
        $shipFromAddress = $order->shipFromAddress();
        $shipToAddress = $order->shipToAddress();

        //检查地址是否存在
        if (!$shipFromAddress || !$shipToAddress) {
            throw new LogicException('Cant find order address...', 100);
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
        /**
         * @psalm-suppress NoInterfaceProperties
         * @phpstan-ignore-next-line
         */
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
            throw new LogicException('Cant find order address...', 100);
        }

        //收件邮编
        $toPostalCode = $address->postal_code;

        //偏远地区附加费表格
        $remoteExtraTable = $this->getRemoteExtraZoneTableName();
        //偏远读附加费价格
        $remoteExtraPrice = $this->getAttribute('remote_extra_price');
        //偏远地区附加费类型，fixed 按固定，weight 按重量
        $remoteExtraPriceType = $this->getAttribute('remote_extra_price_type');

        //初始化偏远地区附加费
        $extraPrice = 0;

        //没有设置偏远地区附加费，直接返回
        if (!$remoteExtraTable || !$remoteExtraPrice) {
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
            /**
             * @psalm-suppress NoInterfaceProperties
             * @phpstan-ignore-next-line
             */
            \App\Helper::writeLog("remote_extra_price", "class:{$class},id:{$order->id},postcode:{$toPostalCode},zone:{$zone},weight:{$weight},extraPriceByWeight:{$extraPriceByWeight},min_price:{$minPrice}\n");
        } else {
            //按固定金额计算偏远附加费
            $extraPrice += $remoteExtraPrice[$zone];
        }

        return $extraPrice;
    }

    // 无后续计费逻辑的偏远地区邮编检查，返回是否为偏远地区；
    public function isRemoteZone($customPostalCode)
    {
        if ($this->getAttribute('use_remote_zone') != 'true') {
            return false;
        }

        $codeList = config('shipping.remote_area_zone');
        $remoteKey = $this->getAttribute('remote_zone_table') ?: 'default';

        if (in_array(substr($customPostalCode, 0, 5), $codeList[$remoteKey]) || in_array(substr($customPostalCode, 0, 3), $codeList[$remoteKey])) {
            return true;
        }

        return false;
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
        $isReturnOrder = $class == ReturnOrder::class;
        /** @psalm-suppress NoInterfaceProperties */
        $key = $class . "-" . ($order->getOrderId() ?: $order->id);   /** @phpstan-ignore-line */

        // 固定价格
        $res = $this->getAttribute('price', null);
        if ($res) {
            return $res;
        }

        // 退件订单，运费邮编以发件人为准
        $address = $isReturnOrder ? $order->shipFromAddress() : $order->shipToAddress();
        if (!$address) {
            throw new LogicException('Cant find order address...', 100);
        }

        $customPostalCode = $address->postal_code;
        $customCountryCode = $address->country ?? 'US';
        $warehouseId = $order->getWarehouseId() ?: null;

        // 偏远地区
        $fireRemoteZone = $this->isRemoteZone($customPostalCode);
        if ($fireRemoteZone) {
            throw new LogicException(Helper::trans('exceptions.invalid-zipcode', ['zipcode' => $customPostalCode]));
        }

        // 价格表
        $zone = $this->getShippingZone($customPostalCode, $customCountryCode, $warehouseId);

        $priceTableUnit = $this->getAttribute('price_table_weight_unit', 'oz');
        $calPriceWithoutZone = $this->getAttribute('price_without_zone', false);

        $shippingWeight = $this->shippingWeight($order, $priceTableUnit);

        // 没有找到zone且价格查询与zone无关
        if (is_null($zone) && $calPriceWithoutZone) {
            throw new LogicException('Cant find shipping zone of order...', 100);
        }

        if (is_null($zone) || $calPriceWithoutZone) {
            // 设置了价格表 没设置分区表 表明渠道是不分区计价的
            if ($this->isSetPriceTable() && (!$this->isSetZoneTable() || $calPriceWithoutZone)) {
                $shippingCharge = $this->getNoZoneShippingPrice($shippingWeight);
            } else {
                throw new LogicException('Cant find shipping zone of order', 100);
            }
        }

        $baseCharge = 0;
        $extraCharge = Carrier::getDefaultExtraPrice();
        $remoteExtraCharge = 0;

        if (!$shippingCharge) {
            $this->setAttribute('zone', $zone);

            $shippingCharge = $baseCharge = $this->getZoneShippingPrice($zone, $shippingWeight);

            if (is_null($shippingCharge)) {
                throw new LogicException('Cant calc shipping price of order', 200);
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
            throw new LogicException('Cant find warehouse of shipping code', 200);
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
        $address = get_class($order) == ReturnOrder::class ? $order->shipFromAddress() : $order->shipToAddress();
        if (!$address) {
            throw new LogicException('Cant find order address...', 100);
        }
        $customPostalCode = $address->postal_code;
        $customCountryCode = $address->country ?? 'US';
        $warehouseId = $order->getWarehouseId() ?: null;
        // 偏远地区
        $fireRemoteZone = $this->isRemoteZone($customPostalCode);
        if ($fireRemoteZone) {
            throw new LogicException(Helper::trans('exceptions.invalid-zipcode', ['zipcode' => $customPostalCode]));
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
            throw new LogicException("Unknown over long weight unit.");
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
            throw new LogicException("Unknown order weight unit.");
        }

        return $orderWeight;
    }

    public function volumeWeight(ShippingOrderInterface $order, $unit = 'lb')
    {
        $volumeWeightParameter = $this->getAttribute('vol_weight_parameter');

        if (!$volumeWeightParameter) {
            return 0;
        }

        // 默认单位为克（g）
        /** @psalm-suppress TypeDoesNotContainType */
        $volumeWeight = Helper::getVolumeWeight($order->calcVolume(), $volumeWeightParameter);

        // 大宗订单，非转运、未选择包材,体积重 = 原体积重 * 1.3
        /** @psalm-suppress NoInterfaceProperties */
        if ($order->getOrderType() == \App\BulkOutboundOrder::class && !$order->is_transport && !$order->box->packingMaterial) {  /** @phpstan-ignore-line */
            /** @psalm-suppress InvalidScalarArgument */
            $volumeWeight = \bcmul((string) ($volumeWeight ?? '0'), '1.3', 2);
        }

        if ($unit == 'lb') {
            $volumeWeight = $this->gToLb($volumeWeight);
        } elseif ($unit == 'oz') {
            $volumeWeight = $this->gToOz($volumeWeight);
        } elseif ($unit == 'kg') {
            $volumeWeight = $this->gToKg($volumeWeight);
        } elseif ($unit == 'g') {
        } else {
            throw new LogicException("Unknown volume weight unit.");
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
     * @param $weight
     * @return float|null
     */
    public function getNoZoneShippingPrice($weight, $tableType = 'price_table')
    {
        if ($weight == 0) {
            return 0;
        }

        $priceTable = $this->getPriceTable($tableType);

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

    public function isSetZoneTable()
    {
        return !!$this->getAttribute('zone_table', false);
    }

    public function isSetPriceTable()
    {
        return !!$this->getAttribute('price_table', false);
    }

    public function getRemoteExtraZoneOfPostalCode($shipToPostalCode)
    {
        $shortPostalCode = substr($shipToPostalCode, 0, 5);
        $zoneTable = $this->getRemoteExtraZoneTable();
        // 这里看偏远地区怎么查， 某些渠道是区间的形式（form-to） 所以要使用区间的形式来查
        // 老的美元区的逻辑不动
        $filterMethod = $this->getAttribute('remote_filter_method', 'single');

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
            throw new LogicException('Cant find shipping zone of order...');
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
        $zoneTableFilePath = config_path() . '/shipping/zone_tables/remote_extra/' . $zoneTableName . '.csv';
        return static::readCsv($zoneTableFilePath);
    }

    /**
     * read channel zone table
     *
     * @return array|null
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

        // 分仓文件
        if ($this->getAttribute('use_warehouse_zone', 'false') != 'true') {
            $warehouseId = "";
        } else {
            // 有分仓但没有指定仓库ID 默认用1号仓库
            $warehouseId = $warehouseId ? $warehouseId : 1;
        }

        $zoneTableName = $this->attributes['zone_table'] . $warehouseId;
        $zoneTableFilePath = config_path() . '/shipping/zone_tables/' . $zoneTableName . '.csv';

        if (!file_exists($zoneTableFilePath)) {
            return [];
        }

        return static::readCsv($zoneTableFilePath);
    }

    /**
     * find witch price table data will be use
     *
     * if use save it's custom price table using it
     * other wist using pre config price table
     * @return array|null
     */
    public function getPriceTable($tableType = 'price_table')
    {
        //有配置价格表
        if (isset($this->attributes[$tableType])) {
            if (is_array($this->attributes[$tableType])) {
                //价格表数组
                return $this->attributes[$tableType];
            } else {
                //价格表配置文件
                $priceTableFilePath = config_path() . '/shipping/price_tables/' . $this->attributes[$tableType] . '.csv';
                return static::readCsv($priceTableFilePath);
            }
        } else {
            return null;
        }
    }

    public function isInternationalChannel()
    {
        return !!$this->getAttribute('international_channel');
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
        $apiParams = $this->getAttribute('api_params');
        $switch = isset($apiParams['switch']) ? $apiParams['switch'] : [];

        foreach ($switch as $every) {
            // 指定订单类，是否支持渠道接口配置根据用户ID切换
            $inClass = in_array(get_class($order), $every['class']);
            // 订单归属用户如果在切换渠道之内
            /** @psalm-suppress NoInterfaceProperties */
            $inUsers = in_array($order->user_id, $every['users']);   /** @phpstan-ignore-line */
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

    public function getMaxInWeightAndVolumeWeight($weight, $length, $width, $height)
    {
        $volumeWeight = Helper::getVolumeWeight($length * $width * $height, $this->getAttribute('vol_weight_parameter'));
        return max($weight, $volumeWeight);
    }


    /**
     * 获取体积参数
     * 默认 获取文件数据，子类可根据具体渠道需求重写
     * vol_weight_parameter
     */
    public function getVolWeightParameter()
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
        $trackingUrl = $this->getAttribute('tracking_url');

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
        $trackingUrl = $this->getAttribute('tracking_url');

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
    public function canTransformPackage()
    {
        // 去掉渠道显性判断 DHL_EC_EXP 1. 是否可以转换渠道
        // 去掉渠道显性判断 DHL_EC_EXP_PLUS 1. 是否可以转换渠道
        // 去掉渠道显性判断 ZIPTO_LTWT 1. 是否可以转换渠道
        // 去掉渠道显性判断 ZIPTO_EXP 2. 是否可以转换渠道
        // 去掉渠道显性判断 ZIPTO_EXP_PLUS 1. 是否可以转换渠道
        return false;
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
        return $this->getAttribute('busy_season_price');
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
     */
    public function supportResidentialExtraPrice()
    {
        return $this->getAttribute('support_residential_extra_price', 'false') == 'true' ? : false;
    }

    /**
     * 住宅地址旺季附加费收费时间段
     */
    public function getResidentialExtraTime()
    {
        return $this->getAttribute('residential_extra_time');
    }

    /**
     * 获取住宅地址旺季附加费收费金额
     * 默认不支持，其他渠道如果支持需要重写该方法进行支持
     * @return mixed
     * @throws LogicException
     */
    public function getResidentialExtraPrice()
    {
        throw new LogicException(Helper::trans(
            'shipping-channel.get-residential-extra-price.not-supported',
            ['key' => $this->getAttribute('key')]
        ));
    }

    public function getSigconPrice()
    {
        $apiParams = $this->getAttribute('api_params');
        return isset($apiParams['sigconPrice']) ? $apiParams['sigconPrice'] : null;
    }

    public function isPlusPackage()
    {
        $key = $this->getAttribute('key');
        return ends_with($key, ['PLUS', '+']) || $key == 'ZIPTO_PS';
    }

    public function isDHL()
    {
        return 0 === strpos($this->getAttribute('key'), 'DHL');
    }

    // 去掉渠道显性判断 FedEx_GRD 3. 未使用不做处理
    // 废弃
    // public function isFEDEX()
    // {
    //     return $this->getAttribute('key') == 'FedEx_GRD';
    // }

    // 去掉渠道显性判断 FedEx_GRD_LARGE 2. 未使用
    // 废弃
    // public function isFEDEXLARGE()
    // {
    //     return $this->getAttribute('key') == 'FedEx_GRD_LARGE';
    // }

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

        throw new LogicException('Cant find position ' . $position);
    }

    public function volumeAvailable($length, $width, $height)
    {
        $volumeEquation = $this->getAttribute('volume_equation');
        $volumeLimit = $this->getAttribute('volume_limit');
        /** @psalm-suppress TypeDoesNotContainType */
        if (is_null($volumeEquation) || is_null($volumeLimit)) {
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
        $dimensionEquation = $this->getAttribute('dimension_equation');
        $dimensionLimit = $this->getAttribute('dimension_limit');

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
        $apiParams = $this->getAttribute('api_params');

        if (!isset($apiParams['requiredMeta'])) {
            return true;
        }

        if (!is_array($apiParams['requiredMeta'])) {
            $apiParams['requiredMeta'] = [$apiParams['requiredMeta']];
        }

        foreach ($apiParams['requiredMeta'] as $metaItem) {
            if (!isset($shippingChannelMeta[$metaItem])) {
                throw new LogicException("Shipping channel {$metaItem} required.");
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
     * @return ShippingOldChannel|null 返回渠道对象
     * @throws LogicException
     */
    public static function get($key, $userId = null, $warehouseId = null, $noException = false)
    {
        // 获取渠道的配置信息
        $channelsConfig = config('shipping.channels');
        if (!isset($channelsConfig[$key])) {
            if ($noException) {
                return null;
            } else {
                throw new LogicException(__("exceptions.invalid-shipping-channel", ['key' => $key]));
            }
        }

        $channelConfig = $channelsConfig[$key];
        $channelConfig['key'] = $key;

        // 获取数据库配置
        $dbConfig = Setting::get(Setting::SHPPING_CHANNEL_CONFIG_PREFIX . $key);
        $dbConfig = $dbConfig ?: [];

        try {
            // 根据 key 找到正确的渠道子类
            $channel = ShippingChannelFactory::create($key);
            $channelConfigNew =  ChannelsConfig::query()->get();
            $channelConfigNew = $channelConfigNew->keyBy('key')->toArray();
            if (!isset($channelConfigNew[$key])) {
                if ($noException) {
                    return null;
                } else {
                    throw new LogicException(__("exceptions.invalid-shipping-channel", ['key' => $key]));
                }
            }
            $channelConfigNew = $channelConfigNew[$key];
            $channel->applyConfig($channelConfigNew);
            $finalConfig2 = collect($channelConfig);
            // 不能包含用户面板配置做对比，有方法对比器对比，比这边更准确
            $attributes2 = $finalConfig2->replaceRecursive($dbConfig)->toArray();
            $oldConfig = $attributes2;
            unset($oldConfig['key'], $oldConfig['warehouse_id']);
            (new ShippingOldChannel())->verificationGet($channel, $key, $oldConfig);
        } catch (\Throwable $e) {
            // @codingStandardsIgnoreStart
            Helper::writeLog(
                'channel_abstraction_verification',
                "验证渠道抽象子类的数据从 key 获取 shipping channel 对象出现异常: {$e->getMessage()}, error stack: {$e->getTraceAsString()}"
            );
            Feishu::sendNotifyText("验证渠道抽象子类的数据从 key 获取 shipping channel 对象出现异常，请排查，异常信息：{$e->getMessage()} ；调用栈：{$e->getTraceAsString()} ", Feishu::LEVEL_ERROR);
            // @codingStandardsIgnoreEnd
        }

        // 获取面板配置
        $panelConfig = [];
        if ($userId && $warehouseId) {
            $service = app('user_panel');
            $panelConfig = $service->getVendorConfig($userId, $warehouseId, $key) ?: [];
            $panelConfig = collect($panelConfig)->filter()->all();
        }

        // 合并配置
        $finalConfig = collect($channelConfig);
        $attributes = $finalConfig->replaceRecursive($dbConfig)->replaceRecursive($panelConfig)->toArray();

        // 如果数据库配置有 enabled_parameters 字段，则强制使用数据库的配置，避免被文件配置覆盖
        if (isset($dbConfig['enabled_parameters'])) {
            $attributes['enabled_parameters'] = $dbConfig['enabled_parameters'];
        }

        // 记录仓库 id
        $attributes['warehouse_id'] = $warehouseId;

        // 使用工厂类创建渠道实例
        $channel = ShippingChannelFactory::createOldChannel($key);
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
     * @return ShippingOldChannel|null 返回渠道对象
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
        $rawConfig = config('shipping.channels');

        $channels = [];

        foreach (array_keys($rawConfig) as $channelName) {
            $channelConfig = $rawConfig[$channelName];
            $channelConfig['key'] = $channelName;

            $dbConfig = Setting::get(Setting::SHPPING_CHANNEL_CONFIG_PREFIX . $channelName); #数据库里的配置
            $dbConfig = $dbConfig ?: [];

            $panelConfig = [];
            if ($userId && $warehouseId) {
                $panelConfig = $service->getVendorConfig($userId, $warehouseId, $channelName);
                $panelConfig = collect($panelConfig)->filter()->all();
            }

            $finalConfig = collect($channelConfig);
            $attributes = $finalConfig->replaceRecursive($dbConfig)->replaceRecursive($panelConfig)->toArray();

            // 如果数据库配置有 enabled_parameters 字段，则强制使用数据库的配置，避免被文件配置覆盖
            if (isset($dbConfig['enabled_parameters'])) {
                $attributes['enabled_parameters'] = $dbConfig['enabled_parameters'];
            }

            // 记录仓库 id
            $attributes['warehouse_id'] = $warehouseId;

            $channel = ShippingChannelFactory::createOldChannel($channelName);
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
        /** @var Warehouse|null $warehouse */
        $warehouse = Warehouse::query()->find($order->getWarehouseId());

        $weight = ShippingOrder::itemsSumWeightWithPackage($order->items, $order->package_type, $warehouse);

        $dimensions = ShippingOrder::getDimensions($order);
        $length = $dimensions['length'];
        $width  = $dimensions['width'];
        $height = $dimensions['height'];

        $weight = $this->getMaxInWeightAndVolumeWeight($weight, $length, $width, $height);

        $errors = $this->available($weight, $length, $width, $height);

        if (!empty($errors)) {
            // @codingStandardsIgnoreStart
            $errorMsg = "<br>**错误信息**: " . json_encode($errors, JSON_UNESCAPED_UNICODE);
            $packageType = $order->package_type;
            $packingMaterialsConfig = config('packing_materials');
            $packingMaterialBarcode = $packingMaterialsConfig['package_map'][$warehouse->currency][$packageType] ?? false;
            if ($packingMaterialBarcode) {
                $allPackingMaterials = Cache::remember('allPackingMaterials', 60, function () {
                    return PackingMaterial::all(); // 从数据库中获取所有包材
                });
                $packingMaterial = $allPackingMaterials->firstWhere('barcode', $packingMaterialBarcode);
                $errorMsg .= "<br>**包材**：" . $packingMaterial->name . "<br>**包材重量**: " . $packingMaterial->weight;
            } else {
                $errorMsg .= "<br>**包材**：无";
            }
            $errorMsg .= "<br>**渠道**: " . $order->shipping_channel_key;
            /** @psalm-suppress NoInterfaceProperties */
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

        return 'passed';
    }

    /**
     * 验证第三方账号
     * 默认通过，子类可根据具体渠道需求重写
     * @return true|null
     */
    public function validateThirdPartyAccount(OutboundOrder|BulkOutboundOrder $order): bool|null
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
    public function isAutoGetLable(): bool
    {
        return false;
    }

    /**
     * 获取 label image 时是否裁剪图片
     * 默认否，子类可根据具体渠道需求重写
     * @return bool
     */
    public function isResizeWhenGetLabelImage(): bool
    {
        return false;
    }

    /**
     * 获取物流查询公司
     * 默认 null，子类可根据具体渠道需求重写
     * @return string|null
     */
    public function getTrackingQueryCompany(): ?string
    {
        return null;
    }

    /**
     * 是否为 api 设置 bill thrid party 信息
     * 默认 否，子类可根据具体渠道需求重写
     * @return bool
     */
    public function isSetBillThirdPartyInApi(): bool
    {
        return false;
    }

    /**
     * 是否支持退件
     * 默认 否，子类可根据具体渠道需求重写
     * @return bool
     */
    public function isSupportReturnOrder(): bool
    {
        return false;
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
        return false;
    }

    /**
     * 是否可以手动修改订单
     * 默认 否，子类可根据具体渠道需求重写
     * @return bool
     */
    public function canEditOrderManually(): bool
    {
        return false;
    }

    /**
     * 是否可以和其他渠道一起分拣
     * 默认 可以，子类可根据具体渠道需求重写
     * @return bool
     */
    public function canSortWithOhterChannel(): bool
    {
        return true;
    }

    /**
     * 是否 osm 渠道
     * 默认 否，子类可根据具体渠道需求重写
     * @return bool
     */
    public function isOsmChannel(): bool
    {
        return false;
    }

    /**
     * 是否需要合规
     * 默认 否，子类可根据具体渠道需求重写
     * @return bool
     */
    public function needCompliance(): bool
    {
        return false;
    }

    /**
     * 是否单独计算燃油附加费
     * 默认 否，子类可根据具体渠道需求重写
     * @return bool
     */
    public function calcFuelSurchargeSeparate(): bool
    {
        return false;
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
        return true;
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
     * 是否是国内渠道
     * 默认 否，子类可根据具体渠道需求重写
     * @return bool
     */
    public function isDomesticChannel(): bool
    {
        return false;
    }

    /**
     * @return array
     * 获取渠道 API 参数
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
        return false;
    }

    /**
     * @return bool
     * 是否价格表每个区间的价格都是单价，需要乘以克数
     * 默认 否，子类可根据具体渠道需求重写
     * use_price_unit
     */
    public function isUsePriceUnit(): bool
    {
        return false;
    }

    /**
     * 获取渠道的长度限制
     */
    public function getLengthLimit()
    {
        return $this->getAttribute('length_limit') ?? null;
    }

    /**
     * 获取渠道的宽限制
     */
    public function getWidthLimit()
    {
        return $this->getAttribute('width_limit') ?? null;
    }

    /**
     * 获取渠道的高限制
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
        return 'g';
    }

    /**
     * 获取渠道的重量限制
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
     * 获取偏远地区附加费表
     * remote_extra_table
     */
    public function getRemoteExtraTable()
    {
        return $this->getAttribute('remote_extra_table') ?? null;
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
     */
    public function getSecondLongSide()
    {
        return $this->getAttribute('second_long_side') ?? null;
    }

    /**
     * 获取三边第三边数据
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
    public function getRemoteExtraPriceType()
    {
        return null;
    }

    /**
     * 获取水印标签参数
     */
    public function getLabelWatermarkParams()
    {
        return $this->getAttribute('label_watermark_params') ?? [];
    }

    /**
     * 获取标签图片参数
     */
    public function getLabelImageParams()
    {
        return $this->getAttribute('label_image_params') ?? [];
    }

    /**
     * 是否支持出库
     * 默认 否，子类可根据具体渠道需求重写
     * outbound_channel
     */
    public function isOutboundChannel(): bool
    {
        return false;
    }

    /**
     * 是否支持退件
     * 默认 否，子类可根据具体渠道需求重写
     * return_channel
     */
    public function isReturnChannel(): bool
    {
        return false;
    }

    /**
     * @return bool
     * 是否使用偏远分区
     * use_remote_zone
     * 默认 否，子类可根据具体渠道需求重写
     */
    public function isUseRemoteZone(): bool
    {
        return false;
    }

    /**
     * @return string
     * 获取偏远分区表
     * 默认 default，子类可根据具体渠道需求重写
     * remote_zone_table
     */
    public function getRemoteZoneTable(): string
    {
        return 'default';
    }

    /**
     * 获取偏远分区筛选条件
     * remote_filter_method
     * 默认 single，子类可根据具体渠道需求重写
     */
    public function getRemoteFilterMethod(): string
    {
        return 'single';
    }

    /**
     * @return bool
     * 是否被禁用
     * 默认 否，子类可根据具体渠道需求重写
     */
    public function isDisabled(): bool
    {
        return false;
    }

    /**
     * 获取体积公式
     * 默认 L*W*H，子类可根据具体渠道需求重写
     * volume_equation
     */
    public function getVolumeEquation(): string
    {
        return 'L*W*H';
    }

    /**
     * 获取体积限制
     * 默认 null，子类可根据具体渠道需求重写
     */
    public function getVolumeLimit()
    {
        return null;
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
    public function getLowestPrice(): array
    {
        return [];
    }

    /**
     * ZipToHdLtlChannel特有 包材费固定
     * 默认 null，子类可根据具体渠道需求重写
     */
    public function getChargePacking()
    {
        return null;
    }

    /**
     * ZipToHdLtlChannel特有 // 服务费
     * 默认 []，子类可根据具体渠道需求重写
     * charge_service
     */
    public function getChargeService(): array
    {
        return [];
    }

    /**
     * 获取 price 仅 USPS_PM_FR_LB 支持
     */
    public function getPrice()
    {
        return null;
    }

    /**
     * @return array
     * 获取偏远附加费
     * remote_extra_price
     */
    public function getRemoteExtraPriceValue(): array
    {
        return $this->getAttribute('remote_extra_price') ?? [];
    }

    /**
     * @param $channel // 渠道子类对象
     * @param $channelKey // 渠道 key
     * @param $config // 配置
     * 通过抽象类子类对比配置
     * 从三个角度对比
     * 1. 成员属性类
     * 2. is 开头的 bool 类型方法
     * 3. get 开头的方法
     * @throws LogicException
     */
    public function verificationGet($channel, $channelKey, $config): bool
    {
        // @codingStandardsIgnoreStart
        $methods = [];
        // 1. 遍历配置中属性
        $keysToCheck = ['name', 'zone_table', 'tracking_url', 'price_table', 'chinese_name', 'english_name', 'api'];
        foreach ($config as $keyCheck => $valueCheck) {
            // 只对指定的 key 进行断言
            if (!in_array($keyCheck, $keysToCheck)) {
                continue;
            }
            $reflection = new \ReflectionClass($channel);
            $nameProperty = $reflection->getProperty($keyCheck);
            $nameProperty->setAccessible(true);
            // 防止反射后 属性不存在
            $namePropertyValue = $nameProperty->getValue($channel);
            if ($namePropertyValue != $valueCheck) {
                throw new LogicException(
                    "{$channelKey} 子类（{$namePropertyValue}）中 {$keyCheck} 属性({$valueCheck})返回值不正确"
                );
            }
        }
        // 移除成员属性
        $config = array_diff_key($config, array_flip($keysToCheck));
        // 2. 对比 bool 属性的字段
        foreach ($config as $configKey => $configValue) {
            // 如果字段是 bool 属性
            if (is_bool($configValue) || $configValue == 'true' || $configValue == 'false') {
                // outbound_channel 转 isOutboundChannel
                $method = 'is' . str_replace(' ', '', ucwords(str_replace('_', ' ', $configKey)));
                // 断言方法存在
                $methods[] = $configKey;
                // 判断是否有该方法
                if (!method_exists($channel, $method)) {
                    throw new LogicException("{$channelKey} 子类中不存在方法 {$method}");
                }
                // 判断值是否正确
                if ($channel->$method() != $configValue) {
                    throw new LogicException("{$channelKey} 子类中 {$method} 方法返回值不正确1");
                }
            }
        }

        $config = array_diff_key($config, array_flip($methods));// 移除 bool 类型的参数
        // 3. get 方法类型的字段对比
        foreach ($config as $funcKey => $funcValue) {
            $method = 'get' . str_replace(' ', '', ucwords(str_replace('_', ' ', $funcKey)));
            $funcArr[] = 'getProvinceExtraPrice'; // 处理业务的方法 所以不对比配置
            if (in_array($method, $funcArr)) {
                continue;
            }

            if (!method_exists($channel, $method)) {
                throw new LogicException("{$channelKey} 子类中不存在方法 {$method}");
            }
            if ($method == 'getRemoteExtraPrice') {
                // 方法名被占用 修改方法名
                $method = 'getRemoteExtraPriceValue';
            } elseif ($method == 'getApiParams') {
                // extra_price_func 已经迁移出来了所以不对比这个extra_price_func值
                unset($funcValue['extra_price_func']);
            } elseif ($method == 'getResidentialExtraPrice') {
                // 这个可能会抛异常，所以 $funcValue 有值才对比，否则跳过
                if ($funcValue) {
                    // 判断是否有该方法
                    $newFuncValue = $channel->$method();
                    $funcValue == $newFuncValue
                        ?:
                        throw new LogicException("{$channelKey} 子类中 {$method} 方法返回值不正确，新渠道：{$newFuncValue}，旧渠道：{$funcValue}");
                }
                continue;
            }
            $newFuncValue = $channel->$method();
            if (is_array($funcValue) && is_array($newFuncValue)) {
                $this->deepKSort($funcValue);
                $this->deepKSort($newFuncValue);
            } elseif (is_numeric($funcValue) && is_numeric($newFuncValue)) {
                $funcValue = number_format((float) $funcValue, 2, '.', '');
                $newFuncValue = number_format((float) $newFuncValue, 2, '.', '');
            }
            $old = json_encode($funcValue, JSON_UNESCAPED_UNICODE);
            $new = json_encode($newFuncValue, JSON_UNESCAPED_UNICODE);
            // 判断值是否正确
            if (json_encode($funcValue, JSON_UNESCAPED_UNICODE) != json_encode($newFuncValue, JSON_UNESCAPED_UNICODE)) {
                throw new LogicException("{$channelKey} 子类中 {$method} 方法返回值不正确,新渠道：$new , 旧渠道：$old");
            }
        }
        return true;
        // @codingStandardsIgnoreEnd
    }

    public function deepKSort(array &$array): void
    {
        foreach ($array as &$value) {
            if (is_array($value)) {
                $this->deepKSort($value); // 先递归排序内部数组
            }
        }
        ksort($array); // 再对当前层排序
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
}
