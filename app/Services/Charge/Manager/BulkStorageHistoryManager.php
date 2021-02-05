<?php

namespace App\Services\Charge\Manager;

use App\UserBill;
use App\BulkStorageHistory;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\Exceptions\ChargeException;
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

    public function doChargeSuccess()
    {
        $nextPaid = Carbon::parse($this->chargeable->next_paid_at)
            ->startOfHour()
            ->addDays($this->costTerm);
        $this->chargeable->last_paid_at = $this->today;
        $this->chargeable->next_paid_at = $nextPaid;
        $this->chargeable->save();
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
        // 开始占用储位的时间 + 免租期 = 开始收费时间，精确到小时
        $startOfCharge = Carbon::parse($this->chargeable->held_at)
            ->startOfHour()
            ->addDays(BulkStorageHistory::FREE_DAYS);

        $currentPaid = Carbon::parse($this->chargeable->next_paid_at)
            ->startOfHour();

        if ($currentPaid->diffInHours($startOfCharge) % (15 * 24) != 0) {
            throw new ChargeException("Validate current paid % start paid != 0");
        }

        $this->meta["feeStartedAt"] = date('Y-m-d', strtotime($this->today));
        $this->meta["feeEndedAt"] = date('Y-m-d', strtotime("+{$this->costTerm} days"));

        $containerId = $this->chargeable->container_id;

        //判断仓库是否存在库存
        $ids = BulkStorageBox::where('container_id', $containerId)->pluck('id');
        $totalMountedCount = BulkStorageBoxItem::whereIn('box_id', $ids)->get()->filter(function ($item, $key) {
            return $item->mounted_count >= 0;
        })->sum("mounted_count");

        if ($totalMountedCount <= 0) {
            return null;
        }

        // Helper::WriteLog('bulk-storage-charge-15days', Carbon::now() . " -> " . $containerId);

        $discountPerItem = $this->getStorageChargeDiscount();
        $operator = $discountPerItem > 0 ? "+"  : "-";
        $discountPerItem = $discountPerItem !== null ? abs($discountPerItem) : null;

        $charge = 1 * $this->costTerm;
        $discount = $discountPerItem * $this->costTerm;

        return new ChargeItem(static::CHARGE_NAME_STORAGE, $charge, [
            'discount' => [
                'value' => $discount,
                'operator' => $operator
            ]
        ]);
    }
}
