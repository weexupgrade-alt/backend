<?php

namespace App\Services\Business\Charge\Manager;

use App\Helper;
use App\Jobs\Charge\CompareChargeJob;
use App\ReturnPlanEntryBox;
use App\Services\Business\Charge\ChargeItem;
use App\Services\Internal\UserPanel\UserPanelService;
use App\Warehouse;

class ReturnPlanEntryBoxManager extends ChargeManager
{
    public const PACKAGE_NAME_RETURN_PLAN = 'return_plan';

    public function __construct(ReturnPlanEntryBox $box)
    {
        $this->chargeable = $box;
    }


    public function chargeItemsAtOnceParallel()
    {
        return collect([
            $this->getInboundFirstCharge(),
            $this->getCheckCharge(),
            $this->getCategoryCharge(),
        ])->filter(function ($item, $key) {
            return $item && $item->base() > 0;
        })->toArray();
    }

    public function chargeItemsAtOnce()
    {
        $service = app('user_panel');

        $itemsCount = 0; // 清点和优先入库都使用 itemsCount 计算
        $inboundFirst = $this->chargeable->is_inbound_first ?? false;

        // note: 如果不 refresh ，后面则无法获取 item，原因未知。
        $this->chargeable->refresh();
        foreach ($this->chargeable->items as $item) {
            $itemsCount += $item->count;
        }
        $boxesWithSkusCount[] = $this->chargeable->items()->get()->mapWithKeys(function ($item) {
            return [$item->commodity_id => $item->count];
        })->toArray();

        // 计费需要计算的额外参数
        $extraParam = [
            'is_inbound_first' => $inboundFirst,
            'items_count' => $itemsCount,
            'boxes_with_skus_count' => $boxesWithSkusCount,
            'chargeable_id' => (string)$this->chargeable->id,
            'chargeable_class' => get_class($this->chargeable),
        ];
        return $service->getChargePackages(
            self::PACKAGE_NAME_RETURN_PLAN,
            UserPanelService::PACKAGE_TYPE_RETURN_PLAN,
            UserPanelService::CHARGE_TYPE_AT_ONCE,
            $this->chargeable->currency,
            $this->chargeable->user_id,
            $this->chargeable->entry->warehouse_id,
            $extraParam
        );
    }
    public function doChargeSuccess()
    {
        CompareChargeJob::dispatch($this->chargeable, $this->totalPrice())->onQueue('compare-charge');
    }

    public function executeChargeAtOnce($force = false)
    {
        $meta = $this->priceTable();
        $totalPrice = $this->totalPrice();
        $entryId = $this->chargeable->entry->entryId;
        // @codingStandardsIgnoreLine
        $message = '退仓入库：' . $entryId . ', 箱子：' . $this->chargeable->trackingNumber . '扣费';
        $meta['eng_message'] = 'Return Receiving: ' . $entryId . ', Box: ' . $this->chargeable->trackingNumber . ' Charge';

        return $this->executeAtomicCharge($totalPrice, $message, $entryId, null, $meta);
    }

    public function getInboundFirstCharge()
    {
        if (!$this->chargeable->is_inbound_first) {
            return null;
        }

        $pricePerItem = Helper::getCurrencyData([
            Warehouse::CURRENCY_USD => 0.2,
            Warehouse::CURRENCY_CAD => 0,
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
        $perSKUCharge = Helper::getCurrencyData([
            Warehouse::CURRENCY_USD => 0.05,
            Warehouse::CURRENCY_CAD => 0.05,
        ], $this->chargeable->currency);

        $gateCount = 2;
        $charge = 0;

        $skuCount = $this->chargeable->items()
            ->select('commodity_id')
            ->get()
            ->pluck('commodity_id')
            ->unique()
            ->count();
        if ($skuCount <= $gateCount) {
            return null;
        }

        // TODO 同箱子的相同SKU总数要合并
        $items = $this->chargeable->items()->orderBy('count', 'asc')->get();
        $overSKUCount = $skuCount - $gateCount;
        for ($i = 0; $i < $overSKUCount; $i++) {
            $charge += $perSKUCharge * ($i + 1) * $items[$gateCount + $i]->count;
        }

        return new ChargeItem(static::getChargeName('CHARGE_NAME_CATEGORY'), $charge);
    }
}
