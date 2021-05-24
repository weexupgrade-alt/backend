<?php

namespace App\Services\Logistics;

use App\WeightConverter;
use App\Helper;
use App\ShippingChannel;
use Cache;
use Carbon\Carbon;
use App\DimensionWithUnit;

class Asendia extends LogisticsService
{
    const CHANNEL_NAME = 'asendia';

    public function getMeta()
    {
        return [
            'default' => [
                "timestamp" => Carbon::now(),
                "warehouse_id" => $this->order->getWarehouseId(),
                "orderId" => $this->order->getOrderId(),
                "orderNumber" => $this->order->getOrderId(),
                "processingLocation" => "ORD",
                "dispatchNumber" => "0",
                "contentType" => "G",
                "includeRate" => true,
            ],
            'shipFrom' => [],
            'shipTo' => [],
            'package' => [
                "totalPackageValue" => $this->getPackageTotalValue(),
                "currencyType" => "USD",
                "productCode" => $this->params['ProductCode'],
            ],
        ];
    }

    protected function getPackageItemUnits()
    {
        return 'kg';
    }

    protected function getPackageDimensions()
    {
        $length = (string)DimensionWithUnit::dimensionInUnit($this->order->length, 'cm');
        $width = (string)DimensionWithUnit::dimensionInUnit($this->order->width, 'cm');
        $height = (string)DimensionWithUnit::dimensionInUnit($this->order->height, 'cm');

        return [
            "length" => $length,
            "width" => $width,
            "height" => $height,
            "units" => "cm"
        ];
    }

    protected function getPackageWeight()
    {
        $weight = (new WeightConverter($this->order->weight, 'g'))->getWeightInUnit($this->getPackageItemUnits());

        return [
            "units" => $this->getPackageItemUnits(),
            "value" => $weight,
        ];
    }

    protected function getPackageId()
    {
        return $this->order->orderId;
    }
}
