<?php

namespace App\Services\Logistics;

use App\WeightConverter;
use Carbon\Carbon;

class Asendia extends LogisticsService
{
    public const CHANNEL_NAME = 'asendia';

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

    protected function getPackageWeightUnits()
    {
        return 'kg';
    }

    protected function getPackageWeight()
    {
        $weight = (new WeightConverter($this->order->weight, 'g'))->getWeightInUnit($this->getPackageWeightUnits());

        return [
            "units" => $this->getPackageWeightUnits(),
            "value" => $weight,
        ];
    }

    protected function getPackageId()
    {
        return $this->order->orderId;
    }
}
