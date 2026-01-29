<?php

namespace App\Services\Business\Charge\Manager;

use App\Commodity;
use App\Helper;
use App\Services\Business\Charge\ChargeItem;
use App\Warehouse;

/**
 * @deprecated
 */
class CommodityManager extends BulkCommodityManager
{
    public function __construct(Commodity $commodity)
    {
        $this->chargeable = $commodity;
    }

    public function chargeItemsMutiple()
    {
        Helper::deprecatedLog("CommodityManager::chargeItemsMutiple");
        return collect([
            $this->getChangeBarcodeCharge(),
        ])->filter(function ($item, $key) {
            return $item && $item->base() > 0;
        })->toArray();
    }

    public function executeChargeMutiple($force = false)
    {
        Helper::deprecatedLog("CommodityManager::executeChargeMutiple");
        $totalPrice = $this->totalPrice();
        $message = "Common to Bulk, SKU: {$this->chargeable->SKU}, Count: {$this->chargeable->transferCount}";
        return $this->executeAtomicCharge($totalPrice, $message, null, null, null, $force);
    }

    public function getChangeBarcodeCharge()
    {
        Helper::deprecatedLog("CommodityManager::getChangeBarcodeCharge");
        $currencyMoney = Helper::getCurrencyData([
            Warehouse::CURRENCY_USD => 0.3,
            Warehouse::CURRENCY_CAD => 0.4,
        ], $this->chargeable->currency);

        $discount = $this->chargeable->getChangeBarcodeDiscount($this->getMetaWithKey('warehouse_id'));
        $charge = $currencyMoney * $this->chargeable->transferCount;

        return new ChargeItem(static::getChargeName('CHARGE_NAME_CHANGE_BARCODE'), $charge, [
            'discount' => [
                'value' => $discount,
                'operator' => "*"
            ]
        ]);
    }
}
