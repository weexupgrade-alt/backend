<?php

namespace App\Services\Logistics;

use App\WeightConverter;
use App\Helper;
use App\ShippingChannel;
use Cache;
use Carbon\Carbon;
use App\DimensionWithUnit;

class FedEx extends LogisticsService
{
    const CHANNEL_NAME = 'fedex';

    public function getMeta()
    {
        $meta = [
            'default' => [
                "ShipTimestamp" => Carbon::now(),
                "ServiceType" => "FEDEX_GROUND",
                "warehouse_id" => $this->order->getWarehouseId(),
                "billThirdParty" => $this->order->getBillThirdParty(),
                "orderId" => $this->order->getOrderId(),
            ],
            'shipFrom' => [],
            'shipTo' => [],
            'package' => [
                "service" => $this->getPackageService()
            ],
        ];

        $meta['package'] = array_merge(
            $meta['package'],
            $this->getReferences()
        );

        return $meta;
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

        return $address;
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

    protected function getPackageDimensions()
    {
        // 小包的尺寸长宽高都为字符串，默认以厘米为单位转为in
        // 大宗的尺寸长宽高都为DimensionConverter对象，直接转为in
        $length = (string)DimensionWithUnit::dimensionInUnit($this->order->length, 'in');
        $width = (string)DimensionWithUnit::dimensionInUnit($this->order->width, 'in');
        $height = (string)DimensionWithUnit::dimensionInUnit($this->order->height, 'in');

        return [
            "length" => $length,
            "width" => $width,
            "height" => $height,
            "units" => "in"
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
        return 'lb';
    }

    protected function getPackageId()
    {
        return $this->order->orderId;
    }

    /**
     * 计算渠道额外的价格
     * @param bool $withOverResults
     * @return mixed
     * @throws \App\Exceptions\LogicException
     */
    public function extraPrice($withOverResults = false)
    {
        $priceList = [0];

        $actualWeight = !empty($this->order->actual_weight) ? $this->order->actual_weight : $this->order->itemsWeight();
        $weight = (new WeightConverter($actualWeight, 'g'))->getWeightInUnit('lb');

        $length = DimensionWithUnit::dimensionInUnit($this->order->length, 'cm');
        $width = DimensionWithUnit::dimensionInUnit($this->order->width, 'cm');
        $height = DimensionWithUnit::dimensionInUnit($this->order->height, 'cm');

        $lengthArr = [$length, $width, $height];
        rsort($lengthArr);

        $calcLength = $length + ($width + $height) * 2;

        $overlength = $calcLength > 330 && $calcLength <= 419;
        $overlength2 = $calcLength > 267 && $calcLength <= 330;
        $overlengthWeight = ($overlength || $lengthArr[0] > 243) ? 90 : 0;

        $calcWeight = max($weight, $overlengthWeight);
        $overWeight = $calcWeight > 50;

        // 超长超重附加费；虽然和重量没关系，但就叫这个名字；
        if ($overlength || $lengthArr[0] > 243) {
            $priceList[] = 110;
        }

        // 超长附加费
        if ($lengthArr[0] > 121 || $lengthArr[1] > 76 || $overlength2) {
            $priceList[] = 13;
        }

        // 超重附加费
        if ($overWeight) {
            $priceList[] = 18;
        }

        $price = max($priceList);

        if ($withOverResults) {
            return [
                "extra_price" => $price,
                "over_long" => ($overlength || $overlength2 || $lengthArr[0] > 121 || $lengthArr[1] > 76),
                "over_long_weight" => $overlengthWeight,
                "over_weight" => $overWeight,
                "meta" => [
                    'weight' => $weight,
                    'calc_weight' => $calcWeight,
                    'length' => $length,
                    'width' => $width,
                    'height' => $height,
                    'calc_length' => $calcLength,
                ],
            ];
        }

        return $price;
    }
}
