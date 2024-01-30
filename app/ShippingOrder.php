<?php

namespace App;

use App\Exceptions\LogicException;
use Illuminate\Support\Facades\Log;
use App\Traits\HasPriceTable;
use OwenIt\Auditing\Contracts\Auditable;
use App\Services\Charge\IChargeable;
use App\Services\Charge\Manager\ChargeManager;
use App\Services\UserPanel\UserPanelService;

/**
 * Class ShippingOrder
 * Shipping something from somewhere to somewhere
 * @property string|null $tracking_no
 * @package App
 */
abstract class ShippingOrder extends SortableOrder implements ShippingOrderInterface, Auditable
{
    use \OwenIt\Auditing\Auditable;
    use HasPriceTable;

    protected $api;
    protected $shipping_channel;
    protected $dimensions = null;

    /**
     * 在一些情况下会提前查出来了渠道配置，那么在这里进行更换
     * @param $shippingChannel
     * @return void
     */
    public function setShippingChannel($shippingChannel): void
    {
        $this->shipping_channel = $shippingChannel;
    }

    public static function calcOrderId($user_id)
    {
        $today = date('ymd');
        $namespace = 'order' . $user_id . $today;

        $id = str_pad(Incrementer::nextVal($namespace), 4, '0', STR_PAD_LEFT);

        return static::getOrderIdPrefix() . $user_id . $today . $id;
    }

    public function scopeByTracking($query, $tracking)
    {
        return $query->where('orderId', $tracking)->orWhere('tracking_no', $tracking);
    }

    public function scopeByMultiTrackings($query, $trackings)
    {
        return $query->whereIn('orderId', $trackings)->orWhereIn('tracking_no', $trackings);
    }

