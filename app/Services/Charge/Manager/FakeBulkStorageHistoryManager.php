<?php

namespace App\Services\Charge\Manager;

use App\UserBill;
use App\Warehouse;
use App\Helper;
use App\Services\Charge\ChargeItem;
use App\Exceptions\ChargeException;
use Carbon\Carbon;

class FakeBulkStorageHistoryManager extends ChargeManager
{
    private $containerId;
    private $warehouseCode;
    private $userId;

    private $today;
    private $startedAt;

    // 执行扣费的周期(天)
    private $costTerm;

    public function __construct($containerId, $userId, $startedAt, $warehouseId)
    {
        $this->today = Carbon::now();
        $this->startedAt = Carbon::parse($startedAt);

        $this->costTerm = 15;

        $this->containerId = $containerId;
        $this->warehouseCode = $this->getWarehouseCode($warehouseId);
        $this->userId = $userId;
    }

    private function getWarehouseCode($warehouseId)
    {
        $warehouse = Warehouse::find($warehouseId);
        return $warehouse->code;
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
        $message = '仓库' . $this->warehouseCode . ' 大宗储位仓租扣费' . $this->containerId;
        return $this->executeAtomicCharge($totalPrice, $message, null, null, null, true);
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

        Helper::WriteLog('fake-bulk-storage-charge-15days', json_encode([
            $this->meta,
            $this->startedAt,
            $chargeDays,
            $this->costTerm,
            $this->userId,
            $this->containerId
        ]));

        $charge = $pricePerDay * $this->costTerm;

        return new ChargeItem(static::getChargeName('CHARGE_NAME_STORAGE'), $charge);
    }

    public function syncChargeDetails($paidNow = true)
    {
        $chargeItems = $this->chargeItemsSelected();

        $userId = $this->getChargeOwner()->id;
        $this->invoices = [];

        foreach ($chargeItems as $chargeItem) {
            $invoice = [
                "name" => "STORAGE",
                "plan_amount" => $chargeItem->price(),
                "charged_at" => Carbon::now("UTC"),
                "identifier_type" => "Fake\BulkStorageHistory",
                "identifier" => (string)$userId,
                "mode" => $this->getMode(),
            ];
            Helper::WriteLog('fake-bulk-storage-charge-15days', json_encode($invoice));
            $this->invoices[] = $invoice;
        }
    }

    public function getChargeOwner()
    {
        return \App\User::find($this->userId);
    }
}
