<?php

namespace App\Services\Business\Charge\Manager;

use App\Models\TruckDeliveryOrder;
use App\User;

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
