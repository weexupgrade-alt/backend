<?php

namespace App;

class BulkOutboundOrderDeliveryShippingAdapter implements ShippingOrderInterface
{
    protected $delivery;
    protected $channel;

    public function __construct($delivery, $channel)
    {
        $this->delivery = $delivery;
        $this->channel = $channel;
    }

    public function boxes()
    {
        return $this->delivery->boxes;
    }

    public function meta()
    {
        return $this->delivery->order->meta;
    }

    public function getShippingChannel()
    {
        return $this->channel;
    }

    public function getShippingChannelMeta()
    {
        return [];
    }

    public function shipFromAddress()
    {
        return (object)OrderAddress::warehouse($this->delivery->order->user);
    }

    public function shipToAddress()
    {
        return $this->delivery->shipTo;
    }

    public function shipItems()
    {
        return $this->items;
    }

    public function references()
    {
        return [
            $this->delivery->reference_1 ?? 'N/A', $this->delivery->reference_2
        ];
    }

    // 重量: 克
    public function weightG()
    {
        $weight = 0;

        foreach ($this->boxes as $box) {
            $weight += $box->weight * 453.59237;
        }

        return $weight;
    }

    public function itemsWeight()
    {
        return $this->weightG();
    }

    // 重量: 磅
    public function weightLBS()
    {
        $weight = $this->weightG();
        return (new WeightConverter($weight, 'g'))->getWeightInUnit('lb');
    }

    // 体积: 立方英尺
    public function calcVolume()
    {
        $volumes = 0;

        foreach ($this->boxes as $box) {
            $packingMaterial = $box->packingMaterial;

            if (!$packingMaterial) {
                continue;
            }

            $volumes += $packingMaterial->height * $packingMaterial->width * $packingMaterial->length;
        }

        return $volumes;
    }

    public function getWarehouseId()
    {
        return $this->delivery->order->warehouse_id;
    }

    public function getOrderType()
    {
        return BulkOutboundOrder::class;
    }

    public function getOrderId()
    {
        return $this->delivery->order->orderId;
    }

    public function isSigcon()
    {
        return false;
    }
}
