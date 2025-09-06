<?php

namespace App\Services\Business\Charge\Manager\WarehouseEntry\ThirdParty;

use App\Helper;
use App\InboundOrder;
use App\Services\Business\Charge\ChargeItem;
use App\Warehouse;

class UnloadingExpressManager extends UnloadingFullManager
{
    public function __construct(InboundOrder $entry)
    {
        parent::__construct($entry);
        $this->chargeable = $entry;
        $this->containerStandard = $entry->container_standard;
    }

    public function chargeItemsAtOnceParallel()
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
     * 是否允许计费为零
     * 影响飞书推送
     * 修改计费内容时，需要同步修改
     */
    public function isZeroPermitted()
    {
        // 非首次上架
        if ($this->chargeable->state == InboundOrder::STATE_ON_SHELVES) {
            return true;
        }

        $perBoxCharge = Helper::getCurrencyData([
            Warehouse::CURRENCY_USD => 0,
            Warehouse::CURRENCY_CAD => 1,
        ], $this->chargeable->currency);

        // 如果每箱费用为 0，则允许为零
        if ($perBoxCharge == 0) {
            return true;
        }
        return false;
    }

    /**
     * 三方头程 快递 加币收取卸柜费，1c 一箱，美元不收取
     */
    public function getUnloadingCharge()
    {
        $name = static::getChargeName('CHARGE_NAME_UNLOADING');
        // TODO: 加币费用未确认
        $perBoxCharge = Helper::getCurrencyData([
            Warehouse::CURRENCY_USD => 0,
            Warehouse::CURRENCY_CAD => 1,
        ], $this->chargeable->currency);

        $count = $this->chargeable->boxes()->count();

        $charge = $perBoxCharge * $count;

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
