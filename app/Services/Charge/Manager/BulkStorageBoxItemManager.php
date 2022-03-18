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

class BulkStorageBoxItemManager extends ChargeManager
{
    private $busyTime = ['2022-01-01 00:00:00' , '2022-12-31 23:59:59'];

    private $today;

    // 执行扣费的周期(天)
    private $costTerm;

    private $newMessage = [];

    public function __construct(BulkStorageBoxItem $currentStorage)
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
        //TODO BulkStorageBoxItem补充扣费时间信息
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
            $message = '仓库' . $this->getWarehouseCode() . ' 大宗储位仓租扣费' . $this->chargeable->container_id;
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

        // 开始计仓储费的时间 = 开始占用储位的时间(免租期通过price table 控制)
        $startPaidAt = Carbon::parse($this->chargeable->held_at)->startOfHour();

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

          // 判断仓库是否存在库存
        if ($this->chargeable->mounted_count <= 0) {

            return null;
        }

        Helper::WriteLog('bulk-storage-charge', json_encode($logMeta));

        $charge = 0;
        $isTransport = $this->chargeable->currentContainer()->type == 'transport_truck' || $this->chargeable->currentContainer()->type == 'transport_box';


        //获取货物类型
        $commodityType =  $this->chargeable->commodity->getCommodityType();
        //库龄
        $putOndays =  $this->chargeable->putOnDays();

        //转运大宗储位，仓租按箱收取，即每箱固定N美金(暂定为一箱0.1美金)
        if ($isTransport) {
            $charge = 0.1;
            $calc_process = [
                'type' => $this->chargeable->currentContainer()->type,
                'boxIds' => $this->chargeable->box_id
            ];


            Helper::writeLog("charge-20-test-log", "大宗转运仓租：类型{$this->chargeable->currentContainer()->type}" . "箱子:{$this->chargeable->box_id}" . ", 仓租:{$charge}, 储位详情：" . json_encode($this->chargeable));
        } else {
            $calc_process = [];

            //库存数
            $count = $this->chargeable->mounted_count;

            //体积换算
            $originVolume = sprintf("%f",  $this->chargeable->commodity->volume('m', 4)); //体积换算 cm转换成m. 精度取小数4位
            $volume = ceil($originVolume * 1000)  / 1000; //体积计算，不足0.001立方米按0.001立方米计算
            $totalVolume = ceil($volume * $count); //计算总体积 ，不足1立方米的按1立方米算

            $originPrice = $this->chargeable->getCurrentPrice();
            $todayCharge = round($originPrice * $totalVolume, 2);

            Helper::WriteLog('bulk-storage-charge', '[containerId]' . $containerId . '[commodityType]' . $commodityType . '[putOndays]' . $putOndays . '[charge]' . $todayCharge);

            //获取折扣
            $storageDiscount = $this->chargeable->getStorageChargeDiscount('CommodityType.PutOnDays', $isTransport);
            $todayCharge =  $storageDiscount > 0 ? $todayCharge *  $storageDiscount : $todayCharge;

            $charge += $todayCharge;

            $calc_process[] = [
                'commodity_type' => $commodityType,
                'putOnDays' => $putOndays,
                'weight' => $this->chargeable->commodity->weight,
                'length' => $this->chargeable->commodity->length,
                'width' => $this->chargeable->commodity->width,
                'height' => $this->chargeable->commodity->height,
                'length_m' => (new DimensionConverter($this->chargeable->commodity->length, 'cm'))->getDimensionInUnit('m', 4),
                'width_m'  => (new DimensionConverter($this->chargeable->commodity->width, 'cm'))->getDimensionInUnit('m', 4),
                'height_m'  => (new DimensionConverter($this->chargeable->commodity->height, 'cm'))->getDimensionInUnit('m', 4),
                'originVolume' => (string)$originVolume,
                'volume' => $volume,
                'totalVolume' =>  $totalVolume,
                'count' => $count,
                'originPrice' => $originPrice,
                'charge' => $todayCharge,
                'detail' => "单商品原始体积（立方米）： $originVolume, 单商品计算后体积 : ceil($originVolume *1000) / 1000) = $volume, 总体积： ceil($volume * $count) =  $totalVolume ,金额计算 round($originPrice * $totalVolume ,2) = $charge",
            ];
            //扣费的流水备注 - XX产品条码，在XX仓库，X日-X日，数量X，仓租X
            $this->newMessage[$this->chargeable->commodity->id] = "{$this->chargeable->commodity->barCode},在{$this->getWarehouseCode()},{$this->today->toDateString()},数量{$this->chargeable->mounted_count},仓租{$charge}";
            if (Str::contains($this->chargeable->commodity->SKU, 'STORAGE_20_BULK_TEST_')) {
                Helper::writeLog("charge-20-test-log", "大宗：{$this->chargeable->commodity->SKU}" . $this->newMessage[$this->chargeable->commodity->id] . ", 仓租计费明细:" . json_encode($calc_process, JSON_UNESCAPED_SLASHES));
            }

        }

        return new ChargeItem(static::CHARGE_NAME_STORAGE, $charge, [
            'discount' => [
                // TODO 每个产品的库龄和货型单独算折扣
                'value' => $this->chargeable->getStorageChargeDiscount('CommodityType.PutOnDays', $isTransport),
                'operator' => "*"
            ]
        ]);
    }

    /**
     * 旺季附加费
     *
     * @return void
     */
    public function extraCharge()
    {
        $charge = 0;

        $isTransport = $this->chargeable->currentContainer()->type == 'transport_truck' || $this->chargeable->currentContainer()->type == 'transport_box';
        if ($isTransport) {
            $originPrice = 0.1;
        }else {
            $originPrice =  $this->chargeable->getCurrentPrice();
        }

        //如果originPrice等于0表示商品出于免租期，不收取旺季附加费
        if ($originPrice > 0 && ($this->today >= $this->busyTime[0]  && $this->today <= $this->busyTime[1])) {
            //体积换算
            $originVolume = sprintf("%f",  $this->chargeable->commodity->volume('m', 4)); //体积换算 cm转换成m. 精度取小数4位
            $volume = ceil($originVolume * 1000)  / 1000; //体积计算，不足0.001立方米按0.001立方米计算
            $totalVolume = ceil($volume *  $this->chargeable->mounted_count); //计算总体积 ，不足1立方米的按1立方米算

            $busyCharge =round(0.1 * $totalVolume, 2);
            $charge += $busyCharge;


            Helper::writeLog("charge-20-test-log", "大宗：{ $this->chargeable->commodity->SKU}" .  "体积：{$totalVolume}, 数量:{ $this->chargeable->mounted_count} 旺季附加费:" . $busyCharge);
        }

        return new ChargeItem(static::CHARGE_NAME_STORAGE_BUSY_SEASON_ADDITIONAL, $charge, [
            'discount' => [
                'value' => $this->chargeable->getStorageBusySeasonAddtionChargeDiscount(),
                'operator' => "*"
            ]
        ]);
    }
}
