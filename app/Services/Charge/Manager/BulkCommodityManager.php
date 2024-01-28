<?php

namespace App\Services\Charge\Manager;

use App\BulkCommodity;
use App\Helper;
use App\Services\Charge\ChargeItem;
use App\Warehouse;

class BulkCommodityManager extends ChargeManager
{
    public function __construct(BulkCommodity $bulkCommodity)
    {
        $this->chargeable = $bulkCommodity;
    }

    public function chargeItemsAtOnce()
    {
        return collect([
            $this->getDiscardCharge(),
        ])->filter(function ($item, $key) {
            return $item && $item->base() > 0;
        })->toArray();
    }

    public function executeChargeAtOnce($force = false)
    {
        $totalPrice = $this->totalPrice();
        $message = '销毁' . $this->chargeable->transferCount . '个' . $this->chargeable->barCode . '，处理费用' . $totalPrice;
        return $this->executeAtomicCharge($totalPrice, $message, null, null, null, $force);
    }

    public function chargeItemsMutiple()
    {
        return collect([
            $this->getChangeBarcodeCharge(),
        ])->filter(function ($item, $key) {
            return $item && $item->base() > 0;
        })->toArray();
    }

    public function executeChargeMutiple($force = false)
    {
        $totalPrice = $this->totalPrice();
        $message = "Bulk to Common, SKU: {$this->chargeable->SKU}, Count: {$this->chargeable->transferCount}";
        return $this->executeAtomicCharge($totalPrice, $message, null, null, null, $force);
    }

    public function getChangeBarcodeCharge()
    {
        $currencyMoney = Helper::getCurrencyData([
            Warehouse::CURRENCY_USD => 0.3,
            Warehouse::CURRENCY_CAD => 0.4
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

    public function getDiscardCharge()
    {
        $size = $this->chargeable->height + $this->chargeable->length + $this->chargeable->width;
        $weight = $this->chargeable->weight;
        $hasBattery = $this->chargeable->hasBattery;

        $sizePrice = 0;
        if ($size < 75) {
            $sizePrice =  Helper::getCurrencyData([
                Warehouse::CURRENCY_USD => 0.1,
                Warehouse::CURRENCY_CAD => 0,
            ], $this->chargeable->currency);
        } elseif ($size >= 75 && $size <= 130) {
            $sizePrice =  Helper::getCurrencyData([
                Warehouse::CURRENCY_USD => 0.3,
                Warehouse::CURRENCY_CAD => 0,
            ], $this->chargeable->currency);
        } elseif ($size > 130) {
            $sizePrice =  Helper::getCurrencyData([
                Warehouse::CURRENCY_USD => 2,
                Warehouse::CURRENCY_CAD => 0,
            ], $this->chargeable->currency);
        }

        $weightPrice = 0;
        if ($weight <= 6800 && $hasBattery) {
            $weightPrice = Helper::getCurrencyData([
                Warehouse::CURRENCY_USD => 0.5,
                Warehouse::CURRENCY_CAD => 0,
            ], $this->chargeable->currency);
        }

        if (6800 < $weight && $weight <= 13600) {
            $weightPrice = Helper::getCurrencyData([
                Warehouse::CURRENCY_USD => 0.2,
                Warehouse::CURRENCY_CAD => 0,
            ], $this->chargeable->currency);

            if ($hasBattery) {
                $weightPrice = Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 0.2 + 1,
                    Warehouse::CURRENCY_CAD => 0,
                ], $this->chargeable->currency);
            }
        } elseif (13600 < $weight && $weight <= 22670) {
            $weightPrice = Helper::getCurrencyData([
                Warehouse::CURRENCY_USD => 0.5,
                Warehouse::CURRENCY_CAD => 0,
            ], $this->chargeable->currency);

            if ($hasBattery) {
                $weightPrice = Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 0.5 + 1.5,
                    Warehouse::CURRENCY_CAD => 0,
                ], $this->chargeable->currency);
            }
        } elseif (22670 < $weight && $weight <= 31750) {
            $weightPrice = Helper::getCurrencyData([
                Warehouse::CURRENCY_USD => 1,
                Warehouse::CURRENCY_CAD => 0,
            ], $this->chargeable->currency);

            if ($hasBattery) {
                $weightPrice = Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 1 + 2,
                    Warehouse::CURRENCY_CAD => 0,
                ], $this->chargeable->currency);
            }
        } elseif ($weight > 31750) {
            $weightPrice = Helper::getCurrencyData([
                Warehouse::CURRENCY_USD => 5,
                Warehouse::CURRENCY_CAD => 0,
            ], $this->chargeable->currency);

            if ($hasBattery) {
                $weightPrice = Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 5 + 10,
                    Warehouse::CURRENCY_CAD => 0,
                ], $this->chargeable->currency);
            }
        }

        $usdCharge = ($sizePrice + $weightPrice) * $this->chargeable->transferCount;

        // 以上是美元计费
        // 一下是加元计费
        $cadCharge = 0;
        if ($size <= 76) {
            $cadCharge =  Helper::getCurrencyData([
                Warehouse::CURRENCY_USD => 0,
                Warehouse::CURRENCY_CAD => 0.6,
            ], $this->chargeable->currency);
        } elseif ($size > 76 && $size <= 132) {
            $cadCharge =  Helper::getCurrencyData([
                Warehouse::CURRENCY_USD => 0,
                Warehouse::CURRENCY_CAD => 1.2,
            ], $this->chargeable->currency);
        } elseif ($size >= 132) {
            $cadCharge =  Helper::getCurrencyData([
                Warehouse::CURRENCY_USD => 0,
                Warehouse::CURRENCY_CAD => 3.5,
            ], $this->chargeable->currency);
        }

        $cadCharge = $cadCharge * $this->chargeable->transferCount;

        // 归拢加币美元计费
        $charge = Helper::getCurrencyData([
            Warehouse::CURRENCY_USD => $usdCharge,
            Warehouse::CURRENCY_CAD => $cadCharge,
        ], $this->chargeable->currency);
        return new ChargeItem(static::getChargeName('CHARGE_NAME_DISCARD'), $charge);
    }
}
