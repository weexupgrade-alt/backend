<?php

namespace App\Services\Business\Charge\Manager\ChargeCalculator;

use App\Models\ChargeCalculator\ChargeCalculatorQueryOrder;
use App\Services\Business\Charge\Manager\OutboundOrderManager;

class ChargeCalculatorOrderManager extends OutboundOrderManager
{
    public function __construct(ChargeCalculatorQueryOrder $shippingOrder)
    {
        $this->chargeable = $shippingOrder;
    }
}
