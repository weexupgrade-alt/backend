<?php

namespace App\Services\Charge\Manager;

use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkStorageHistory;
use App\DimensionConverter;
use App\Helper;
use App\Services\Charge\ChargeItem;
use App\Services\Notify\Feishu;
use App\Warehouse;
use Carbon\Carbon;
use Illuminate\Support\Str;

class BulkStorageBoxManager extends ChargeManager
{

    private $today;

    // 执行扣费的周期(天)
    private $costTerm;

    private $newMessage = [];

    public function __construct(BulkStorageBox $currentStorage)
    {
        $this->chargeable = $currentStorage;
        $this->today = Carbon::now();
        $this->costTerm = 1;
    }

    private function lastPaidAt()
    {
        return Carbon::parse($this->chargeable->next_paid_at)->startOfHour();
    }

    private function nextPaidAt()
    {
        return $this->lastPaidAt()->addDays($this->costTerm);
    }

    private function refreshPaidAt()
    {
        $this->chargeable->last_executed_at = $this->today;
        $this->chargeable->last_paid_at = $this->lastPaidAt();
        $this->chargeable->next_paid_at = $this->nextPaidAt();
        $this->chargeable->save();
    }

    private function getWarehouseCode()
    {
        $warehouse = Warehouse::singleton($this->meta['warehouse_id']);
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

        if (count($this->newMessage) > 0) {
            $message = implode(";", $this->newMessage);
        } else {
            $message = '仓库' . $this->getWarehouseCode() . ' 大宗储位仓租扣费' . $this->chargeable->container->container_id . '箱子：' . $this->chargeable->id;
        }

        return $this->executeAtomicCharge($totalPrice, $message, null, null, null, true);
    }

    public function doChargeBefore()
    {
        $this->refreshPaidAt();
    }

    public function doChargeSuccess()
    {
    }



    public function getStorageCharge()
    {
        $lastExecuted = $this->chargeable->last_executed_at;
        if ($lastExecuted && Carbon::parse($lastExecuted)->diffInHours($this->today) < 12) {
            Feishu::sendNotifyText("last_paid_at was executed in 12 hours. " . json_encode([$this->chargeable->id, $lastExecuted]));
            return null;
        }

        // 当下扣费提前收取的费用周期 = 上次扣费的周期结束日期开始，加15天，到下次扣费周期的开始日期结束
        $this->meta["nextFeeStartedAt"] = $this->lastPaidAt()->format('Y-m-d');
        $this->meta["nextFeeEndedAt"] = $this->nextPaidAt()->format('Y-m-d');

        $containerId = $this->chargeable->container->container_id;

        $logMeta = [
            'last_executed_at' => $this->today,
            'last_paid_at' => $this->lastPaidAt(),
            'next_paid_at' => $this->nextPaidAt(),
            'meta' => $this->meta,
            'container_id' => $containerId,
        ];

        Helper::WriteLog('bulk-storage-charge', json_encode($logMeta));

        $charge = 0;
        $isTransport =$this->chargeable->container->type == 'transport_truck' || $this->chargeable->container->type == 'transport_box';


        //转运大宗储位，仓租按箱收取，即每箱固定N美金(暂定为一箱0.1美金)
        if ($isTransport) {
            $charge = 0.1;
            Helper::writeLog("charge-20-test-log", "大宗转运仓租：类型{$this->chargeable->type}" . "箱子:{$this->chargeable->id}" . ", 仓租:{$charge}, 储位详情：" . json_encode($this->chargeable->toArray()));
        }

        \Log::info('charge:' . $charge);
        return new ChargeItem(static::CHARGE_NAME_STORAGE, $charge, [
            'discount' => [
                // TODO 每个产品的库龄和货型单独算折扣
                'value' => 1, //$this->chargeable->getStorageChargeDiscount('CommodityType.PutOnDays', $isTransport),
                'operator' => "*"
            ]
        ]);
    }
}