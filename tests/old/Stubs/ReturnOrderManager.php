<?php

namespace Tests\Stubs;

use App\Jobs\Charge\CompareChargeJob;
use App\ReturnOrder;
use App\Services\Business\Charge\ChargeItem;
use App\Services\Internal\UserPanel\UserPanelService;
use App\Services\Business\Charge\Manager\ReturnOrderManager as OriginManager;

class ReturnOrderManager extends OriginManager
{
    public function chargeItemsAtOnce()
    {
        return collect(
            [
                $this->getShippingCharge(),
                $this->getFuelCharge(),
                $this->getHandleCharge(),
                $this->getOverLongPrice(),
                $this->getOverWeightPrice(),
                $this->getOverLargePrice(),
                $this->getBusySeasonCharge(),
            ]
        )->filter(function ($item, $key) {
            return $item && $item->base() > 0;
        })->toArray();
    }
}
