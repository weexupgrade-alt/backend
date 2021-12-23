<?php

namespace App\Services\Charge\Manager;

use App\BulkStorageHistory;
use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\Services\Notify\Feishu;
use App\Helper;
use App\RangeMatcher;
use App\Services\Charge\ChargeItem;
use App\Services\UserPanel\UserPanelService;
use App\Warehouse;
use App\WarehousesStorageCommodity;
use Carbon\Carbon;
use LogicException;

class CommodityStorageManager extends ChargeManager
{
    private $isBusy = true;

    // 执行扣费的周期(天)
    private $costTerm;

    public function __construct(WarehousesStorageCommodity $currentStorage)
    {
        $this->chargeable = $currentStorage;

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
        // $lastExecuted = $this->chargeable->last_executed_at;
        // if ($lastExecuted && Carbon::parse($lastExecuted)->diffInHours($this->today) < 12) {
        //     Feishu::sendNotifyText("last_paid_at was executed in 12 hours. " . json_encode([$this->chargeable->id, $lastExecuted]));
        // }

        // $this->chargeable->last_executed_at = $this->today;
        // $this->chargeable->last_paid_at = $this->lastPaidAt();
        // $this->chargeable->next_paid_at = $this->nextPaidAt();
        // $this->chargeable->save();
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

        $message = '仓库' . $this->getWarehouseCode() . ' 小包仓租扣费' . $this->chargeable->container->container_id;

        return $this->executeAtomicCharge($totalPrice, $message, null, null, null, true);
    }

    public function doChargeSuccess()
    {
        $this->refreshPaidAt();
    }

    public function getStorageCharge()
    {
        // $releasedAt = $this->chargeable->released_at;
        // if ($releasedAt) {
        //     Feishu::sendNotifyText("released_at bulk storage found. " . json_encode([$this->chargeable->id, $releasedAt]));
        // }

        // // 开始计仓储费的时间 = 开始占用储位的时间 + 免租期
        // $startPaidAt = Carbon::parse($this->chargeable->held_at)->startOfHour()->addDays(BulkStorageHistory::FREE_DAYS);

        // // 当下扣费提前收取的费用周期 = 上次扣费的周期结束日期开始，加15天，到下次扣费周期的开始日期结束
        // $this->meta["nextFeeStartedAt"] = $this->lastPaidAt()->format('Y-m-d');
        // $this->meta["nextFeeEndedAt"] = $this->nextPaidAt()->format('Y-m-d');

        // $containerId = $this->chargeable->container_id;
        // $divInHours = $this->lastPaidAt()->diffInHours($startPaidAt) % (15 * 24);

        // $logMeta = [
        //     'last_executed_at' => $this->today,
        //     'last_paid_at' => $this->lastPaidAt(),
        //     'next_paid_at' => $this->nextPaidAt(),
        //     'start_paid_at' => $startPaidAt,
        //     'diff_in_hours' => $this->lastPaidAt()->diffInHours($startPaidAt),
        //     'div_in_hours' => $divInHours,
        //     'meta' => $this->meta,
        //     'container_id' => $containerId,
        // ];

        // if ($divInHours != 0) {
        //     // throw new ChargeException("Validate current paid % start paid != 0");
        // }

        // if (!$releasedAt) {
        //     // 判断仓库是否存在库存
        //     $ids = BulkStorageBox::where('container_id', $containerId)->pluck('id');
        //     $totalMountedCount = BulkStorageBoxItem::whereIn('box_id', $ids)->get()->filter(function ($item, $key) {
        //         return $item->mounted_count >= 0;
        //     })->sum("mounted_count");

        //     if ($totalMountedCount <= 0) {
        //         return null;
        //     }
        // }

        // Helper::WriteLog('bulk-storage-charge-15days', json_encode($logMeta));




         //获取货物类型
         $commodityType = $this->chargeable->container->commodity->getCommodityType();
         //小包库龄
         $putOndays = $this->chargeable->putOnDays();
         //体积
         $volume = $this->chargeable->container->commodity->volume('m');

        //价格表配置文件
        $priceTableFilePath = config_path() . '/storage/price_table/commodity.csv';
        $priceTable = Helper::readCsv($priceTableFilePath);
        $charge = null;

        foreach ($priceTable as $record) {
            $dayRange = $record['days'];

            $mather = new RangeMatcher($dayRange);

            if ($mather->matching($putOndays)) {

                try {
                    $commodityType = trim(strtolower($commodityType));
                    $originPrice = $record[$commodityType] ?? $record[$commodityType];
                } catch (\ErrorException $e) {
                    throw new LogicException('Cant find price of commodity type ' . $commodityType);
                }

                $charge = round($originPrice, 2) * $volume * $this->chargeable->count;

            }
        }

        return new ChargeItem(static::CHARGE_NAME_STORAGE, $charge, [
            'discount' => [
                'value' => $this->chargeable->getStorageChargeDiscount(),
                'operator' => "*"
            ]
        ]);
    }


    /**
     * 旺季附加费
     *
     * @return void
     */
    public function extraCharge() {
        $volume = $this->chargeable->container->commodity->volume('m');

        $charge = $this->isBusy == true ? ceil(0.1 * $volume * $this->chargeable->count) : 0;

        return new ChargeItem(static::CHARGE_NAME_STORAGE_BUSY_SEASON_ADDITIONAL, $charge, [
            'discount' => [
                'value' => $this->chargeable->getStorageChargeDiscount(),
                'operator' => "*"
            ]
        ]);
    }
}
