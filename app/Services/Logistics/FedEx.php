<?php

namespace App\Services\Logistics;

use App\DimensionConverter;
use App\Exceptions\LogicException;
use App\Incrementer;
use App\WeightConverter;
use App\Helper;
use App\ShippingChannel;
use Cache;
use Carbon\Carbon;

class FedEx extends LogisticsService
{
    const CHANNEL_NAME = 'fedex';

    public function getMeta()
    {
        return [
            'default' => [
                "ShipTimestamp" => Carbon::now(),
                "ServiceType" => "FEDEX_GROUND",
                "warehouse_id" => $this->order->getWarehouseId(),
                "orderId" => $this->order->getOrderId(),
            ],
            'shipFrom' => [],
            'shipTo' => [],
            'package' => [
                "service" => $this->getPackageService()
            ],
        ];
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

    protected function getPackageItemUnits()
    {
        return 'kg';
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
