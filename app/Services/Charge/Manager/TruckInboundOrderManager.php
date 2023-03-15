<?php

namespace App\Services\Charge\Manager;

use App\Models\TruckInboundOrder;

class TruckInboundOrderManager extends TruckServiceManager
{
    protected $message_head = '卡车库内操作单扣费';
    public function __construct(TruckInboundOrder $inbound_order)
    {
        $this->chargeable = $inbound_order;
    }
    public function getChargeTable(): array
    {
        return $this->chargeable->getChargeTable();
    }
}
