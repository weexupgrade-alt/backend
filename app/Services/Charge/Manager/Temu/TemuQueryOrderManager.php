<?php

namespace App\Services\Charge\Manager\Temu;

use App\Models\Temu\TemuQueryOrder;
use App\Services\Charge\Manager\OutboundOrderManager;

class TemuQueryOrderManager extends OutboundOrderManager
{
    public function __construct(TemuQueryOrder $shippingOrder)
    {
        $this->chargeable = $shippingOrder;
    }
}
