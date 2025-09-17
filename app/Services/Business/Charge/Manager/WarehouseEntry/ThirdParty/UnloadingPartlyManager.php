<?php

namespace App\Services\Business\Charge\Manager\WarehouseEntry\ThirdParty;

use App\Helper;
use App\InboundOrder;
use App\Services\Business\Charge\ChargeItem;
use App\Warehouse;

class UnloadingPartlyManager extends UnloadingFullManager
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
            Warehouse::CURRENCY_CAD => 5,
        ], $this->chargeable->currency);
        // 首次上架，每箱费用不为零
        if ($perBoxCharge != 0) {
            return false;
        }

        // 卡车类型，卡板数不为 0
        $arrivedTruckCount = !empty($this->chargeable->arrived_truck_count) ? intval($this->chargeable->arrived_truck_count) : 0;

        if ($this->chargeable->is_truck && $arrivedTruckCount > 0) {
            return false;
        }

        // 每个箱子SKU数
        $maxSKUs = 2;
        $skuCount = 0;
        foreach ($this->chargeable->boxes as $box) {
            $count = $box
                ->items()
                ->select('commodity_id')
                ->get()
                ->pluck('commodity_id')
                ->unique()
                ->count();
            $skuCount = max($count, $skuCount);
        }

        if ($skuCount > $maxSKUs) {
            return false;
        }

        return true;
    }

    /**
     * 三方头程 散柜 加币收取卸柜费，5c 一托，美元不收取
     * @return ChargeItem
     */
    public function getUnloadingCharge()
    {
        $name = static::getChargeName('CHARGE_NAME_UNLOADING');
        $perBoxCharge = Helper::getCurrencyData([
            Warehouse::CURRENCY_USD => 0,
            Warehouse::CURRENCY_CAD => 5,
        ], $this->chargeable->currency);

        // 查看头程是否有卡板数量, 如果有卡板数量，那么加币收取 5c 一托，美元不收取费用
        // 现在只有在卡车类型下 才填写的有卡板数量，所以这里加上卡车类型的限制
        $arrivedTruckCount = 0;
        // 第一次上架才收取
        if ($this->chargeable->is_truck == true && $this->chargeable->state != InboundOrder::STATE_ON_SHELVES) {
            $arrivedTruckCount = !empty($this->chargeable->arrived_truck_count) ? intval($this->chargeable->arrived_truck_count) : 0;
        }
        $charge = $perBoxCharge * $arrivedTruckCount;
        if ($charge > 0) {
            // 如果收取了这个费用， 记录下具体的箱数，以及订单id
            Helper::writeLog('warehouse-entry-charge', json_encode([
                'type' => 'unloading-charge',
                'order_id' => $this->chargeable->id,
                'arrivedTruckCount' => $arrivedTruckCount,
                'perBoxCharge' => $perBoxCharge,
            ]));
        }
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
}