    public function scopeByRefNo($query, $ref_no)
    {
        return $query->where('ref_no', 'like', '%' . $ref_no . '%');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function chargeDetails()
    {
        return $this->morphMany(ChargeDetail::class, 'chargeable');
    }

    public function getServiceChargeRateAttribute()
    {
        return $this->getServiceChargeRate();
    }

    public function getFuleRateAttribute()
    {
        return $this->getFuleRate();
    }

    // 小包运费折扣
    public function getShippingChargeDiscount()
    {
        return $this->user->getDiscount(
            $this->getWarehouseId(),
            UserPanelService::NAME_SHIPPING,
            UserPanelService::TYPE_COMMODITY,
            UserPanelService::MODE_BY_VENDOR,
            $this->shipping_channel_key
        );
    }

    // 小包处理费折扣
    public function getProcessingChargeDiscount()
    {
        return $this->user->getDiscount(
            $this->getWarehouseId(),
            UserPanelService::NAME_HANDLE,
            UserPanelService::TYPE_COMMODITY,
            UserPanelService::MODE_DEFAULT,
            $this->shipping_channel_key
        );
    }

    // 小包包材费折扣
    public function getPackageChargeDiscount()
    {
        return $this->user->getDiscount(
            $this->getWarehouseId(),
            UserPanelService::NAME_PACKING,
            UserPanelService::TYPE_COMMODITY,
            UserPanelService::MODE_DEFAULT,
            $this->shipping_channel_key
        );
    }

    // 虚拟仓运费折扣
    public function getDirectOrderShippingChargeDiscount()
    {
        return $this->user->getDiscount(
            $this->getWarehouseId(),
            UserPanelService::NAME_SHIPPING,
            UserPanelService::TYPE_VIRTUAL_COMMODITY,
            UserPanelService::MODE_BY_VENDOR,
            $this->shipping_channel_key
        );
    }

    // 虚拟仓处理费折扣
    public function getDirectOrderProcessingChargeDiscount()
    {
        return $this->user->getDiscount(
            $this->getWarehouseId(),
            UserPanelService::NAME_HANDLE,
            UserPanelService::TYPE_VIRTUAL_COMMODITY,
            UserPanelService::MODE_DEFAULT,
            $this->shipping_channel_key
        );
    }

    // 虚拟仓包材费折扣
    public function getDirectOrderPackageChargeDiscount()
    {
        return $this->user->getDiscount(
            $this->getWarehouseId(),
            UserPanelService::NAME_PACKING,
            UserPanelService::TYPE_VIRTUAL_COMMODITY,
            UserPanelService::MODE_DEFAULT,
            $this->shipping_channel_key
        );
    }

    public function getServiceChargeRate()
    {
        $shippingChannel = $this->getShippingChannel();
        return $shippingChannel ? $shippingChannel->getAttribute('service_charge_rate') : 0;
    }

    public function getFuleRate()
    {
        $shippingChannel = $this->getShippingChannel();
        return $shippingChannel ? $shippingChannel->getAttribute('fule_rate') : 0;
    }

    public function needBarCodeOnLabel()
    {
        return isset($this->getShippingChannel()->getAttribute('label_watermark_params')['barCode']);
    }

    public function hasPriceBeforeLabel()
    {
        $shippingChannel = $this->getShippingChannel();
        return $shippingChannel ? $shippingChannel->getAttribute('has_price_before_label') : false;
    }

    public function returnOrderIDLabel()
    {
        $shippingChannel = $this->getShippingChannel();
        return $shippingChannel ? $shippingChannel->getAttribute('return_order_id_label') : false;
    }

    public function isShippingLabelRequired()
    {
        $shippingChannel = $this->getShippingChannel();
        // 渠道返回label必填 == 非自定义渠道 && 渠道接口不是void
        return !$this->isUserDefinedChannelOrder()
            && $shippingChannel->getAttribute('api') != 'void';
    }

    public function isUserDefinedChannelOrder()
    {
        return $this->shipping_channel_key == 'PAC_SS';
    }

    public function isUPSGrdChannelOrder()
    {
        return $this->shipping_channel_key == 'UPS_GRD';
    }

    public function canEditOrderManually()
    {
        return $this->shipping_channel_key == 'PAC_SS' || $this->shipping_channel_key == 'ZIPTO_HD_LTL';
    }

    public function getPricesTableAttribute()
    {
        return $this->userViewPriceTable();
    }

    // IChargeable implements
    public function saveChargedMeta($meta)
    {
        $this->charged_meta = $meta;
        $this->save();
    }

    // IChargeable implements
    public function getChargeManager()
    {
        return null;
    }

    // IChargeable implements
    public function getOrderId()
    {
        return $this->orderId;
    }

    public function getShippingChannelMeta()
    {
        return $this->shipping_channel_meta;
    }

    public function isSigcon()
    {
        return isset($this->shipping_channel_meta['service']) && $this->shipping_channel_meta['service'] == ShippingChannel::SERVICE_SIGCON;
    }

    public function isBillThirdParty()
    {
        return false;
    }

    public function userViewPriceTable()
    {
        $priceTable = $this->price_table;

        if (!isset($priceTable['items'])) {
            return $priceTable;
        }

        $baseChargeIndex = null;
        $serviceChargeIndex = null;

        foreach ($priceTable['items'] as $index => $item) {
            // TODO 费用名称不标准，执行转换，如已存在订单全部统一费用名称，可删除本段代码
            if ($item['name'] == '服务费') {
                $serviceChargeIndex = $index;
            }

            if ($item['name'] == '基础运费' || $item['name'] == '运费') {
                $baseChargeIndex = $index;
            }
        }

        if ($serviceChargeIndex) {
            $priceTable['items'][$baseChargeIndex]['price'] += $priceTable['items'][$serviceChargeIndex]['price'];
            $priceTable['items'][$baseChargeIndex]['base'] += $priceTable['items'][$serviceChargeIndex]['price'];
            unset($priceTable['items'][$serviceChargeIndex]);
        }

        $res = $priceTable;
        $res['items'] = collect($priceTable['items'])->values();
        return $res;
    }

    public function getPriceTableItem($name)
    {
        $priceTable = $this->price_table;
        if (is_null($priceTable)) {
            return null;
        }

        if (!isset($priceTable['items'])) {
            return null;
        }

        // TODO 费用名称不标准，执行转换，如已存在订单全部统一费用名称，可删除本段代码
        $name1 = $name;
        if ($name == ChargeManager::getChargeName('CHARGE_NAME_SHIPPING')) {
            $name1 = '基础运费';
        } elseif ($name == ChargeManager::getChargeName('CHARGE_NAME_PACKING')) {
            $name1 = '包装费';
        }

        foreach ($priceTable['items'] as $item) {
            if ($item['name'] == $name || $item['name'] == $name1) {
                return $item;
            }
        }

        return null;
    }

    public function getPriceTableItemPrice($name, $base = false)
    {
        $item = $this->getPriceTableItem($name);

        if (is_null($item)) {
            return null;
        }

        // 返回 折扣前价格 或 折扣后价格
        return $base ? $item['base'] : $item['price'];
    }

    public function itemsWeight()
    {
        return static::itemsSumWeight($this->items);
    }

    public function itemsValue()
    {
        return static::itemsSumValue($this->items);
    }

    public static function itemsSumValue($items)
    {
        return $items->reduce(function ($carry, $item) {
            $declareValue = $item->commodity ? $item->commodity->declareValue : 0;
            return ($declareValue * $item->count) + $carry;
        }, 0);
    }

    public function totalCommoditiesCount()
    {
        return $this->items->reduce(function ($carry, $item) {
            return $item->count + $carry;
        }, 0);
    }

    /**
     * @param $items Collection
     * @return float
     */
    public static function itemsSumWeight($items)
    {
        return $items->reduce(function ($carry, $item) {
            $weight = $item->commodity ? $item->commodity->weight : 0;
            return ($weight * $item->count) + $carry;
        }, 0);
    }

    public function itemsWidth()
    {
        return static::itemsSumWidth($this->items);
    }

    public static function itemsSumWidth($items)
    {
        return $items->map(function ($item) {
            return $item->commodity ? $item->commodity->width : 0;
        })->max();
    }

    public function itemsHeight()
    {
        return static::itemsSumHeight($this->items);
    }

    public static function itemsSumHeight($items)
    {
        return $items->reduce(function ($carry, $item) {
            $height = $item->commodity ? $item->commodity->height : 0;
            return $carry + ($height * $item->count);
        }, 0);
    }

    public function itemsLength()
    {
        return static::itemsSumLength($this->items);
    }

    public static function itemsSumLength($items)
    {
        return $items->map(function ($item) {
            return $item->commodity ? $item->commodity->length : 0;
        })->max();
    }

    public function getWeightAttribute()
    {
        return $this->itemsWeight();
    }

    public function getLengthAttribute()
    {
        if ($this->dimensions == null) {
            $this->dimensions = ShippingOrder::getDimensions($this);
        }
        return $this->dimensions['length'];
    }

    public function getWidthAttribute()
    {
        if ($this->dimensions == null) {
            $this->dimensions = ShippingOrder::getDimensions($this);
        }
        return $this->dimensions['width'];
    }

    public function getHeightAttribute()
    {
        if ($this->dimensions == null) {
            $this->dimensions = ShippingOrder::getDimensions($this);
        }
        return $this->dimensions['height'];
    }

    public function getTotalVolumeAttribute()
    {
        return static::getTotalVolume($this);
    }

    /**
     * 计算总体积 所有产品的体积计算后累加
     */
    public static function getTotalVolume($model)
    {
        $totalVolume = 0;  //总体积

        foreach ($model->items as $item) {
            $length = $item->commodity ? $item->commodity->length : 0;
            $width = $item->commodity ? $item->commodity->width : 0;
            $height = $item->commodity ? $item->commodity->height : 0;
            //总体积计算
            $totalVolume += ($length * $width * $height) * $item->count;
        }

        return $totalVolume;
    }

    /**
     * 新的长宽高算法
     */
    public static function getDimensions($model)
    {
        if (!isset($model->items)) {
            $class = $model::class;
            $msg = '尺寸校正失败';
            $msg .= '，模型：' . $class;
            if (isset($model->id)) {
                $msg .= '，ID：' . $model->id;
            }
            throw new LogicException($msg);
        }

        $items = $model->items;
        //初始化最大长宽高
        $maxLength = $maxWidth = $maxHeight = 0;

        //初始化长宽高
        $length = $width =  $height = 0;

        $totalVolume = 0;  //总体积

        foreach ($items as $item) {
            $length = $item->commodity ? $item->commodity->length : 0;
            $width = $item->commodity ? $item->commodity->width : 0;
            $height = $item->commodity ? $item->commodity->height : 0;

            //校正长宽高
            [$length, $width, $height] = \App\Helper::dimensionsCorrect($length, $width, $height);
            //高度叠加
            $height = $height * $item->count;
            //再次校正长宽高
            [$length, $width, $height] = \App\Helper::dimensionsCorrect($length, $width, $height);
            //最大长度
            $maxLength = max($maxLength, $length);
            //总体积计算
            $totalVolume += ($length * $width * $height);
        }

        if (count($items) == 1) {
            //只有一个产品，返回校正后的宽和高
            $maxWidth = $width;
            $maxHeight = $height;
        } else {
            //宽与高按照 总体积/最长边 的平方根 向上取整
            if ($maxLength != 0) {
                $maxHeight = $maxWidth = ceil(sqrt($totalVolume / $maxLength));
            }
        }

        list($maxLength, $maxWidth, $maxHeight) = Helper::fixAllDimensions($maxLength, $maxWidth, $maxHeight, 'shipping-order', $model);

        [$maxLength, $maxWidth, $maxHeight] = \App\Helper::dimensionsCorrect($maxLength, $maxWidth, $maxHeight);

        return [
            'length' => $maxLength,
            'width' => $maxWidth,
            'height' => $maxHeight
        ];
    }

    /**
     * get order weight in g
     * @return float
     */
    public function weightG()
    {
        $weight = $this->getWeightAttribute();
        return $weight;
    }

    /**
     * get order weight in lb
     * @return float
     * @deprecated
     */
    public function weightLBS()
    {
        $weight = $this->getWeightAttribute();
        return (new WeightConverter($weight, 'g'))->getWeightInUnit('lb');
    }

    /**
     * get order weight in oz
     * @return float
     * @deprecated
     */
    public function weightOz()
    {
        $weight = $this->getWeightAttribute();
        return (new WeightConverter($weight, 'g'))->getWeightInUnit('oz');
    }

    /**
     * get order volume weight
     *
     * @param integer|float $volWeightParameter
     * @return float
     */
    public function getVolumeWeight($volWeightParameter)
    {
        $volume = $this->calcVolume(); // 体积 立方厘米
        // 处以体积参数后 单位为kg 转换为g
        return round($volume / $volWeightParameter, 2) * 1000;
    }

    /**
     * calc order volume according order width\length and height
     *
     * @return float
     */
    public function calcVolume()
    {
        return $this->getLengthAttribute() * $this->getWidthAttribute() * $this->getHeightAttribute();
    }

    public function getWarehouseId()
    {
        return $this->warehouse_id;
    }

    public function getBillThirdParty()
    {
        return [];
    }

    public function getOrderType()
    {
        return OutboundOrder::class;
    }

    /**
     * update order's label image url and tracking number
     * @param $labelUrl
     * @param $trackingNumber
     * @param $totalCharge
     */
    public function updateLabel($labelUrl, $trackingNumber, $totalCharge = null, $is_residence = 0)
    {
        $this->label_image_url = $labelUrl;
        $this->tracking_no = $trackingNumber;

        if ($totalCharge) {
            $this->shipping_charge = $totalCharge;
        }

        // 更新地址是否为住宅
        $address = $this->shipToAddress();
        if ($address && isset($address->is_residence)) { //像return_order 的 address ，因为是发往仓库，并没有 is_residence 字段，所以用 isset 判断下
            $address->is_residence = $is_residence ? 1 : 0;
            $address->save();
        }

        $this->label_fetched = true;
        $this->save();
    }

    public function updateShippingCharge($totalCharge)
    {
        if (is_null($totalCharge)) {
            return;
        }

        $this->shipping_charge = $totalCharge;
        $this->save();
    }

    /**
     * fetch order's label image and tracking number
     * from logistics provider api
     *
     * @return
     */
    public function getLabel()
    {
        Log::info("开始获取Label，渠道：{$this->shipping_channel_key}");
        $api = $this->getChannelApi();

        if ($this->isBillThirdParty()) {
            $api->setBillThirdPartyInApi();
        }

        $result = $api->getLabel();

        $result_json = json_encode($result);
        Log::info("获取Label 结果: {$result_json}");

        if ($result) {
            $this->updateLabel($result['labelUrl'], $result['trackingNumber'], $result['totalCharge'] ?? null, $result['isResidential'] ?? 0);
        }

        return $this;
    }

    /**
     * get order's shipping label image url
     *
     * @return string | null
     */
    public function getLabelImageUrlAttribute()
    {
        if (!$this->getShippingChannel()) {
            return null;
        }

        if (isset($this->attributes['label_image_url']) && $this->attributes['label_image_url']) {
            $originUrl = Helper::ossUrl($this->attributes['label_image_url']);

            if ($this->isUserDefinedChannelOrder()) {
                return $originUrl;
            }

            return $originUrl . '?' . $this->labelCropParams();
        } else {
            return null;
        }
    }



    public function setLabelImageUrlAttribute($value)
    {
        $this->attributes['label_image_url']  = str_replace(config('filesystems.disks.oss.domains'), '', $value);
    }

    public function getRawLabelImageUrlAttribute()
    {
        if (isset($this->attributes['label_image_url']) && $this->attributes['label_image_url']) {
            return Helper::ossUrl($this->attributes['label_image_url']);
        } else {
            return null;
        }
    }

    /**
     * Label图片 旋转 缩放 裁剪处理
     */
    public function labelCropParams()
    {
        $labelImageParams = $this->getShippingChannel()->labelImageParams();

        if (is_null($labelImageParams)) {
            return null;
        }

        return 'x-oss-process=image/' . $labelImageParams;
    }

    /**
     * get this order's shipping channel object according to order's shipping chanel key
     *
     * @return \App\ShippingChannel|null ShippingChannel
     * @throws LogicException
     */
    public function getShippingChannel($usePool = false)
    {
        if (isset($this->shipping_channel) && $this->shipping_channel->getAttribute('key') == $this->shipping_channel_key) {
            return $this->shipping_channel;
        }

        if ($usePool && !empty($this->user_id) && !empty($this->warehouse_id)) {
            $this->shipping_channel = ShippingChannel::getFromPool(
                $this->shipping_channel_key,
                $this->user_id,
                $this->warehouse_id,
                true
            );
        } else {
            $this->shipping_channel = ShippingChannel::get(
                $this->shipping_channel_key,
                $this->user_id,
                $this->warehouse_id,
                true
            );
        }


        if (!$this->shipping_channel) {
            return null;
        }

        return $this->shipping_channel;
    }

    public function getTrackUrl()
    {
        if (is_null($this->getShippingChannel())) {
            return null;
        }

        if (is_null($this->tracking_no)) {
            return null;
        }

        return $this->getShippingChannel()->getTrackUrl($this->tracking_no);
    }

    /**
     * get this order's shipping price
     *
     * @param bool $withChannel
     * @return mixed
     * @throws LogicException
     */
    public function getShippingPrice($withChannel = false)
    {
        // 获取Label时同时从接口处获得了运费，则直接使用接口返回的运费
        if ($this->shipping_charge) {
            // return $this->shipping_charge;
        }

        $channel = $this->getShippingChannel();

        if (is_null($channel)) {
            throw new LogicException('Cant get shipping channel', 200);
        }

        $res = $channel->getShippingPrice($this);
        $chargeable = $channel->getChargeable();

        if (is_null($res)) {
            throw new LogicException('Cant calc shipping price of order', 200);
        }

        Helper::WriteLog('zipto_charging', $chargeable);

        if ($withChannel) {
            return ["shipping_price" => $res, "channel" => $channel];
        }

        return $res;
    }

    abstract public function getCustomPostalCode();

    abstract public function getCustomCountryCode();

    abstract public static function getOrderIdPrefix();

    public function isSetZoneTable()
    {
        $channel = $this->getShippingChannel();
        return $channel->isSetZoneTable();
    }

    public function isSetPriceTable()
    {
        $channel = $this->getShippingChannel();
        return $channel->isSetPriceTable();
    }

    /**
     * get shipping channel api
     *
     * @return Services\Logistics\Carrier
     */
    public function getChannelApi()
    {
        if (!is_null($this->api)) {
            return $this->api;
        } else {
            $channel = $this->getShippingChannel();
            $this->api = $channel->getApiClassInstance($this);
            return $this->api;
        }
    }

    public function references()
    {
        return [$this->ref_no,];
    }

    public static function boot()
    {
        parent::boot();

        self::creating(function ($model) {
            $model->orderId = self::calcOrderId($model->user_id);
        });
    }
}
