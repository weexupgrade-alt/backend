<?php

/**
 * Created by PhpStorm.
 * User: chareice
 * Date: 21/7/17
 * Time: 下午7:07
 */

namespace App;

use App\Exceptions\LogicException;

class TransferOrderDeliveryBoxShippingAdapter implements ShippingOrderInterface
{
    protected OutboundOrder $order;

    public $box;
    protected $channel;

    public $id;
    public $orderId;
    public $warehouse_id;
    public $weight;
    public $user_id;
    public $is_transport;
    public $order_type;
    public $label_md5;

    // TODO 2021-04-14 有包材时用包材的长宽高，没包材时固定传1in*1in*1in
    public $length = null;
    public $width = null;
    public $height = null;
    public $total_volume = null;
    public $actual_weight = null;

    public function __construct($box, $channel)
    {
        $this->box = $box;
        $this->order = $box->order()->withTrashed()->first();
        $this->id = $box->id;
        $this->label_md5 = $box->label_md5 ?? '';

        if ($this->order->isNotTransfer()) {
            throw new \LogicException(Helper::trans('bulk-outbound-order-delivery-box-shipping-adapter.construct.not-supported-operation', [
                'order_type' => $this->order->order_type
            ]));
        }
        $this->channel = $channel;

        $this->tracking_no = $box->tracking_no;

        $this->weight = $box->weight;
        $this->orderId = $this->order->orderId . $box->id;
        $this->warehouse_id = $this->order->warehouse_id;
        $this->user_id = $this->order->user_id;
        $this->is_transport = $this->order->is_transport;
        $this->order_type = $this->order->order_type;

        // PackingMaterial数据表取出的包材长宽高的单位都是cm
        // 大宗箱子尺寸单位都是cm
        $packingMaterial = $box->packingMaterial;

        // 2022-12-01 尺寸从 in 改为 cm，尺寸固定 61.0 * 45.7 * 40.6：尺寸转换通过已有程序：
        if ($this->is_transport) {
            $this->height = 40.6;
            $this->width = 45.7;
            $this->length = 61.0;
            $this->total_volume = $this->height * $this->width * $this->length;
        } elseif ($packingMaterial) {
            $this->height = $packingMaterial->height;
            $this->width = $packingMaterial->width;
            $this->length = $packingMaterial->length;
            $this->total_volume = $this->height * $this->width * $this->length;
        } else { // 非转运、未选择包材的订单装箱，长、宽取装箱产品中长、宽参数的最大值，高取所有装箱产品高度总和
            $dimensions = ShippingOrder::getDimensions($this->box);
            $this->height = $dimensions['height'];
            $this->width = $dimensions['width'];
            $this->length = $dimensions['length'];
            $this->total_volume = ShippingOrder::getTotalVolume($this->box);
        }
    }

    public function shipFromAddress()
    {
        $warehouseId = $this->getWarehouseId();
        $shipFrom = $this->order->ship_from;
        $user = $this->order->user;

        if ($shipFrom && !empty($shipFrom['contact_name']) && !empty($shipFrom['phone'])) {
            return (object) OrderAddress::custom($user, $shipFrom, $warehouseId);
        }

        return (object) OrderAddress::warehouse($user, $warehouseId);
    }

    public function shipToAddress()
    {
        return $this->order->shipTo;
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
            $this->order->reference_1 ?? 'N/A',
            $this->order->reference_2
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


    public function calcVolume()
    {
        return $this->height * $this->width * $this->length;
    }

    public function getBillThirdParty()
    {
        $order = $this->order;

        if (!$order->bill_third_party_account || !$order->bill_third_party_postal_code) {
            if ($order->order_type == OutboundOrder::TYPE_BILL_TO_THIRD) {
                throw new LogicException(Helper::trans('shipping-channel.common.bill-third-party-account-required'));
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
        return OutboundOrder::class;
    }

    public function getOrderId()
    {
        return $this->order->orderId;
    }

    public function isSigcon()
    {
        return false;
    }

    public function getWeight()
    {
        return $this->weight;
    }

    public function getLength()
    {
        return $this->length;
    }

    public function getWidth()
    {
        return $this->width;
    }

    public function getHeight()
    {
        return $this->height;
    }

    public function getActualWeight()
    {
        return $this->actual_weight;
    }

    public function totalVolume()
    {
        return $this->total_volume;
    }
}
