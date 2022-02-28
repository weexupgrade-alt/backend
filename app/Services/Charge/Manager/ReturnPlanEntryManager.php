<?php

namespace App\Services\Charge\Manager;

use App\ReturnPlanEntry;
use App\Services\Charge\ChargeItem;

class ReturnPlanEntryManager extends ChargeManager
{
    public function __construct(ReturnPlanEntry $entry)
    {
        $this->chargeable = $entry;
    }

    public function chargeItemsAtOnce()
    {
        return collect([
            $this->getInboundFirstCharge(),
            $this->getCheckCharge(),
        ])->filter(function ($item, $key) {
            return $item && $item->base() > 0;
        })->toArray();
    }

    public function executeChargeAtOnce()
    {
        $totalPrice = $this->totalPrice();
        $message = $this->chargeable->entryId . '费用';

        return $this->executeAtomicCharge($totalPrice, $message);
    }

    public function getInboundFirstCharge()
    {
        if (!isset($this->meta['is_inbound_first']) || !$this->meta['is_inbound_first']) {
            return null;
        }

        $pricePerItem = 0.2;
        $charge = 0;

        foreach ($this->chargeable->items as $item) {
            $charge += $pricePerItem * $item->count;
        }

        return new ChargeItem(static::CHARGE_NAME_INBOUND_FIRST, $charge);
    }

    public function getCheckCharge()
    {
        $pricePerItem = 0.3;
        $charge = 0;

        $items = $this->chargeable->items()->get();

        foreach ($items as $item) {
            $charge += $pricePerItem * $item->count;
        }

        return new ChargeItem(static::CHARGE_NAME_CHECK, $charge);
    }
}
