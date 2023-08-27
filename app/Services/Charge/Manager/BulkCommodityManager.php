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

    public function executeChargeAtOnce()
    {
        $totalPrice = $this->totalPrice();
        $message = '销毁' . $this->chargeable->transferCount . '个' . $this->chargeable->barCode . '，处理费用' . $totalPrice;
        return $this->executeAtomicCharge($totalPrice, $message);
    }

    public function chargeItemsMutiple()
    {
        return collect([
            $this->getChangeBarcodeCharge(),
        ])->filter(function ($item, $key) {
            return $item && $item->base() > 0;
        })->toArray();
    }

    public function executeChargeMutiple()
    {
        $totalPrice = $this->totalPrice();
        $message = "Bulk to Common, SKU: {$this->chargeable->SKU}, Count: {$this->chargeable->transferCount}";
        return $this->executeAtomicCharge($totalPrice, $message);
    }

    public function getChangeBarcodeCharge()
    {
        $currencyMoney = Helper::getCurrencyData([
            Warehouse::CURRENCY_USD => 0.3,
            Warehouse::CURRENCY_CAD => 0.4
        ], $this->chargeable->currency);

        $charge = $currencyMoney * $this->chargeable->transferCount;
        return new ChargeItem(static::getChargeName('CHARGE_NAME_CHANGE_BARCODE'), $charge);
    }

    public function getDiscardCharge()
    {
        $size = $this->chargeable->height + $this->chargeable->length + $this->chargeable->width;
        $weight = $this->chargeable->weight;
        $hasBattery = $this->chargeable->hasBattery;

        // TODO: 加币费用未确认
        $sizePrice = 0;
        if ($size < 75) {
            $sizePrice =  Helper::getCurrencyData([
                Warehouse::CURRENCY_USD => 0.1,
                Warehouse::CURRENCY_CAD => 0.2,
            ], $this->chargeable->currency);
        } elseif ($size >= 75 && $size <= 130) {
            $sizePrice =  Helper::getCurrencyData([
                Warehouse::CURRENCY_USD => 0.3,
                Warehouse::CURRENCY_CAD => 0.6,
            ], $this->chargeable->currency);
        } elseif ($size > 130) {
            $sizePrice =  Helper::getCurrencyData([
                Warehouse::CURRENCY_USD => 2,
                Warehouse::CURRENCY_CAD => 4,
            ], $this->chargeable->currency);
        }

        $weightPrice = 0;
        if ($weight <= 6800 && $hasBattery) {
            $weightPrice = Helper::getCurrencyData([
                Warehouse::CURRENCY_USD => 0.5,
                Warehouse::CURRENCY_CAD => 1,
            ], $this->chargeable->currency);
        }

        if (6800 < $weight && $weight <= 13600) {
            if ($hasBattery) {
                $weightPrice = Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 0.2 + 1,
                    Warehouse::CURRENCY_CAD => 2.4,
                ], $this->chargeable->currency);
            }

            $weightPrice = Helper::getCurrencyData([
                Warehouse::CURRENCY_USD => 0.2,
                Warehouse::CURRENCY_CAD => 0.4,
            ], $this->chargeable->currency);
        } elseif (13600 < $weight && $weight <= 22670) {
            if ($hasBattery) {
                $weightPrice = Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 0.5 + 1.5,
                    Warehouse::CURRENCY_CAD => 4,
                ], $this->chargeable->currency);
            }

            $weightPrice = Helper::getCurrencyData([
                Warehouse::CURRENCY_USD => 0.5,
                Warehouse::CURRENCY_CAD => 1,
            ], $this->chargeable->currency);
        } elseif (22670 < $weight && $weight <= 31750) {
            if ($hasBattery) {
                $weightPrice = Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 1 + 2,
                    Warehouse::CURRENCY_CAD => 6,
                ], $this->chargeable->currency);
            }

            $weightPrice = Helper::getCurrencyData([
                Warehouse::CURRENCY_USD => 1,
                Warehouse::CURRENCY_CAD => 2,
            ], $this->chargeable->currency);
        } elseif ($weight > 31750) {
            if ($hasBattery) {
                $weightPrice = Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 5 + 10,
                    Warehouse::CURRENCY_CAD => 30,
                ], $this->chargeable->currency);
            }

            $weightPrice = Helper::getCurrencyData([
                Warehouse::CURRENCY_USD => 5,
                Warehouse::CURRENCY_CAD => 10,
            ], $this->chargeable->currency);
        }

        $charge = ($sizePrice + $weightPrice) * $this->chargeable->transferCount;

        return new ChargeItem(static::getChargeName('CHARGE_NAME_DISCARD'), $charge);
    }
}
