<?php

namespace App\Services\Charge\Manager;

use App\WeightConverter;
use App\Services\Charge\ChargeItem;

class BulkOverstockOrderManager extends BulkOutboundOrderManager
{
    public function chargeItemsAtOnce()
    {
        return collect([
            $this->getHandleCharge(),
        ])->filter(function ($item, $key) {
            return $item && $item->base() > 0;
        })->toArray();
    }

    public function getHandleCharge()
    {
        $charge = 0;

        foreach ($this->chargeable->deliveryBoxes() as $box) {
            $charge += 2.5;

            $weight = $box->calculateBoxTotalWeight();
            $weight = (new WeightConverter($weight, 'g'))->getWeightInUnit('lb');

            // 每个tracking实重小于等于25lb时，收费$2.5；实重大于25lb后，每额外10lb，增收$0.5
            if ($weight > 25) {
                $charge += ceil(($weight - 25) / 10) * 0.5;
            }
        }

        $discount = $this->getProcessingChargeDiscount();
        $operator = $discount > 0 ? "+"  : "-";
        $discount = $discount !== null ? abs($discount) : null;
        $discount = $discount * $this->chargeable->deliveryBoxes()->count();

        return new ChargeItem(static::CHARGE_NAME_HANDLE, $charge, [
            'discount' => [
                'value' => $discount,
                'operator' => $operator
            ]
        ]);
    }
}
