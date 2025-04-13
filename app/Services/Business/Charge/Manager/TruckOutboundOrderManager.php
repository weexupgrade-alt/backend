<?php

namespace App\Services\Business\Charge\Manager;

use App\Models\TruckOutboundOrder;

class TruckOutboundOrderManager extends TruckServiceManager
{
    protected $messageHead = '卡车操作条目扣费';
    public function __construct(TruckOutboundOrder $outbound)
    {
        $this->chargeable = $outbound;
    }
    public function getChargeTable(): array
    {
        return $this->chargeable->charge_table ?? [];
    }
}
