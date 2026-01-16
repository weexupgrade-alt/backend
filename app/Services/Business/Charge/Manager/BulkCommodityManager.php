<?php

namespace App\Services\Business\Charge\Manager;

use App\Commodity;
use App\Helper;
use App\Services\Business\Charge\ChargeItem;
use App\Services\Internal\UserPanel\UserPanelService;
use App\Warehouse;

// @codingStandardsIgnoreStart
class BulkCommodityManager extends ChargeManager
{
    public const PACKAGE_NAME_DISCARD_COMMODITY = 'discard_commodity';

    public function __construct(Commodity $bulkCommodity)
    {
        $this->chargeable = $bulkCommodity;
    }

    public function chargeItemsAtOnceParallel()
    {
        return collect([
            $this->getDiscardCharge(),
        ])->filter(function ($item, $key) {
            return $item && $item->base() > 0;
        })->toArray();
    }

    public function chargeItemsAtOnce()
    {
        $service = app('user_panel');

        // 计费需要计算的额外参数
        $extraParam = [
            'length' => $this->chargeable->length,
            'width' => $this->chargeable->width,
            'height' => $this->chargeable->height,
            'weight' => $this->chargeable->weight,
            'has_battery' => $this->chargeable->hasBattery,
            'transfer_count' => $this->chargeable->transferCount,
            'chargeable_id' => (string)$this->chargeable->id,
            'chargeable_class' => get_class($this->chargeable),
        ];
        return $service->getChargePackages(
            self::PACKAGE_NAME_DISCARD_COMMODITY,
            UserPanelService::PACKAGE_TYPE_DISCARD_COMMODITY,
            UserPanelService::CHARGE_TYPE_AT_ONCE,
            $this->chargeable->currency,
            $this->chargeable->user_id,
            $this->getMetaWithKey('warehouse_id'),
            $extraParam
        );
    }

    public function doChargeSuccess()
    {
        $this->comparePriceTables();
    }

    public function executeChargeAtOnce($force = false)
    {
        $totalPrice = $this->totalPrice();
        // @codingStandardsIgnoreLine
        $message = '销毁' . $this->chargeable->transferCount . '个' . $this->chargeable->barCode . '，处理费用' . $totalPrice;
        $meta['eng_message'] = 'Disposal of ' . $this->chargeable->transferCount . ' Unit SKU ' . $this->chargeable->barCode . ', Disposal Fee ' . $totalPrice;
        return $this->executeAtomicCharge($totalPrice, $message, null, null, $meta, $force);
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
        $volume = $this->chargeable->height * $this->chargeable->length * $this->chargeable->width;
        $weight = $this->chargeable->weight;
        $volumeWeight = Helper::getVolumeWeight($volume, 6000);
        $chargeWeight = max($volumeWeight, $weight);
        $hasBattery = $this->chargeable->hasBattery;

        // 1. 去掉尺寸计费
        // 2. 计费重: 体积/6 和 产品重量比较取最大值
        // 3. 弃置费:
        //      计费重 <= 5KG = 0.5
        //      计费重 > 5KG = $0.5 + $0.3/KG（KG向上取整)
        // 4. 如果有电池：弃置费 = 基础弃置费 * 2
        $weightPrice = 0;
        if ($chargeWeight <= 5000) {
            $weightPrice = 0.5;
        } elseif ($chargeWeight > 5000) {
            $weightPrice = 0.5 + ceil($chargeWeight / 1000) * 0.3;
        }

        if ($hasBattery) {
            $weightPrice = $weightPrice * 2;
        }

        $weightPrice = Helper::getCurrencyData([
            Warehouse::CURRENCY_USD => $weightPrice,
            Warehouse::CURRENCY_CAD => 0,
        ], $this->chargeable->currency);

        $usdCharge = round($weightPrice * $this->chargeable->transferCount, 2);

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
// @codingStandardsIgnoreEnd
