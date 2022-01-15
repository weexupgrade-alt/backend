<?php

namespace App\Services\Charge\Manager;

use App\Helper;
use App\InventoryLog;
use App\Services\Charge\ChargeItem;
use App\Services\Notify\Feishu;
use App\Warehouse;
use App\WarehousesStorageCommodity;
use Carbon\Carbon;
use Illuminate\Support\Str;

class CommodityStorageManager extends ChargeManager
{
    private $isBusy = true;

    private $today;
    // 执行扣费的周期(天)
    private $costTerm;
    private $message;

    public function __construct(WarehousesStorageCommodity $currentStorage)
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
        $storage = WarehousesStorageCommodity::find($this->chargeable->id);
        // $lastExecuted = $this->chargeable->last_executed_at;
        // if ($lastExecuted && Carbon::parse($lastExecuted)->diffInHours($this->today) < 12) {
        //     Feishu::sendNotifyText("last_paid_at was executed in 12 hours. " . json_encode([$this->chargeable->id, $lastExecuted]));
        // }

        $storage->last_executed_at = $this->today;
        $storage->last_paid_at = $this->lastPaidAt();
        $storage->next_paid_at = $this->nextPaidAt();
        $storage->save();
    }

    private function getWarehouseCode()
    {
        $warehouse = Warehouse::find($this->chargeable->warehouse_id);
        return $warehouse->code;
    }

    public function chargeItemsPeriodically()
    {
        return collect([
            $this->getStorageCharge(),
            $this->extraCharge(),
        ])->filter(function ($item, $key) {
            return $item && $item->base() > 0;
        })->toArray();
    }

    public function executeChargePeriodically()
    {
        $totalPrice = $this->totalPrice();

//        $message = '仓库' . $this->getWarehouseCode() . ' 小包仓租扣费' . $this->chargeable->container->container_id;

        return $this->executeAtomicCharge($totalPrice, $this->message, null, null, null, true);
    }

    public function doChargeSuccess()
    {
        $this->refreshPaidAt();
    }


    public function getStorageCharge()
    {
        $releasedAt = $this->chargeable->released_at;
        if ($releasedAt) {
            Feishu::sendNotifyText("released_at coomodity storage found. " . json_encode([$this->chargeable->id, $releasedAt]));
        }

        //大转小商品有免租期，判断是否在免租期内
        $freeDays =  $this->chargeable->source == InventoryLog::CHANGE_METHOD_TO_COMMON_COMMODITY ? WarehousesStorageCommodity::FREE_DAYS : 0;
        // 开始计仓储费的时间
        $startPaidAt = Carbon::parse($this->chargeable->put_on_at)->startOfHour()->addDays($freeDays);

        // 当下扣费提前收取的费用周期 = 上次扣费的周期结束日期开始到下次扣费周期的开始日期结束
        $this->meta["nextFeeStartedAt"] = $this->lastPaidAt()->format('Y-m-d');
        $this->meta["nextFeeEndedAt"] = $this->nextPaidAt()->format('Y-m-d');

        $logMeta = [
            'last_executed_at' => $this->today,
            'last_paid_at' => $this->lastPaidAt(),
            'next_paid_at' => $this->nextPaidAt(),
            'start_paid_at' => $startPaidAt,
            'diff_in_hours' => $this->lastPaidAt()->diffInHours($startPaidAt),
            'meta' => $this->meta,
            'container_id' => $this->chargeable->container_id,
            'storage_id' => $this->chargeable->id,
        ];

        Helper::WriteLog('storage-charge', json_encode($logMeta));

        \Log::info('today:' . $this->today . '--start:' .  $startPaidAt);
        //免租期内不计费
        if ($this->today < $startPaidAt) {
            return null;
        }

        $commodity = $this->chargeable->container->commodity;
        //获取货物类型
        $commodityType = $commodity->getCommodityType();
        //小包库龄
        $putOndays = $this->chargeable->putOnDays();

        $volume = $commodity->volume('m');

        $originPrice = $this->chargeable->getCurrentPrice();

        $charge = round($originPrice * $volume * $this->chargeable->count, 2);

        //扣费的流水备注 - XX产品条码，在XX仓库，X日-X日，数量X，仓租X
        $this->message = "{$commodity->barCode},在{$this->getWarehouseCode()},{$this->today->toDateString()},数量{$this->chargeable->count},仓租{$charge}";

        \Log::info('charge:' . $charge);

        $calc_process = [
            'commodity_type' => $commodityType,
            'putOnDays' => $putOndays,
            'weight' => $commodity->weight,
            'length' => $commodity->length,
            'width' => $commodity->width,
            'height' => $commodity->height,
            'count' => $this->chargeable->count,
            'volume' => number_format($volume ,2),
            'charge' => $charge
        ];
        Helper::writeLog("charge-20-test-log", "小包: {$commodity->SKU}". $this->message . "计费明细:" . json_encode($calc_process));
        return new ChargeItem(static::CHARGE_NAME_STORAGE, $charge, [
            'discount' => [
                'value' => $this->chargeable->getStorageChargeDiscount(),
                'operator' => "*"
            ],
            'calc_process' => $calc_process
        ]);
    }


    /**
     * 旺季附加费
     *
     * @return void
     */
    public function extraCharge() {
        $commodity = $this->chargeable->container->commodity;
        $volume = $commodity->volume('m');

        $charge = $this->isBusy == true ? ceil(0.1 * $volume * $this->chargeable->count) : 0;

         //大转小商品有免租期，判断是否在免租期内
         $freeDays =  $this->chargeable->source == InventoryLog::CHANGE_METHOD_TO_COMMON_COMMODITY ? WarehousesStorageCommodity::FREE_DAYS : 0;
         // 开始计仓储费的时间
         $startPaidAt = Carbon::parse($this->chargeable->put_on_at)->startOfHour()->addDays($freeDays);

        //免租期内不计费

        if ($this->today < $startPaidAt) {
            return null;
        }
        \Log::info('busycharge:' . $charge);
        if (Str::contains($commodity->SKU, 'STORAGE_20_TEST_2022-01-11')){
            Helper::writeLog("charge-20-test-log", "小包：{$commodity->SKU}".  "体积：{$volume}, 数量:{$this->chargeable->count} 旺季附加费:" . $charge);
        }
        return new ChargeItem(static::CHARGE_NAME_STORAGE_BUSY_SEASON_ADDITIONAL, $charge, [
            'discount' => [
                'value' => $this->chargeable->getStorageChargeDiscount(),
                'operator' => "*"
            ],
        ]);
    }
}
