<?php

namespace App\Services\Charge\Manager\WarehouseEntry\Official;

use App\Helper;
use App\Services\Charge\ChargeItem;
use App\Services\Charge\Manager\ChargeManager;
use App\Services\UserPanel\UserPanelService;
use App\MessageHelper;
use App\Warehouse;
use App\WarehouseEntry;

class UnloadingFullManager extends ChargeManager
{
    protected $chargesMap = [];
    protected $containerStandard = null;
    protected $chargeClass = null;

    public function __construct(WarehouseEntry $entry)
    {
        $this->chargesMap = [
            static::getChargeName('CHARGE_NAME_UNLOADING') => [
                '20GP' => Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 0,
                    Warehouse::CURRENCY_CAD => 400,
                ], $entry->currency),
                '40GP' => Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 0,
                    Warehouse::CURRENCY_CAD => 600,
                ], $entry->currency),
                '40HQ' => Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 0,
                    Warehouse::CURRENCY_CAD => 650,
                ], $entry->currency),
                '45HQ' => Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 0,
                    Warehouse::CURRENCY_CAD => 700,
                ], $entry->currency),
            ],
            static::getChargeName('CHARGE_NAME_LIVE_UNLOADING') => [
                '20GP' => Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 50.00,
                    Warehouse::CURRENCY_CAD => 200.00,
                ], $entry->currency),
                '40GP' => Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 100.00,
                    Warehouse::CURRENCY_CAD => 300.00,
                ], $entry->currency),
                '40HQ' => Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 100.00,
                    Warehouse::CURRENCY_CAD => 325.00,
                ], $entry->currency),
                '45HQ' => Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 150.00,
                    Warehouse::CURRENCY_CAD => 350.00,
                ], $entry->currency),
            ],
            // 某规格的箱子，其分箱数大于某数，收对应费用
            static::getChargeName('CHARGE_NAME_UNLOADING_BOXES') => [
                '20GP' => Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 500,
                    Warehouse::CURRENCY_CAD => 250,
                ], $entry->currency),
                '40GP' => Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 750,
                    Warehouse::CURRENCY_CAD => 650
                ], $entry->currency),
                '40HQ' => Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 750,
                    Warehouse::CURRENCY_CAD => 650
                ], $entry->currency),
                '45HQ' => Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 1000,
                    Warehouse::CURRENCY_CAD => 700
                ], $entry->currency),
            ],
            // 某规格的箱子，其SKU数大于某数，收对应费用
            static::getChargeName('CHARGE_NAME_UNLOADING_SKUS') => [
                '20GP' => Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 25,
                    Warehouse::CURRENCY_CAD => 25,
                ], $entry->currency),
                '40GP' => Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 25,
                    Warehouse::CURRENCY_CAD => 25
                ], $entry->currency),
                '40HQ' => Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 25,
                    Warehouse::CURRENCY_CAD => 25
                ], $entry->currency),
                '45HQ' => Helper::getCurrencyData([
                    Warehouse::CURRENCY_USD => 25,
                    Warehouse::CURRENCY_CAD => 25
                ], $entry->currency),
            ],
        ];
        $this->chargeable = $entry;
        $this->containerStandard = $entry->container_standard;
        $this->chargeClass = UserPanelService::TYPE_COMMON_COMMODITY;
    }

    public function chargeItemsAtOnce()
    {
        return collect([
            $this->getUnloadingCharge(),
            $this->getLiveUnloadingCharge(),
            $this->getUnloadingBoxes(),
            $this->getUnloadingSkus(),
        ])->filter(function ($item, $key) {
            return $item && $item->base() > 0;
        })->toArray();
    }

    public function executeChargeAtOnce($force = false)
    {
        $meta = $this->priceTable();
        $totalPrice = $this->totalPrice();
        $entryId = $this->chargeable->entryId;
        $trackingNumber = $this->chargeable->trackingNumber;
        $message = '头程订单' . $entryId . '扣费, 货柜类型' . $this->containerStandard;
        return $this->executeAtomicCharge($totalPrice, $message, $entryId, $trackingNumber, $meta, $force);
    }

    public function doChargeSuccess()
    {
        // $service = app('user_panel');
        // $commodities = $this->chargeable->items();
        // foreach($commodities as $commodity) {
        //     $service->writeProductLog(
        //         $this->getChargeOwner(),
        //         $this->chargeable->warehouse_id,
        //         $commodity->id,
        //         get_class($commodity),
        //         "putaway"
        //     );
        // }
    }

    public function getChargeDiscountWithName($chargeName, $operator = '*')
    {
        $service = app('user_panel');
        $discount = floatval($service->getOneDiscount(
            $this->chargeable->user_id,
            $this->chargeable->warehouse_id,
            UserPanelService::getDiscountTypeMap($this->chargeable),
            $chargeName,
            $this->chargeClass,
            UserPanelService::MODE_DEFAULT
        ));
        if ($discount != 0) {
            return ['operator' => $operator, 'value' => $discount];
        }
        return [];
    }

    // TODO 缺折扣
    public function getUnloadingCharge()
    {
        $name = static::getChargeName('CHARGE_NAME_UNLOADING');
        $charges = $this->chargesMap[$name];

        return new ChargeItem($name, $charges[$this->containerStandard]);
    }

    // TODO 缺折扣
    public function getLiveUnloadingCharge()
    {
        if (!$this->chargeable->has_live_unloading_charge) {
            return null;
        }

        $name = static::getChargeName('CHARGE_NAME_LIVE_UNLOADING');
        $charges = $this->chargesMap[$name];

        return new ChargeItem($name, $charges[$this->containerStandard]);
        // 无折扣 https://github.com/zipto/backend-app/issues/3206#issuecomment-2463684493
        // $discount = $this->getChargeDiscountWithName(UserPanelService::NAME_LIVE_UNLOADING, '+');
        // return new ChargeItem($name, $charges[$this->containerStandard], ['discount' => $discount]);
    }


    // TODO 缺折扣
    public function getUnloadingBoxes()
    {
        $name = static::getChargeName('CHARGE_NAME_UNLOADING_BOXES');
        $charges = $this->chargesMap[$name];
        $perBoxCharge = Helper::getCurrencyData([
            Warehouse::CURRENCY_USD => 0.5,
            Warehouse::CURRENCY_CAD => 0.6
        ], $this->chargeable->currency);

        // 20221028 客户82837无卸柜箱数附加费
        if ($this->chargeable->user_id == 82837) {
            $perBoxCharge = 0;
        }

        $maxBoxes = $charges[$this->containerStandard];
        $boxCount = $this->chargeable->boxes()->count();

        if ($boxCount <= $maxBoxes) {
            return null;
        }

        $charge = $perBoxCharge * ($boxCount - $maxBoxes);

        return new ChargeItem($name, $charge);
    }

    // TODO 缺折扣
    public function getUnloadingSkus()
    {
        $name = static::getChargeName('CHARGE_NAME_UNLOADING_SKUS');
        $charges = $this->chargesMap[$name];
        $perSKUCharge = Helper::getCurrencyData([
            Warehouse::CURRENCY_USD => 5,
            Warehouse::CURRENCY_CAD => 6
        ], $this->chargeable->currency);

        $maxSKUs = $charges[$this->containerStandard];

        // 82837（司顺）单柜超过90个SKU后 每超过一个SKU加收5美金清点费
        if ($this->chargeable->user_id == 82837) {
            $maxSKUs = 90;
        }

        $skuCount = $this->chargeable
            ->items()
            ->select('commodity_id')
            ->get()
            ->pluck('commodity_id')
            ->unique()
            ->count();

        if ($skuCount <= $maxSKUs) {
            return null;
        }

        $charge = $perSKUCharge * ($skuCount - $maxSKUs);

        return new ChargeItem($name, $charge);
    }
}
