<?php

namespace App\Services\Business\Charge\Manager;

use App\Exceptions\ChargeException;
use App\Helper;
use App\Services\Business\Charge\ChargeItem;
use App\Warehouse;
use App\WarehouseStorageBoxCommodity;
use Carbon\Carbon;

class CommodityStorageManager extends ChargeManager
{
    private $today;
    private $startPaidAt;

    // 执行扣费的周期(天)
    private $costTerm = 1;

    private $commodity = null;
    public $newMessage = [];
    public $engMessage = [];

    public static function getAllChargeables()
    {
        Helper::deprecatedLog("CommodityStorageManager::getAllChargeables");
        $query = WarehouseStorageBoxCommodity::query()
            // ->where('next_paid_at', '<=', Carbon::now())
            ->where('mounted_count', '>', 0);

        /*if ($getCount) {
            return $query->count();
        }*/

        return $query->get();
    }

    public function __construct(WarehouseStorageBoxCommodity $currentStorage)
    {
        $this->chargeable = $currentStorage;
        $this->today = Carbon::now();

        if ($this->isBoundSchedule()) {
            return;
        }

        // 开始计仓储费的时间
        $this->startPaidAt = Carbon::parse($this->chargeable->put_on_at)->startOfHour();
        $this->commodity = $this->chargeable->commodity;
    }

    private function lastPaidAt()
    {
        $scheduleDate = $this->scheduleService->getScheduleDate();
        return Carbon::parse($scheduleDate . ' ' . $this->scheduleService::PAID_AT_STATIC_TIME);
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
        $warehouse = Warehouse::singleton($this->chargeable->warehouse_id);
        return $warehouse->code;
    }

    private function calcVolume($volumeOfMeter, $count)
    {
        // 体积换算 cm转换成m. 精度取小数4位
        $originVolume = sprintf("%f", $volumeOfMeter);
        // 体积计算，不足0.001立方米按0.001立方米计算
        $volume = ceil($originVolume * 1000) / 1000;
        // 计算总体积 ，精度也是按照 0.001 立方米计算
        $totalVolume = ceil($volume * $count * 1000) / 1000;

        return [$originVolume, $volume, $totalVolume];
    }

    public function chargeItemsPeriodically()
    {
        Helper::deprecatedLog("CommodityStorageManager::chargeItemsPeriodically");
        return collect([
            $this->getStorageCharge(),
            $this->extraCharge(),
        ])->filter(function ($item, $key) {
            return $item && $item->base() > 0;
        })->toArray();
    }

    public function executeChargePeriodically()
    {
        Helper::deprecatedLog("CommodityStorageManager::executeChargePeriodically");
        $meta = $this->priceTable();
        // 递归处理 某些字段精度损失问题，函数有详细说明
        $meta = $this->convertSpecificKeysToStrings($meta);

        $totalPrice = $this->totalPrice();

        if (count($this->newMessage) > 0) {
            $message = implode(";", array_unique($this->newMessage));
        } else {
            $message = 'Warehouse ' . $this->getWarehouseCode() . 'Storage Charge' . $this->chargeable->container_id;
        }
        $meta['eng_message'] = implode(";", array_unique($this->engMessage));
        return $this->executeAtomicCharge($totalPrice, $message, null, null, $meta, true);
    }

    protected function subDoChargeBefore()
    {
        $this->refreshPaidAt();
    }

