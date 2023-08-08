<?php

namespace App\Services\Charge\Manager;

use App\Helper;
use App\ReturnPlanEntry;
use App\Services\Charge\ChargeItem;
use App\Warehouse;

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
        // note: 原先的写法是从 $this->meta 中获得 is_inbound_first，
        // 但是当前函数也会在 $entry->savePriceTable() 时调用到，此时并未给 meta 设置 is_inbound_first 属性
        // 所以在获得价格表写入到数据库时，当前函数总是返回 null
        // 所以改为从 $this->chargeable->is_inbound_first 判断，是更稳妥的方法
        if (!$this->chargeable->is_inbound_first) {
            return null;
        }

        // TODO: 加币费用未确认
        $pricePerItem = Helper::getCurrencyData([
            Warehouse::CURRENCY_USD => 0.2,
            Warehouse::CURRENCY_CAD => 0.4,
        ], $this->chargeable->currency);

        $charge = 0;

        // note: 如果不 refresh ，后面则无法获取 item，原因未知。
        $this->chargeable->refresh();

        foreach ($this->chargeable->items as $item) {
            $charge += $pricePerItem * $item->count;
        }

        return new ChargeItem(static::getChargeName('CHARGE_NAME_INBOUND_FIRST'), $charge);
    }

    public function getCheckCharge()
    {
        // TODO: 加币费用未确认
        $pricePerItem = Helper::getCurrencyData([
            Warehouse::CURRENCY_USD => 0.3,
            Warehouse::CURRENCY_CAD => 0.3,
        ], $this->chargeable->currency);

        $charge = 0;

        $items = $this->chargeable->items()->get();

        foreach ($items as $item) {
            $charge += $pricePerItem * $item->count;
        }

        return new ChargeItem(static::getChargeName('CHARGE_NAME_CHECK'), $charge);
    }

    public function getCategoryCharge()
    {
        // TODO: 加币费用未确认
        $perSKUCharge = Helper::getCurrencyData([
            Warehouse::CURRENCY_USD => 0.05,
            Warehouse::CURRENCY_CAD => 0.1,
        ], $this->chargeable->currency);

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
