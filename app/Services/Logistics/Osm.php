<?php

namespace App\Services\Logistics;

use App\DimensionConverter;
use App\Exceptions\LogicException;
use App\Incrementer;
use App\OutboundOrder;
use App\ShippingOrder;
use App\WeightConverter;
use App\DimensionWithUnit;
use App\Helper;
use App\ShippingChannel;
use Cache;

/**
 * @property OutboundOrder $order
 */
class Osm extends LogisticsService
{
    public const CHANNEL_NAME = 'osm';

    public function getMeta()
    {
        $warehouseId = 1;
        if ($this->order->getWarehouseId()) {
            $warehouseId = $this->order->getWarehouseId();
        }

        $account = config('services.osm');
        if (!isset($account[$warehouseId])) {
            throw new LogicException("Unsupport warehouse " . $warehouseId);
        }
        $account = $account[$warehouseId];

        if (in_array($this->order->shipping_channel_key, ['ZIPTO_EXP_PLUS', 'ZIPTO_EXP_PLUS_SP', 'ZIPTO_PS'])) {
            $mailClass = 1;
        } else {
            $mailClass = 2;
        }

        return [
            'default' => [
                "mid" => $account['mid'],
                "OSMDestination" => $account['osmdestination'],
                "serviceLevel" => 1,
                "mailClass" => $mailClass,
                "labelSize" => "4X6",
                "endorsement" => 0,
                "hazardous" => 0,
                "delcon" => 'Y',
                "orderId" => $this->order->getOrderId(),
            ],
            'shipFrom' => [
                'companyName' => 'ZIPTO',
            ],
            'shipTo' => [],
            'package' => $this->getReferences(),
        ];
    }

    protected function getPackageWeightUnits()
    {
        return 'lb';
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
        return $this->order->getOrderId();
    }
}
