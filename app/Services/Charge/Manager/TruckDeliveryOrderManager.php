<?php

namespace App\Services\Charge\Manager;

use App\User;
use App\Models\TruckDeliveryOrder;

class TruckDeliveryOrderManager extends TruckServiceManager
{
    protected $message_head = '卡车送货单扣费';

    public function __construct(TruckDeliveryOrder $delivery_order)
    {
        $this->chargeable = $delivery_order;
    }
    public function getChargeTable(): array
    {
        return $this->chargeable->chargeTable ?? [];
    }
    public function getChargeOwner()
    {
        return User::find($this->chargeable->userId);
    }
}
