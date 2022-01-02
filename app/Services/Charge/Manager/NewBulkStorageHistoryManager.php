<?php

namespace App\Services\Charge\Manager;

use App\BulkStorageBox;
use App\BulkStorageBoxItem;
use App\BulkStorageHistory;
use App\Helper;
use App\RangeMatcher;
use App\Services\Charge\ChargeItem;
use App\Services\Notify\Feishu;
use App\Warehouse;
use Carbon\Carbon;
use LogicException;

class NewBulkStorageHistoryManager extends ChargeManager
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
        $lastExecuted = $this->chargeable->last_executed_at;
        if ($lastExecuted && Carbon::parse($lastExecuted)->diffInHours($this->today) < 12) {
            Feishu::sendNotifyText("last_paid_at was executed in 12 hours. " . json_encode([$this->chargeable->id, $lastExecuted]));
        }

        $this->chargeable->last_executed_at = $this->today;
        $this->chargeable->last_paid_at = $this->lastPaidAt();
        $this->chargeable->next_paid_at = $this->nextPaidAt();
        $this->chargeable->save();
    }

    private function getWarehouseCode()
    {
        $warehouse = Warehouse::find($this->meta['warehouse_id']);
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
        if (count($this->newMessage) > 0){
            $message = implode(";",$this->newMessage);
        }else{
            $message = '仓库' . $this->getWarehouseCode() . ' 大宗储位仓租扣费' . $this->chargeable->container->container_id;
        }

        return $this->executeAtomicCharge($totalPrice, $message, null, null, null, true);
    }

    public function doChargeSuccess()
    {
        $this->refreshPaidAt();
    }

    public function getStorageCharge()
    {
        $releasedAt = $this->chargeable->released_at;
        if ($releasedAt) {
            Feishu::sendNotifyText("released_at bulk storage found. " . json_encode([$this->chargeable->id, $releasedAt]));
        }

        // 开始计仓储费的时间 = 开始占用储位的时间 + 免租期
        $startPaidAt = Carbon::parse($this->chargeable->held_at)->startOfHour()->addDays(BulkStorageHistory::FREE_DAYS);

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
        }else {
            //价格表配置文件
            $priceTableFilePath = config_path() . '/storage/price_table/bulk_commodity.csv';
            $priceTable = Helper::readCsv($priceTableFilePath);

            $items = BulkStorageBoxItem::whereIn('box_id', $ids)->get();
            $calc_process = [];
            foreach($items as $item) {
                //获取货物类型
                $commodityType = $item->commodity->getCommodityType();
                //库龄
                $putOndays = $item->putOnDays();
                //体积
                $volume = $item->commodity->volume('m');

                $calc_process[] = [
                    'commodity_type' => $calc_process,
                    'putOnDays' => $putOndays,
                    'weight' => $item->commodity->weight,
                    'length' => $item->commodity->length,
                    'width' => $item->commodity->width,
                    'height' => $item->commodity->height,
                    'volume' => $volume,
                    'count' => $item->mounted_count,
                ];

                foreach ($priceTable as $record) {
                    $dayRange = $record['days'];

                    $mather = new RangeMatcher($dayRange);

                    if ($mather->matching($putOndays)) {

                        try {
                            $commodityType = trim(strtolower($commodityType));
                            $originPrice = $record[$commodityType] ?? $record[$commodityType];
                        } catch (\ErrorException $e) {
                            throw new LogicException('Cant find price of bulk commodity type ' . $commodityType);
                        }

                        Helper::WriteLog('bulk-storage-charge', '[containerId]' . $containerId .'[commodityType]' . $commodityType . '[putOndays]' . $putOndays . '[charge]' . round($originPrice, 2) * $volume * $item->mounted_count);
                        $charge += round($originPrice, 2) * $volume * $item->mounted_count;

                        //扣费的流水备注 - XX产品条码，在XX仓库，X日-X日，数量X，仓租X
                        $this->newMessage[$item->commodity->id] = "{$item->commodity->barCode},在{$this->getWarehouseCode()},{$this->today->toDateString()},数量{$item->mounted_count},仓租{$charge}";
                    }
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
    public function extraCharge() {

        $ids = BulkStorageBox::where('container_id', $this->chargeable->container_id)->pluck('id');
        $items = BulkStorageBoxItem::whereIn('box_id', $ids)->get();
        $charge = 0;
        foreach($items as $item) {
            //体积
            $volume = $item->commodity->volume('m');

            $charge += $this->isBusy == true ? ceil(0.1 * $volume * $item->mounted_count) : 0;
            \Log::info("[volume]" . $volume . '[count]' .  $item->mounted_count . '[charge]' .  $charge);

        }

        return new ChargeItem(static::CHARGE_NAME_STORAGE_BUSY_SEASON_ADDITIONAL, $charge, [
            'discount' => [
                'value' => $this->chargeable->getStorageChargeDiscount(),
                'operator' => "*"
            ]
        ]);
    }
}
