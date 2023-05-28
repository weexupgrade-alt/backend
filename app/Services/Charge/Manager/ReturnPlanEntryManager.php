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
            $this->getCategoryCharge(),
        ])->filter(function ($item, $key) {
            return $item && $item->base() > 0;
        })->toArray();
    }

    public function executeChargeAtOnce()
    {
        $meta = $this->priceTable();
        $totalPrice = $this->totalPrice();
        $entryId = $this->chargeable->entryId;
        $message = '退仓入库' . $entryId . '扣费';

        return $this->executeAtomicCharge($totalPrice, $message, $entryId, null, $meta);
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

        return new ChargeItem(static::getChargeName('CHARGE_NAME_INBOUND_FIRST'), $charge);
    }

    public function getCheckCharge()
    {
        $pricePerItem = 0.3;
        $charge = 0;

        $items = $this->chargeable->items()->get();

        foreach ($items as $item) {
            $charge += $pricePerItem * $item->count;
        }

        return new ChargeItem(static::getChargeName('CHARGE_NAME_CHECK'), $charge);
    }

    public function getCategoryCharge()
    {
        $perSKUCharge = 0.05;
        $gateCount = 2;
        $charge = 0;

        foreach ($this->chargeable->boxes as $box) {
            $skuCount = $box->items()
                ->select('commodity_id')
                ->get()
                ->pluck('commodity_id')
                ->unique()
                ->count();
            if ($skuCount <= $gateCount) {
                continue;
            }

            // TODO 同箱子的相同SKU总数要合并
            $items = $box->items()->orderBy('count', 'asc')->get();
            $overSKUCount = $skuCount - $gateCount;
            for ($i = 0; $i < $overSKUCount; $i++) {
                $charge += $perSKUCharge * ($i + 1) * $items[$gateCount + $i]->count;
            }
        }

        return new ChargeItem(static::getChargeName('CHARGE_NAME_CATEGORY'), $charge);
    }
}
