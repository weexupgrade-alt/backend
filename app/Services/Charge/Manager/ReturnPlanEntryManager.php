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
            $this->getInboundFirstCharge()
        ])->filter(function ($item, $key) {
            return $item && $item->base() > 0;
        })->toArray();
    }

    public function executeChargeAtOnce()
    {
        $totalPrice = $this->totalPrice();
        $message = $this->chargeable->entryId . '退仓优先入库费用';

        return $this->executeAtomicCharge($totalPrice, $message);
    }

    public function getInboundFirstChargeDiscount()
    {
        return $this->chargeable->user->getDiscount('', 'return_plan_entry_inbound_first_charge_discount');
    }

    public function getInboundFirstCharge()
    {
        $pricePerItem = 0.2;
        $charge = 0;
        $discount = 0;

        $discountPerItem = $this->getInboundFirstChargeDiscount();
        $operator = $discountPerItem > 0 ? "+"  : "-";
        $discountPerItem = $discountPerItem !== null ? abs($discountPerItem) : null;

        foreach ($this->chargeable->items as $item) {
            $charge += $pricePerItem * $item->count;
            $discount += $discountPerItem * $item->count;
        }

        return new ChargeItem(static::CHARGE_NAME_INBOUND_FIRST, $charge, [
            'discount' => [
                'value' => $discount,
                'operator' => $operator
            ]
        ]);
    }
}
