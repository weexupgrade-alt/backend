<?php

namespace App\Services\Charge\Manager;

use App\UserBill;
use App\ChargeDetail;
use App\Helper;
use App\Services\Charge\ChargeItem;
use App\Exceptions\ChargeException;
use Carbon\Carbon;

class FakeBulkStorageHistoryManager extends ChargeManager
{
    private $containerId;
    private $userId;

    private $today;
    private $startedAt;

    // 执行扣费的周期(天)
    private $costTerm;

    public function __construct($containerId, $userId, $startedAt)
    {
        $this->today = Carbon::now();
        $this->startedAt = Carbon::parse($startedAt);

        $this->costTerm = 15;

        $this->containerId = $containerId;
        $this->userId = $userId;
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
        $message = '大宗储位仓租扣费' . $this->containerId;
        return $this->executeAtomicCharge($totalPrice, $message);
    }

    public function createUserBillPeriodically()
    {
        $totalPrice = $this->totalPrice();
        $message = '储位' . $this->containerId . ' ' . $this->meta['feeStartedAt'] . '至' . $this->meta['feeEndedAt'] . '存储费用';

        UserBill::create([
            'user_id' => $this->userId,
            'order_id' => 0,
            'remark' => $message,
            'amount' =>  $totalPrice
        ]);
    }

    public function getStorageCharge()
    {
        $pricePerDay = 1;
        $chargeDays = $this->today->diffInDays($this->startedAt);

        $this->meta["feeStartedAt"] = date('Y-m-d', strtotime($this->today));
        $this->meta["feeEndedAt"] = date('Y-m-d', strtotime("+{$this->costTerm} days"));

        // 自占用储位时间开始，每15天扣费一次
        if ($chargeDays % $this->costTerm != 0) {
            return null;
        }

        Helper::WriteLog('fake-bulk-storage-charge-15days', $this->containerId);
        return new ChargeItem(static::CHARGE_NAME_STORAGE, ($pricePerDay * $this->costTerm));
    }

    public function syncChargeDetails($paidNow = true)
    {
    }
}
