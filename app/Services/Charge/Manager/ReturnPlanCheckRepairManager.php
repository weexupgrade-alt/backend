<?php

namespace App\Services\Charge\Manager;

use App\UserBill;
use App\ReturnPlanEntryBox;
use App\Services\Charge\ChargeItem;

class ReturnPlanCheckRepairManager extends ChargeManager
{
    public function __construct(ReturnPlanEntryBox $entryBox)
    {
        $this->chargeable = $entryBox;
        $this->chargeable->user_id = $this->chargeable->entry->user_id;
    }

    public function chargeItemsAtOnce()
    {
        return collect([
            $this->getChangeBarcodeCharge()
        ])->filter(function ($item, $key) {
            return $item && $item->base() > 0;
        })->toArray();
    }

    public function executeChargeAtOnce()
    {
        $meta = $this->priceTable();
        $totalPrice = $this->totalPrice();
        $orderId = $this->chargeable->entry->entryId;
        $message = '维修检测' . $orderId . '扣费, Tracking: ' . $this->chargeable->trackingNumber;

        return $this->executeAtomicCharge($totalPrice, $message, $orderId, $meta);
    }

    public function createUserBillAtOnce()
    {
        $totalPrice = $this->totalPrice();
        $orderId = $this->chargeable->entry->entryId;
        $message = '维修检测' . $orderId . '换标费用' . $totalPrice;

        UserBill::create([
            'user_id' => $this->getChargeOwner()->id,
            'order_id' => $this->chargeable->entry_id,
            'remark' => $message,
            'amount' => $totalPrice
        ]);
    }

    public function getTagChargeDiscount()
    {
        return $this->chargeable->entry->user->getDiscount('', 'return_check_repair_tag_charge_discount');
    }

    public function getChangeBarcodeCharge()
    {
        $charge = 0;
        $discount = 0;
        $perTagCharge = 0.3;

        $perDiscount = $this->getTagChargeDiscount();
        $operator = $perDiscount > 0 ? "+"  : "-";
        $perDiscount = $perDiscount !== null ? abs($perDiscount) : null;

        foreach ($this->chargeable->storageTrackings as $tracking) {
            $total = $tracking->items()->sum('mounted_count');
            $charge += $perTagCharge * $total;
            $discount += $perDiscount * $total;
        }

        return new ChargeItem(static::CHARGE_NAME_CHANGE_BARCODE, $charge, [
            'discount' => [
                'value' => $discount,
                'operator' => $operator
            ]
        ]);
    }
}
