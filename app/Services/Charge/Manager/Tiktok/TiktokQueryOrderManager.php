<?php

namespace App\Services\Charge\Manager\Tiktok;

use App\Models\Tiktok\TiktokQueryOrder;
use App\Services\Charge\Manager\OutboundOrderManager;

class TiktokQueryOrderManager extends OutboundOrderManager
{
    public function __construct(TiktokQueryOrder $shippingOrder)
    {
        $this->chargeable = $shippingOrder;
    }
}
