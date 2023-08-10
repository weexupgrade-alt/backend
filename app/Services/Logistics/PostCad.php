<?php

namespace App\Services\Logistics;

use App\DimensionWithUnit;
use App\ShippingChannel;
use App\ShippingOrder;
use App\WeightConverter;
use Carbon\Carbon;

/**
 * @property ShippingOrder $order
 */
class PostCad extends LogisticsService
{
    public const CHANNEL_NAME = 'canada_post';
    public const ACCOUNT_ID = [];

    protected $billThirdParty = false;
    protected $billThirdPartyAccount = null;
    protected $billThirdPartyPostalCode = null;

    public function getMeta()
    {
        $orderId = $this->order->getOrderId();

        $meta = [
            'default' => [
                "orderId" => $orderId,
            ],
            'shipFrom' => [],
            'shipTo' => [],
            'package' => [
                "service" => $this->getPackageService(),
            ],
        ];

        if ($this->order->getOrderType() == \App\ReturnOrder::class) {
            $meta['default']['labelType'] = $this->params['Service']['ReturnLabelType'];
        }

        $meta['package'] = array_merge(
            $meta['package'],
            $this->getReferences()
        );

        return $meta;
    }

    private function getPackageService()
    {
        $services = ShippingChannel::services();
        $meta = $this->order->getShippingChannelMeta();

        if (!isset($meta['service']) || !in_array($meta['service'], $services)) {
            return ShippingChannel::SERVICE_DELCON;
        }

        return $meta['service'];
    }

    protected function getShipFrom()
    {
        $shipFrom = $this->order->shipFromAddress();

        $address = parent::getShipFrom();

        $address['phone'] = $shipFrom->phone;

        return $address;
    }

    protected function getShipTo()
    {
        $shipTo = $this->order->shipToAddress();

        $address = parent::getShipTo();
        $address['phone'] = $shipTo->phone;
        $address['name'] = $shipTo->contact_name ?: $shipTo->company_name;
        $address['attentionName'] = isset($shipTo->order) ? $shipTo->order->warehouse_code : '';

        return $address;
    }

    protected function getPackageDimensions()
    {
        if ($this->order->getOrderType() == \App\OutboundOrder::class) {
            $totalCount = 0;
            foreach ($this->order->shipItems() as $item) {
                $totalCount += intval($item->count);
            }

            if ($totalCount > 1) {
                return [];
            }
        }

        // 小包的尺寸长宽高都为字符串，默认以厘米为单位转为in
        // 大宗的尺寸长宽高都为DimensionConverter对象，直接转为in
        $length = $this->order->length;
        $width = $this->order->width;
        $height = $this->order->height;
//        $length = (string)DimensionWithUnit::dimensionInUnit($this->order->length, 'in');
//        $width = (string)DimensionWithUnit::dimensionInUnit($this->order->width, 'in');
//        $height = (string)DimensionWithUnit::dimensionInUnit($this->order->height, 'in');

        return [
            "length" => $length,
            "width" => $width,
            "height" => $height,
            "units" => "cm"
        ];
    }

    protected function getPackageWeight()
    {
        $weight = (new WeightConverter($this->order->weight, 'g'))->getWeightInUnit($this->getPackageWeightUnits());

        return [
            "units" => $this->getPackageWeightUnits(),
            "value" => $weight,
        ];
    }

    protected function getPackageWeightUnits()
    {
        return 'kg';
    }

    protected function getPackageId()
    {
        return $this->order->orderId;
    }

    /**
     * 计算渠道额外的价格
     * @param array $params
     * @param bool $withOverResults
     * @return mixed
     * @throws \Exception
     */
    public function extraPrice($params, $withOverResults = false)
    {
        $actualWeight = !empty($this->order->actual_weight) ? $this->order->actual_weight : $this->order->itemsWeight();
        $weight = (new WeightConverter($actualWeight, 'g'))->getWeightInUnit('lb');

        $length = DimensionWithUnit::dimensionInUnit($this->order->length, 'cm');
        $width = DimensionWithUnit::dimensionInUnit($this->order->width, 'cm');
        $height = DimensionWithUnit::dimensionInUnit($this->order->height, 'cm');

        if (!isset($params['extra_price_func'])) {
            return parent::extraPrice($params, $withOverResults);
        }

        return call_user_func_array($params['extra_price_func'], [
            $weight,
            $length,
            $width,
            $height,
            $withOverResults,
            $this->order->user_id
        ]);
    }
}
