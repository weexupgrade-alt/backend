<?php

/**
 * Created by PhpStorm.
 * User: chareice
 * Date: 21/7/17
 * Time: 下午7:07
 */

namespace App;

use App\Exceptions\LogicException;

class BulkOutboundOrderDeliveryBoxShippingAdapter implements ShippingOrderInterface
{
    protected $order;
    protected $delivery;

    public $box;
    protected $channel;

    public $orderId;
    public $warehouse_id;
    public $weight;
    public $user_id;
    public $is_transport;

    // TODO 2021-04-14 有包材时用包材的长宽高，没包材时固定传1in*1in*1in
    public $length = null;
    public $width = null;
    public $height = null;

    public function __construct($box, $channel)
    {
        $this->box = $box;
        $this->delivery = $box->current_delivery ?? $box->delivery;
        $this->order = $box->current_order ?? $box->delivery->order;

        $this->channel = $channel;

        $this->tracking_no = $box->tracking_no;

        // BulkOutboundOrderDeliveryBox weight 存的是lb(磅) 要转成g(克)
        $this->weight = (new WeightConverter($box->weight, 'lb'))->getWeightInUnit('g');
        $this->orderId = $this->order->orderId . $box->id;
        $this->warehouse_id = $this->order->warehouse_id;
        $this->user_id = $this->order->user_id;
        $this->is_transport = $this->order->is_transport;

        // PackingMaterial数据表取出的包材长宽高的单位都是in(英尺)
        // 大宗箱子尺寸单位都是in(英尺)
        $packingMaterial = $box->packingMaterial;

        // TODO 2021-06-04 转运的出库订单，尺寸固定24*18*16
        // 2022-12-01 尺寸从 in 改为 cm，尺寸固定 61.0 * 45.7 * 40.6：尺寸转换通过已有程序：
        // `DimensionWithUnit::dimensionInUnit(new DimensionWithUnit(24, 'in'), 'cm')` 转换
        if ($this->is_transport) {
            $this->height = new DimensionWithUnit(40.6, 'cm');
            $this->width = new DimensionWithUnit(45.7, 'cm');
            $this->length = new DimensionWithUnit(61.0, 'cm');
        } else if ($packingMaterial) {
            $this->height = new DimensionWithUnit($packingMaterial->height, 'cm');
            $this->width = new DimensionWithUnit($packingMaterial->width, 'cm');
            $this->length = new DimensionWithUnit($packingMaterial->length, 'cm');
        } else { // 非转运、未选择包材的订单装箱，长、宽取装箱产品中长、宽参数的最大值，高取所有装箱产品高度总和

            $this->height =  $this->box->items->reduce(function ($carry, $item) {
                $height = $item->commodity ? $item->commodity->height : 0;
                return $carry + ($height * $item->count);
            }, 0);

            $this->length = $this->box->items->map(function ($item) {
                return $item->commodity ? $item->commodity->length : 0;
            })->max();

            $this->width = $this->box->items->map(function ($item) {
                return $item->commodity ? $item->commodity->width : 0;
            })->max();

            $this->height   = new DimensionWithUnit($this->height, 'cm');
            $this->width    = new DimensionWithUnit($this->width, 'cm');
            $this->length   = new DimensionWithUnit($this->length, 'cm');
        }
    }

    public function shipFromAddress()
    {
        $warehouseId = $this->getWarehouseId();
        $shipFrom = $this->delivery->ship_from;
        $user = $this->order->user;

        if ($shipFrom && !empty($shipFrom['contact_name']) && !empty($shipFrom['phone'])) {
            return (object) OrderAddress::custom($user, $shipFrom, $warehouseId);
        }

        return (object) OrderAddress::warehouse($user, $warehouseId);
    }

    public function shipToAddress()
    {
        return $this->delivery->shipTo;
    }

    public function shipItems()
    {
        return $this->box->items;
    }

    public function getShippingChannel()
    {
        return $this->channel;
    }

    public function getShippingChannelMeta()
    {
        return [];
    }

    public function references()
    {
        return [
            $this->delivery->reference_1 ?? 'N/A',
            $this->delivery->reference_2
        ];
    }

    public function weightG()
    {
        return $this->weight;
    }

    public function itemsWeight()
    {
        return $this->weightG();
    }

    public function weightLBS()
    {
        $weight = $this->weightG();
        return (new WeightConverter($weight, 'g'))->getWeightInUnit('lb');
    }

    public function calcVolume()
    {
        return DimensionWithUnit::dimensionInUnit($this->height, 'cm')
            * DimensionWithUnit::dimensionInUnit($this->width, 'cm')
            * DimensionWithUnit::dimensionInUnit($this->length, 'cm');
    }

    public function getBillThirdParty()
    {
        $order = $this->order;

        if (!$order->bill_third_party_account || !$order->bill_third_party_postal_code) {
            if ($order->type == BulkOutboundOrder::TYPE_BILL_TO_THIRD) {
                throw new LogicException('bill third party account required.');
            }
            return [];
        }

        return [
            'bill_third_party_account' => $order->bill_third_party_account,
            'bill_third_party_postal_code' => $order->bill_third_party_postal_code,
        ];
    }

    public function getWarehouseId()
    {
        return $this->warehouse_id;
    }

    public function getOrderType()
    {
        return BulkOutboundOrder::class;
    }

    public function getOrderId()
    {
        return $this->order->orderId;
    }

    public function isSigcon()
    {
        return false;
    }
}
