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

class BulkStorageHistoryManager extends ChargeManager
{
    private $isBusy = true;

    private $today;

    // 执行扣费的周期(天)
    private $costTerm;

    private $newMessage = [];

    public function __construct(BulkStorageHistory $currentStorage)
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
            $this->extraCharge(),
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
            $message = '仓库' . $this->getWarehouseCode() . ' 大宗储位仓租扣费' . $this->chargeable->container->container_id;
        }

        return $this->executeAtomicCharge($totalPrice, $message, null, null, null, true);
    }

    protected function _doChargeBefore()
    {
        $this->refreshPaidAt();
    }

    public function getStorageCharge()
    {
        $releasedAt = $this->chargeable->released_at;
        if ($releasedAt) {
            Feishu::sendNotifyText("released_at bulk storage found. " . json_encode([$this->chargeable->id, $releasedAt]));
            return null;
        }

        $lastExecuted = $this->chargeable->last_executed_at;
        if ($lastExecuted && Carbon::parse($lastExecuted)->diffInHours($this->today) < 12) {
            Feishu::sendNotifyText("last_paid_at was executed in 12 hours. " . json_encode([$this->chargeable->id, $lastExecuted]));
            return null;
        }

        // 开始计仓储费的时间 = 开始占用储位的时间(免租期通过price table 控制)
        // $startPaidAt = Carbon::parse($this->chargeable->held_at)->startOfHour()->addDays(BulkStorageHistory::FREE_DAYS);
        $startPaidAt = Carbon::parse($this->chargeable->held_at)->startOfHour();

        // 当下扣费提前收取的费用周期 = 上次扣费的周期结束日期开始，加15天，到下次扣费周期的开始日期结束
        $this->meta["nextFeeStartedAt"] = $this->lastPaidAt()->format('Y-m-d');
        $this->meta["nextFeeEndedAt"] = $this->nextPaidAt()->format('Y-m-d');

        $containerId = $this->chargeable->container_id;
        $divInHours = $this->lastPaidAt()->diffInHours($startPaidAt) % (15 * 24);

        $logMeta = [
            'last_executed_at' => $this->today,
            'last_paid_at' => $this->lastPaidAt(),
            'next_paid_at' => $this->nextPaidAt(),
            'start_paid_at' => $startPaidAt,
            'diff_in_hours' => $this->lastPaidAt()->diffInHours($startPaidAt),
            'div_in_hours' => $divInHours,
            'meta' => $this->meta,
            'container_id' => $containerId,
        ];

        if ($divInHours != 0) {
            // throw new ChargeException("Validate current paid % start paid != 0");
        }

        if (!$releasedAt) {
            // 判断仓库是否存在库存
            $ids = BulkStorageBox::where('container_id', $containerId)->pluck('id');
            $totalMountedCount = BulkStorageBoxItem::whereIn('box_id', $ids)->get()->filter(function ($item, $key) {
                return $item->mounted_count >= 0;
            })->sum("mounted_count");

            if ($totalMountedCount <= 0) {
                return null;
            }
        }

        Helper::WriteLog('bulk-storage-charge', json_encode($logMeta));

        $charge = 0;

        //转运大宗储位，仓租按箱收取，即每箱固定N美金(暂定为一箱0.1美金)
        if ($this->chargeable->type == 'transport_truck' || $this->chargeable->type == 'transport_box') {
            $boxIds = BulkStorageBoxItem::whereIn('box_id', $ids)->get()->filter(function ($item, $key) {
                return $item->mounted_count >= 0;
            })->groupBy("box_id")->count();
            \Log::info("boxIds:" . $boxIds);
            $charge = 0.1 * $boxIds; //ids是当前储位下所有箱子
            $calc_process = [
                'type' => $this->chargeable->type,
                'boxIds' => $boxIds
            ];
            $detail = BulkStorageBoxItem::select(['commodity_id', 'count', 'box_id', 'mounted_count', 'put_on_at'])->whereIn("box_id", $ids)->get()->toArray();
            Helper::writeLog("charge-20-test-log", "大宗转运仓租：类型{$this->chargeable->type}" . "箱子数{$boxIds}" . ", 仓租:{$charge}, 储位详情：" . json_encode($detail));
        } else {
            $items = BulkStorageBoxItem::whereIn('box_id', $ids)->get();
            $calc_process = [];
            foreach ($items as $item) {
                //获取货物类型
                $commodityType = $item->commodity->getCommodityType();
                //库龄
                $putOndays = $item->putOnDays();
                //库存数
                $count = $item->mounted_count;

                //体积换算
                $originVolume = sprintf("%f", $item->commodity->volume('m', 4));//体积换算 cm转换成m. 精度取小数4位
                $volume = ceil($originVolume * 1000)  / 1000; //体积计算，不足0.001立方米按0.001立方米计算
                $totalVolume = ceil($volume * $count); //计算总体积 ，不足1立方米的按1立方米算

                $originPrice = $item->getCurrentPrice();
                $todayCharge = round($originPrice * $totalVolume, 2);

                Helper::WriteLog('bulk-storage-charge', '[containerId]' . $containerId . '[commodityType]' . $commodityType . '[putOndays]' . $putOndays . '[charge]' . $todayCharge);

                $charge += $todayCharge;

                $calc_process[] = [
                    'commodity_type' => $commodityType,
                    'putOnDays' => $putOndays,
                    'weight' => $item->commodity->weight,
                    'length' => $item->commodity->length,
                    'width' => $item->commodity->width,
                    'height' => $item->commodity->height,
                    'length_m' => (new DimensionConverter($item->commodity->length, 'cm'))->getDimensionInUnit('m', 4),
                    'width_m'  => (new DimensionConverter($item->commodity->width, 'cm'))->getDimensionInUnit('m', 4),
                    'height_m'  => (new DimensionConverter($item->commodity->height, 'cm'))->getDimensionInUnit('m', 4),
                    'originVolume' => (string)$originVolume,
                    'volume' => $volume,
                    'totalVolume' =>  $totalVolume,
                    'count' => $item->mounted_count,
                    'originPrice' => $originPrice,
                    'charge' => $todayCharge,
                    'detail' => "单商品原始体积（立方米）： $originVolume, 单商品计算后体积 : ceil($originVolume *1000) / 1000) = $volume, 总体积： ceil($volume * $count) =  $totalVolume ,金额计算 round($originPrice * $totalVolume ,2) = $charge",
                ];
                //扣费的流水备注 - XX产品条码，在XX仓库，X日-X日，数量X，仓租X
                $this->newMessage[$item->commodity->id] = "{$item->commodity->barCode},在{$this->getWarehouseCode()},{$this->today->toDateString()},数量{$item->mounted_count},仓租{$charge}";
                if (Str::contains($item->commodity->SKU, 'STORAGE_20_BULK_TEST_')) {
                    Helper::writeLog("charge-20-test-log", "大宗：{$item->commodity->SKU}" . $this->newMessage[$item->commodity->id] . ", 仓租计费明细:" . json_encode($calc_process,JSON_UNESCAPED_SLASHES));
                }
            }
        }

        $discountPerItem = $this->chargeable->getStorageChargeDiscount();
        $operator = $discountPerItem > 0 ? "+"  : "-";
        $discountPerItem = $discountPerItem !== null ? abs($discountPerItem) : null;

        // $charge = 1 * $this->costTerm;
        // $discount = $discountPerItem * $this->costTerm;
        return new ChargeItem(static::CHARGE_NAME_STORAGE, $charge, [
            'discount' => [
                'value' => $discountPerItem,
                'operator' => $operator
            ],
            'calc_process' => $calc_process //计算过程的中间值
        ]);
    }

    /**
     * 旺季附加费
     *
     * @return void
     */
    public function extraCharge()
    {

        $ids = BulkStorageBox::where('container_id', $this->chargeable->container_id)->pluck('id');
        $items = BulkStorageBoxItem::whereIn('box_id', $ids)->get();
        $charge = 0;
        foreach ($items as $item) {
            $originPrice = $item->getCurrentPrice();
            //如果originPrice等于0表示商品出于免租期，不收取旺季附加费
            if ($originPrice > 0) {
                //体积换算
                $originVolume = sprintf("%f", $item->commodity->volume('m', 4));//体积换算 cm转换成m. 精度取小数4位
                $volume = ceil($originVolume * 1000)  / 1000; //体积计算，不足0.001立方米按0.001立方米计算
                $totalVolume = ceil($volume * $item->mounted_count); //计算总体积 ，不足1立方米的按1立方米算

                $busyCharge = $this->isBusy == true ? round(0.1 * $totalVolume, 2) : 0;
                $charge += $busyCharge;
                \Log::info("[volume]" . $volume . '[count]' .  $item->mounted_count . '[charge]' .  $charge);
            }

            if (Str::contains($item->commodity->SKU, 'STORAGE_20_BULK_TEST_')) {
                Helper::writeLog("charge-20-test-log", "大宗：{$item->commodity->SKU}" .  "体积：{$totalVolume}, 数量:{$item->mounted_count} 旺季附加费:" . $busyCharge);
            }


        }

        return new ChargeItem(static::CHARGE_NAME_STORAGE_BUSY_SEASON_ADDITIONAL, $charge, [
            'discount' => [
                'value' => $this->chargeable->getStorageChargeDiscount(),
                'operator' => "*"
            ]
        ]);
    }
}
