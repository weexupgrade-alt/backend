<?php

namespace App\Http\Controllers\Api\V3\Services;

use App\OrderAddress;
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
    public $actual_weight;
    /**
     * @var mixed
     */
    public $countryCode;

    public $postalCode;
    /**
     * @var mixed
     */
    public $channel;
    /**
     * @var mixed
     */
    private $state;

    public $user_id;
    public $warehouseId;
    public $total_volume;
    public function __construct($weight, $width, $height, $length, $postalCode, $countryCode, $state, $channel, $warehouseId)
    {
        $this->weight = $weight;
        $this->width = $width;
        $this->height = $height;
        $this->length = $length;
        $this->total_volume = $height * $width * $length;
        $this->postalCode = $postalCode;
        $this->channel = $channel;

        $this->orderId = 'faker id';
        $this->state = $state;
        $this->countryCode = $countryCode;
        $this->user_id = 'fakes user id';
        $this->warehouseId = $warehouseId;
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
        return 1;
    }

    public function getWarehouseId()
    {
        return $this->warehouseId ?? 1;
    }

    public function getBillThirdParty()
    {
        return [];
    }

    public function getOrderType()
    {
        return null;
    }

    public function getOrderId()
    {
        return $this->orderId;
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
