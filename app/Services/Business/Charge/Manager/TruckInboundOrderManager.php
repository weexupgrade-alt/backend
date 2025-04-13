<?php

namespace App\Services\Business\Charge\Manager;

use App\Models\TruckInboundOrder;

class TruckInboundOrderManager extends TruckServiceManager
{
    protected $messageHead = '卡车库内操作单扣费';
    public function __construct(TruckInboundOrder $inbound)
    {
        $this->chargeable = $inbound;
    }
    public function getChargeTable(): array
    {
        return $this->chargeable->getChargeTable();
    }
}
