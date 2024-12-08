<?php

namespace App\Services\InterfaceV3;

use App\OrderAddress;
use App\OutboundOrder;
use App\ShippingOrderInterface;
use Illuminate\Support\Facades\Auth;

class EmptyOrderAdapter implements ShippingOrderInterface
{
    public $id = null;
    public $orderId = null;
    public $weight;
    public $width;
    public $height;
    public $length;
    /**
     * @var
     */
    public $countryCode;

    public $postalCode;
    /**
     * @var
     */
    public $channel;
    /**
     * @var
     */
    private $state;

    public $user_id;
    public $warehouseId;
    public $total_volume;

    public function __construct($weight, $width, $height, $length, $postalCode, $countryCode, $state, $channel)
    {
        $this->weight = $weight;
        $this->width = $width;
        $this->height = $height;
        $this->length = $length;
        $this->postalCode = $postalCode;
        $this->channel = $channel;

        $this->state = $state;
        $this->countryCode = $countryCode;
        $this->user_id = 'fakes user id';
    }

    public function shipFromAddress()
    {
        return (object) OrderAddress::warehouse(Auth::user());
    }

    public function shipToAddress()
    {
        $obj = (object) OrderAddress::warehouse(Auth::user());
        $obj->postal_code = $this->postalCode;
        $obj->state = $this->state;
        $obj->country = $this->countryCode;
        return $obj;
    }

    public function getShippingChannel()
    {
        return $this->channel;
    }

    public function getShippingChannelMeta()
    {
        return [];
    }

    public function shipItems()
    {
        return [];
    }

    public function references()
    {
        return [];
    }

    public function weightG()
    {
        return $this->weight;
    }

    public function itemsWeight()
    {
        // TODO: Implement itemsWeight() method.
    }

    public function calcVolume()
    {
        return 0;
    }

    public function getWarehouseId()
    {
        return 1;
    }

    public function getBillThirdParty()
    {
        return [];
    }

    public function getOrderType()
    {
        return OutboundOrder::TYPE_OUTBOUND_ORDER;
    }

    public function getOrderId()
    {
        return 'fake-id';
    }

    public function isSigcon()
    {
        return false;
    }
}
