<?php

namespace App\Services\Charge\Manager\WarehouseEntry\ThirdParty;

use App\Helper;
use App\Services\Charge\ChargeItem;
use App\Warehouse;
use App\WarehouseEntry;

class UnloadingPartlyManager extends UnloadingFullManager
{
    public function __construct(WarehouseEntry $entry)
    {
        parent::__construct($entry);
        $this->chargeable = $entry;
        $this->containerStandard = $entry->container_standard;
    }

    public function chargeItemsAtOnce()
    {
        return collect([
            $this->getUnloadingCharge(),
            $this->getUnloadingBoxes(),
            $this->getUnloadingSkus(),
        ])->filter(function ($item, $key) {
            return $item && $item->base() > 0;
        })->toArray();
    }

    /**
     * 三方头程 散柜 加币收取卸柜费，5c 一托，美元不收取
     * @return ChargeItem
     */
    public function getUnloadingCharge()
    {
        $name = static::getChargeName('CHARGE_NAME_UNLOADING');
//        $perBoxCharge = Helper::getCurrencyData([
//            Warehouse::CURRENCY_USD => 0,
//            Warehouse::CURRENCY_CAD => 5,
//        ], $this->chargeable->currency);

        // 小包头程 没有卡板字段，但是散托的费用里面有这个逻辑，所以写在了这里，正常来说小包是收不到这个费用的。
        // 所以此处直接返回 0，后续如果小包 新增了 卡板字段，那么这段逻辑应对要启用，前提是沟通好
//        $arrivedTruckCount = !empty($this->chargeable->arrivedTruckCount) ? intval($this->chargeable->arrivedTruckCount) : 0;
//        $charge = $perBoxCharge * $arrivedTruckCount;
        $charge = 0;

        return new ChargeItem($name, $charge);
    }

    // TODO 缺折扣
    public function getUnloadingBoxes()
    {
        $name = static::getChargeName('CHARGE_NAME_UNLOADING_BOXES');

        $charge = 0;
        // 加币要收这个费用
//        $charges = $this->chargesMap[$name];
//        $perBoxCharge = Helper::getCurrencyData([
//            Warehouse::CURRENCY_USD => 0,
//            Warehouse::CURRENCY_CAD => 0.6
//        ], $this->chargeable->currency);
//
//        // 20221028 客户82837无卸柜箱数附加费
//        if ($this->chargeable->user_id == 82837) {
//            $perBoxCharge = 0;
//        }
//
//        $maxBoxes = $charges[$this->containerStandard];
//        $boxCount = $this->chargeable->boxes()->count();
//
//        if ($boxCount <= $maxBoxes) {
//            return null;
//        }
//
//        $charge = $perBoxCharge * ($boxCount - $maxBoxes);

        return new ChargeItem($name, $charge);
    }

    // TODO 缺折扣
    public function getUnloadingSkus()
    {
        $name = static::getChargeName('CHARGE_NAME_UNLOADING_SKUS');

        $charge = 0;
        // 加币要收这个费用
//        $charges = $this->chargesMap[$name];
//        $perSKUCharge = Helper::getCurrencyData([
//            Warehouse::CURRENCY_USD => 0,
//            Warehouse::CURRENCY_CAD => 6
//        ], $this->chargeable->currency);
//
//        $maxSKUs = $charges[$this->containerStandard];
//
//        // 82837（司顺）单柜超过90个SKU后 每超过一个SKU加收5美金清点费
//        if ($this->chargeable->user_id == 82837) {
//            $maxSKUs = 90;
//        }
//
//        $skuCount = $this->chargeable
//            ->items()
//            ->select('commodity_id')
//            ->get()
//            ->pluck('commodity_id')
//            ->unique()
//            ->count();
//
//        if ($skuCount <= $maxSKUs) {
//            return null;
//        }
//
//        $charge = $perSKUCharge * ($skuCount - $maxSKUs);

        return new ChargeItem($name, $charge);
    }
}