    public function getStorageCharge()
    {
        Helper::deprecatedLog("CommodityStorageManager::getStorageCharge");
        $lastExecuted = $this->chargeable->last_executed_at;
        if ($lastExecuted && Carbon::parse($lastExecuted)->diffInHours($this->today) < 12) {
            throw new ChargeException("last_paid_at was executed in 12 hours.");
        }

        $releasedAt = $this->chargeable->released_at;
        if ($releasedAt) {
            throw new ChargeException("released_at commodity storage found.");
        }

        // 当下扣费提前收取的费用周期 = 上次扣费的周期结束日期开始到下次扣费周期的开始日期结束
        $this->meta["nextFeeStartedAt"] = $this->lastPaidAt()->format('Y-m-d');
        $this->meta["nextFeeEndedAt"] = $this->nextPaidAt()->format('Y-m-d');

        // 货型
        $commodityType = $this->commodity->getCommodityType();
        // 库龄
        $putOnDays = $this->chargeable->putOnDays();
        // 获取当前库龄所处的价格区间
        // $putOnDayRange = $this->chargeable->getCurrentPrice(true);
        // 库存
        $count = $this->chargeable->mounted_count;


        list($originVolume, $volume, $totalVolume) = $this->calcVolume($this->commodity->volume('m', 4), $count);
        $originPrice = $this->chargeable->getCurrentPrice();
        $charge = round($originPrice * $totalVolume, 2); //保留两位小数再四舍五入

        Helper::WriteLog('commodity-storage-charge', '[containerId]' . $this->chargeable->container_id . '[commodityType]' . $commodityType . '[putOnDays]' . $putOnDays . '[charge]' . $charge);

        // @codingStandardsIgnoreStart
        $logMeta = [
            'last_executed_at' => $this->today,
            'last_paid_at' => $this->lastPaidAt(),
            'next_paid_at' => $this->nextPaidAt(),
            'start_paid_at' => $this->startPaidAt,
            'diff_in_hours' => $this->lastPaidAt()->diffInHours($this->startPaidAt),
            'meta' => $this->meta,
            'container_id' => $this->chargeable->container_id,
            'storage_id' => $this->chargeable->id,
            'commodity_type' => $commodityType,
            'putOnDays' => $putOnDays,
            'weight' => $this->commodity->weight,
            'length' => $this->commodity->length,
            'width' => $this->commodity->width,
            'height' => $this->commodity->height,
            'count' => $this->chargeable->mounted_count,
            'originVolume' => sprintf("%f", $originVolume),
            'volume' => $volume,
            'totalVolume' => $totalVolume,
            'originPrice' => $originPrice,
            'charge' => $charge,
            'detail' => "单商品原始体积（立方米）： $originVolume, 单商品计算后体积 : ceil($originVolume *1000) / 1000 = $volume, 总体积： ceil($volume * $count) =  $totalVolume ,金额计算 round($originPrice * $totalVolume ,2) = $charge",
        ];
        Helper::writeLog("commodity-storage-charge", "小包: {$this->commodity->barCode}" . "计费明细:" . json_encode($logMeta, JSON_UNESCAPED_SLASHES));

        //扣费的流水备注 - XX产品条码，在XX仓库，X日-X日，数量X，仓租X
        $this->newMessage[] = "{$this->commodity->barCode}, 在{$this->getWarehouseCode()}, {$this->startPaidAt->format('Y-m-d')}~{$this->today->toDateString()}, 数量{$count}, 仓租{$charge} ";
        $this->engMessage[] = "{$this->commodity->barCode}, At {$this->getWarehouseCode()}, {$this->startPaidAt->format('Y-m-d')}~{$this->today->toDateString()}, Count: {$count}, Storage Charge: {$charge}";
        // @codingStandardsIgnoreEnd

        return new ChargeItem(static::getChargeName('CHARGE_NAME_STORAGE'), $charge, [
            'discount' => [
                'value' => $this->chargeable->getStorageChargeDiscount($commodityType, $putOnDays),
                'operator' => "*"
            ]
        ], [], $logMeta);
    }


    /**
     * 旺季附加费
     * @todo 2024-11-30 旺季仓储费的计费逻辑这部分可能有问题 需要再确认
     */
    public function extraCharge()
    {
        Helper::deprecatedLog("CommodityStorageManager::extraCharge");
        $busyTime = $this->getChargeManagerBusyTimeConfig();
        if (count($busyTime) != 2) {
            return null;
        }
        $originPrice = $this->chargeable->getCurrentPrice();

        //处于免租期或非旺季区间内，无旺季附加费
        if ($originPrice <= 0 || !$this->today->isBetween($busyTime[0], $busyTime[1])) {
            return null;
        }

        $count = $this->chargeable->mounted_count;
        list($originVolume, $volume, $totalVolume) = $this->calcVolume($this->commodity->volume('m', 4), $count);
        $charge = round(0.1 * $totalVolume, 2);

        // @codingStandardsIgnoreStart
        $this->newMessage[] = "旺季附加费{$charge}";
        Helper::writeLog("commodity-storage-charge", "小包：{$this->commodity->barCode}, 体积：{$totalVolume}, 数量:{$count}, 旺季附加费: {$charge}");
        // @codingStandardsIgnoreEnd

        return new ChargeItem(static::getChargeName('CHARGE_NAME_STORAGE_BUSY_SEASON_ADDITIONAL'), $charge, [
            'discount' => [
                'value' => $this->chargeable->getStorageBusySeasonAddtionChargeDiscount(),
                'operator' => "*"
            ],
        ]);
    }
}
