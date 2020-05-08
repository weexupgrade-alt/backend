<?php

namespace App\Services\Charge\Manager;

use App\User;
use App\UserBill;
use App\ReturnPlanEntryBox;
use App\Services\Charge\ChargeItem;

class ReturnPlanEntryBoxManager extends ChargeManager
{
    public function __construct(ReturnPlanEntryBox $entryBox)
    {
        $this->chargeable = $entryBox;
        $this->chargeable->user_id = $this->chargeable->entry->user_id;
    }

    public function chargeItemsAtOnce()
    {
        return collect([
            $this->getCategoryCharge()
        ])->filter(function ($item, $key) {
            return $item && $item->base() > 0;
        })->toArray();
    }

    public function executeChargeAtOnce()
    {
        $totalPrice = $this->totalPrice();
        $message = $this->chargeable->trackingNumber . '退仓入仓费用';

        return $this->executeAtomicCharge($totalPrice, $message);
    }

    public function createUserBillAtOnce()
    {
        $totalPrice = $this->totalPrice();
        $entryId = $this->chargeable->entry->entryId;
        $message = '退仓订单号' . $entryId . '中包含' . $this->meta['skuCount'] . '种SKU，收取上架处理费用' . $totalPrice;

        UserBill::create([
            'user_id' => $this->getChargeOwner()->id,
            'order_id' => $this->chargeable->entry_id,
            'remark' => $message,
            'amount' => $totalPrice
        ]);
    }

    public function getCategoryCharge()
    {
        $base = 0;
        $increasePerCategory = 0.05;
        $totalPrice = 0;

        // 品类数小于gateCount不计费
        $gateCount = $this->chargeable->entry->is_truck ? 10 : 2;

        $items = $this->chargeable->items;

        // 合并异常条码
        if ($this->chargeable->unExistsBarcodes) {
            $unExistsBarcodes = collect($this->chargeable->unExistsBarcodes)
                ->map(function ($item, $key) {
                    return (object) $item;
                });
            $items = collect(array_merge($items->all(), $unExistsBarcodes->all()));
        }

        $this->meta['skuCount'] = $items->count();

        if ($items->count() <= $gateCount) {
            return null;
        }

        $items = $items->sortByDesc('count')->slice($gateCount);

        foreach ($items as $item) {
            $base += $increasePerCategory;
            $totalPrice += $base * $item->count;
        }

        return new ChargeItem(static::CHARGE_NAME_CATEGORY, $totalPrice);
    }
}
