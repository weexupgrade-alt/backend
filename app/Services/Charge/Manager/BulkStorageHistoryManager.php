<?php

namespace App\Services\Charge\Manager;

use App\UserBill;
use App\BulkStorageHistory;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\Helper;
use App\Services\Charge\ChargeItem;
use Carbon\Carbon;

class BulkStorageHistoryManager extends ChargeManager
{
    private $today;

    // 执行扣费的周期(天)
    private $costTerm;

    public function __construct(BulkStorageHistory $currentStorage)
    {
        $this->chargeable = $currentStorage;
        $this->today = Carbon::now();
        $this->costTerm = 15;
    }

    public function chargeItemsPeriodically()
    {
        return collect([
            $this->getStorageCharge(),
        ])->filter(function ($item, $key) {
            return $item && $item->base() > 0;
        })->toArray();
    }

    public function executeChargePeriodically()
    {
        $totalPrice = $this->totalPrice();
        $message = '大宗储位仓租扣费' . $this->chargeable->container->container_id;
        return $this->executeAtomicCharge($totalPrice, $message);
    }

    public function createUserBillPeriodically()
    {
        $totalPrice = $this->totalPrice();
        $message = '储位' . $this->chargeable->container->container_id . ' ' . $this->meta['feeStartedAt'] . '至' . $this->meta['feeEndedAt'] . '存储费用';

        UserBill::create([
            'user_id' => $this->chargeable->user_id,
            'order_id' => 0,
            'remark' => $message,
            'amount' =>  $totalPrice
        ]);
    }

    public function getStorageChargeDiscount()
    {
        return $this->chargeable->user->getDiscount('', 'bulk_storage_charge_discount');
    }

    public function getStorageCharge()
    {
        $pricePerDay = 1;
        $subDays = $this->today->diffInDays($this->chargeable->held_at);
        $chargeDays = $subDays - BulkStorageHistory::FREE_DAYS;

        $this->meta["feeStartedAt"] = date('Y-m-d', strtotime($this->today));
        $this->meta["feeEndedAt"] = date('Y-m-d', strtotime("+{$this->costTerm} days"));

        $containerId = $this->chargeable->container_id;
        $lastCharge = $this->chargeable->chargeDetails()
            ->where("name", "仓储费")
            ->orderBy("id", "desc")
            ->first();

        Helper::writeLog('bulk-storage-charge-15days', json_encode([
            'container-id' => $containerId,
            'cost-term' => $this->costTerm,
            'charge-days' => $chargeDays,
            'charge-days-diff' => ($chargeDays % $this->costTerm),
            'last-charge-diff' => $lastCharge ? $this->today->diffInDays($lastCharge->created_at) : null
        ]));

        // 储位最后扣费的时间离今天1天，说明是夏令时调整导致的连续扣费
        if ($lastCharge && $this->today->diffInDays($lastCharge->created_at) < 2) {
            return null;
        }

        // 自占用储位时间开始，去掉免租期，剩余时间每15天扣费一次
        if ($chargeDays % $this->costTerm != 0) {
            return null;
        }

        //判断仓库是否存在库存
        $ids = BulkStorageBox::where('container_id', $containerId)->pluck('id');
        $totalMountedCount = BulkStorageBoxItem::whereIn('box_id', $ids)->get()->filter(function ($item, $key) {
            return $item->mounted_count >= 0;
        })->sum("mounted_count");

        if ($totalMountedCount <= 0) {
            return null;
        }

        Helper::WriteLog('bulk-storage-charge-15days', Carbon::now() . " -> " . $containerId);

        $discountPerItem = $this->getStorageChargeDiscount();
        $operator = $discountPerItem > 0 ? "+"  : "-";
        $discountPerItem = $discountPerItem !== null ? abs($discountPerItem) : null;

        $charge = $pricePerDay * $this->costTerm;
        $discount = $discountPerItem * $this->costTerm;

        return new ChargeItem(static::CHARGE_NAME_STORAGE, $charge, [
            'discount' => [
                'value' => $discount,
                'operator' => $operator
            ]
        ]);
    }
}
