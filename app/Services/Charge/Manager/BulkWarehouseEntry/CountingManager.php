<?php

namespace App\Services\Charge\Manager\BulkWarehouseEntry;

use App\Helper;
use App\InboundOrder;
use App\MessageHelper;
use App\Services\Charge\ChargeItem;
use App\Services\Charge\Manager\ChargeManager;
use App\Warehouse;

/**
 * @deprecated
 */
class CountingManager extends ChargeManager
{
    public function __construct(InboundOrder $bulkEntry)
    {
        \App\Helper::deprecatedLog('BulkWarehouseEntry.CountingManager');
        $this->chargeable = $bulkEntry;
    }

    public function chargeItemsAtOnce()
    {
        return collect([
            $this->getCheckCharge(),
        ])->filter(function ($item, $key) {
            return $item && $item->base() > 0;
        })->toArray();
    }

    public function executeChargeAtOnce($force = false)
    {
        $totalPrice = $this->totalPrice();
        $message = '大宗入库清点扣费：' . $totalPrice;
        return $this->executeAtomicCharge($totalPrice, $message, null, null, null, $force);
    }

    public function doChargeSuccess()
    {
        $this->chargeable->count_status = 1;
        $this->chargeable->save();
        MessageHelper::notifyCountRequestCreated($this->chargeable);
    }

    public function getCheckCharge()
    {
        // TODO: 加币费用未确认
        $chargePerItem = Helper::getCurrencyData([
            Warehouse::CURRENCY_USD => 0.1,
            Warehouse::CURRENCY_CAD => 0,
        ], $this->chargeable->currency);

        $charge = 0;

        $items = $this->chargeable->items()->with('commodity')->with('box.entry')
            ->whereHas('box', function ($query) {
                return $query;
            })
            ->whereHas('commodity', function ($query) {
                return $query;
            })
            ->orderBy('id')
            ->get();

        foreach ($items as $key => $item) {
            $charge += $chargePerItem * $item->count;
        }

        return new ChargeItem(static::getChargeName('CHARGE_NAME_CHECK'), $charge);
    }
}
