<?php

namespace App\Services\Charge\Manager;

use App\Models\TruckOutboundOrder;

class TruckOutboundOrderManager extends TruckServiceManager
{
    protected $message_head = '卡车操作条目扣费';
    public function __construct(TruckOutboundOrder $outbound_order)
    {
        $this->chargeable = $outbound_order;
    }
    public function getChargeTable(): array
    {
        return $this->chargeable->charge_table ?? [];
    }
}
