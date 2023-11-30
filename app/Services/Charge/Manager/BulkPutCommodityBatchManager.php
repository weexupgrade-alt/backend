<?php

namespace App\Services\Charge\Manager;

use App\BulkCommodity;
use App\BulkStorageBoxItem;
use App\BulkWarehousesPutCommodityBatch;
use App\DimensionConverter;
use App\Exceptions\ChargeException;
use App\Helper;
use App\Services\Charge\ChargeItem;
use App\Services\Charge\Schedule\ScheduleDealer;
use App\Services\Notify\NotifyServer;
use App\Warehouse;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class BulkPutCommodityBatchManager extends ChargeManager
{
    // TODO 2023-11-29 延期旺季附加费时间 2024-12-30
    private $busyTime = ['2024-12-30 00:00:00', '2025-03-31 23:59:59'];
    private $today;

    // 执行扣费的周期(天)
    private $costTerm = 1;

    public $newMessage = [];

    protected $chargeableBoxItems = null;

    protected $bulkCommodity = null;

    public static function getAllChargeables()
    {
        $query = BulkStorageBoxItem::chargeableItemsQuery();

        $commodityBatchMap = [];
        $resultCollect = new Collection();
        foreach ($query->get() as $v) {
            $v->setAppends([]);
            if (!$v->storage_batch_id) {
                try {
                    //NotifyServer::sendError('该BulkStorageBoxItem找不到所属 storage_batch 记录, 无法扣费：id='.$v->id);
                    ScheduleDealer::setNeedForCheckId(ScheduleDealer::BulkStorageBoxItemNoBatch, $v->id);
                } catch (\Exception $e) {
                }
                continue;
            }
            if (!isset($commodityBatchMap[$v->storage_batch_id])) {
                $commodityBatchMap[$v->storage_batch_id] = [];
            }
            if (!isset($commodityBatchMap[$v->storage_batch_id][$v->commodity_id])) {
                $commodityBatch = BulkWarehousesPutCommodityBatch::query()
                    ->where('parent_batch_id', $v->storage_batch_id)
                    ->where('commodity_id', $v->commodity_id)
                    ->first();
                if (!$commodityBatch) {
                    try {
                        NotifyServer::sendError('该BulkStorageBoxItem找不到所属 commodity_batch 记录, 无法扣费：id=' . $v->id);
                    } catch (\Exception $e) {
                    }
                    continue;
                }
                $resultCollect->add($commodityBatch);
                $commodityBatchMap[$v->storage_batch_id][$v->commodity_id] = 1;
            }
        }

        return $resultCollect;
    }

    public function __construct(BulkWarehousesPutCommodityBatch $putCommodityBatch)
    {
        // 大宗储位，非转运，按货型及库龄收费
        $this->chargeable = $putCommodityBatch;
        $this->today = Carbon::now();

        if ($this->isBoundSchedule()) {
            return;
        }

        $this->busyTime = [
            Carbon::parse($this->busyTime[0]),
            Carbon::parse($this->busyTime[1]),
        ];

        $this->bulkCommodity = $this->chargeable->commodity;
    }

    protected function getChargeableBoxItems()
    {
        if (is_null($this->chargeableBoxItems)) {
            $this->chargeableBoxItems = $this->chargeable->chargeableBoxItems();
        }
        return $this->chargeableBoxItems;
    }

    private function lastPaidAt(BulkStorageBoxItem $boxItem)
    {
        $scheduleDate = $this->scheduleService->getScheduleDate();
        return Carbon::parse($scheduleDate . ' ' . $this->scheduleService::PAID_AT_STATIC_TIME);
    }

    private function nextPaidAt(BulkStorageBoxItem $boxItem)
    {
        return $this->lastPaidAt($boxItem)->addDays($this->costTerm);
    }

    private function refreshPaidAt()
    {
        DB::transaction(function () {
            $executedAt = $this->today;
            foreach ($this->getChargeableBoxItems() as $_boxItem) {
                $_boxItem->last_executed_at = $executedAt;
                $_boxItem->last_paid_at = $this->lastPaidAt($_boxItem);
                $_boxItem->next_paid_at = $this->nextPaidAt($_boxItem);
                $_boxItem->save();
            }
        });
    }

    private function getWarehouseCode()
    {
        $warehouse = Warehouse::singleton($this->meta['warehouse_id']);
        return $warehouse->code;
    }

    private function calcVolume($volumeOfMeter, $count)
    {
        // 体积换算 cm转换成m. 精度取小数4位
        $originVolume = sprintf("%f", $volumeOfMeter);
        //体积计算，不足0.001立方米按0.001立方米计算
        $volume = ceil($originVolume * 1000)  / 1000;
        // 计算总体积 ，精度也是按照 0.001 立方米计算
        $totalVolume = ceil($volume * $count * 1000) / 1000;

        return [$originVolume, $volume, $totalVolume];
    }

    /**
     * @throws
     */
    public function chargeItemsPeriodically()
    {
        if (Helper::isAliUser($this->chargeable->user_id)) {
            return [];
        }

        return collect([
            $this->getStorageCharge(),
            $this->extraCharge(),
        ])->filter(function ($item, $key) {
            return $item && $item->base() > 0;
        })->toArray();
    }

    /**
     * @throws
     */
    public function executeChargePeriodically()
    {
        $meta = $this->priceTable();
        //{{{  //TODO 此段为硬编码，20220613微信聊天记录：boxItems太多溢出暂时这样处理
        if (isset($meta['items'])) {
            foreach ($meta['items'] as $_k => $_v) {
                if (isset($_v['logMeta']) && count($_v['logMeta']) > 1600) {
                    Helper::writeLog('debug', 'PUT_BATCH| had unset logMeta |' . $this->chargeable->id);
                    $meta['items'][$_k]['logMeta'] = [];
                }
            }
        }
        //}}}

        $totalPrice = $this->totalPrice();
        if (count($this->newMessage) > 0) {
            $message = implode(";", array_unique($this->newMessage));
        } else {
            $message = '仓库' . $this->getWarehouseCode() . ' 大宗储位仓租扣费' . $this->chargeable->id;
        }

        return $this->executeAtomicCharge($totalPrice, $message, null, null, $meta, true);
    }

    protected function subDoChargeBefore()
    {
        $this->refreshPaidAt();
    }

    /**
     * @throws
     */
    public function getStorageCharge()
    {
        $boxItems = $this->getChargeableBoxItems();
        Helper::WriteLog('charge_schedule', 'BulkStorageBoxItemCommodityManager getChargeableBoxItems: ' . $this->chargeable->id . '|' . json_encode($boxItems->toArray()));
        $logMetaList = [];
        $totalChargeMoney = 0;

        //先对item检查一遍，再逐一计费，并累加
        foreach ($boxItems as $_boxItem) {
            $lastExecuted = $_boxItem->last_executed_at;
            if ($lastExecuted && Carbon::parse($lastExecuted)->diffInHours($this->today) < 12) {
                throw new ChargeException("last_paid_at was executed in 12 hours. itemId=" . $_boxItem->id);
            }
            if ($_boxItem->commodity_id !== $this->chargeable->commodity_id) {
                throw new \Exception("boxItem commodity_id not equal to batch commodity_id. itemId=" . $_boxItem->id);
            }
        }
        $totalCommodityCount = 0;
        $batchStartPaidAt = null;
        $priceTable = BulkStorageBoxItem::getBulkPriceTable($this->bulkCommodity->user_id, $this->meta['warehouse_id']);
        $bulkDiscount = $this->bulkCommodity->user->getBulkStorageDiscount($this->meta['warehouse_id']);

        foreach ($boxItems as $_boxItem) {
            $totalCommodityCount += $_boxItem->mounted_count;
            list($chargeMoney, $logMeta) = $this->getBoxItemCharge($_boxItem, $this->bulkCommodity, $priceTable, $bulkDiscount);
            $totalChargeMoney += $chargeMoney;
            $logMetaList[] = $logMeta;

            if (isset($logMeta['start_paid_at']) && is_object($logMeta['start_paid_at'])) {
                if (!$batchStartPaidAt || $logMeta['start_paid_at']->lt($batchStartPaidAt)) {
                    $batchStartPaidAt = $logMeta['start_paid_at'];
                }
            }
        }

        //任何批次如果不为0，则至少收1美分
        if ($totalChargeMoney > 0) {
            $totalChargeMoney = max(0.01, round($totalChargeMoney, 2));
        } else {
            $totalChargeMoney = round($totalChargeMoney, 2);
        }

        //扣费的流水备注 - XX产品条码，在XX仓库，X日-X日，数量X，仓租X
        $batchStartPaidAtText = $batchStartPaidAt ? $batchStartPaidAt->format('Y-m-d') : '?';
        $this->newMessage[] = "{$this->bulkCommodity->barCode}, 在{$this->getWarehouseCode()}, {$batchStartPaidAtText}~{$this->today->toDateString()}, 数量:{$totalCommodityCount}, 仓租:{$totalChargeMoney}";

        return new ChargeItem(static::getChargeName('CHARGE_NAME_STORAGE'), $totalChargeMoney, [], [], $logMetaList);
    }

    /**
     * @param BulkStorageBoxItem $boxItem
     * @param BulkCommodity $bulkCommodity
     * @param array $priceTable
     * @param $bulkDiscount
     * @return array
     * @throws ChargeException
     * @throws \App\Exceptions\InventoryException
     * @throws \App\Exceptions\LogicException
     */
    protected function getBoxItemCharge(BulkStorageBoxItem $boxItem, BulkCommodity $bulkCommodity, array $priceTable, $bulkDiscount)
    {
        $currentStorageHistory = $boxItem->container()->currentHistory();
        $releasedAt = $currentStorageHistory->released_at;
        if ($releasedAt) {
            throw new ChargeException("released_at bulk storage found. itemId=" . $boxItem->id);
        }
        if ($currentStorageHistory->isTransport()) {
            throw new ChargeException("Bulk storage charge of box item can't be from transport container. itemId=" . $boxItem->id);
        }

        // 开始计仓储费的时间 = 开始占用储位的时间；免租期通过 price_table 控制
        $startPaidAt = Carbon::parse($boxItem->put_on_at)->startOfHour();

        $this->meta["nextFeeStartedAt"] = $this->lastPaidAt($boxItem)->format('Y-m-d');
        $this->meta["nextFeeEndedAt"] = $this->nextPaidAt($boxItem)->format('Y-m-d');

        if ($boxItem->mounted_count <= 0) {
            throw new ChargeException("bulk item mounted_count is 0");
        }

        // 货型
        $commodityType =  $bulkCommodity->getCommodityType();
        // 库龄
        $putOnDays =  $boxItem->putOnDays();
        // 获取当前库龄所处的价格区间
        $putOnDayRange = $boxItem->getCurrentPrice($priceTable, true);
        // 库存
        $count = $boxItem->mounted_count;

        list($originVolume, $volume, $totalVolume) = $this->calcVolume($bulkCommodity->volume('m', 4), $count);
        //这里的价格计算都要保持足够精度，留待合并
        $originPrice = $boxItem->getCurrentPrice($priceTable);
        $charge = $originPrice * $totalVolume;
        $discount = $boxItem->getStorageChargeDiscountByPath($bulkDiscount, "{$commodityType}.{$putOnDayRange}");
        $finalCharge = ChargeManager::countMoneyByDiscount($charge, $discount, 6);

        $logMeta = [
            'batch_id' => $this->chargeable->id,
            'item_id' => $boxItem->id,
            'commodity_id' => $bulkCommodity->id,
            'last_executed_at' => $this->today,
            'last_paid_at' => $this->lastPaidAt($boxItem),
            'next_paid_at' => $this->nextPaidAt($boxItem),
            'start_paid_at' => $startPaidAt,
            'diff_in_hours' => $this->lastPaidAt($boxItem)->diffInHours($startPaidAt),
            'meta' => $this->meta,
            'commodity_type' => $commodityType,
            'putOnDays' => $putOnDays,
            'weight' => $bulkCommodity->weight,
            'length' => $bulkCommodity->length,
            'width' => $bulkCommodity->width,
            'height' => $bulkCommodity->height,
            'length_m' => (new DimensionConverter($bulkCommodity->length, 'cm'))->getDimensionInUnit('m', 4),
            'width_m'  => (new DimensionConverter($bulkCommodity->width, 'cm'))->getDimensionInUnit('m', 4),
            'height_m'  => (new DimensionConverter($bulkCommodity->height, 'cm'))->getDimensionInUnit('m', 4),
            'originVolume' => (string)$originVolume,
            'volume' => $volume,
            'totalVolume' =>  $totalVolume,
            'count' => $count,
            'originPrice' => $originPrice,
            'charge' => $charge,
            'discount' => $discount,
            'finalCharge' => $finalCharge,
            'detail' => "单商品原始体积（立方米）： $originVolume, 单商品计算后体积 : ceil($originVolume *1000) / 1000) = $volume, 总体积： ceil($volume * $count) =  $totalVolume ,金额计算 round($originPrice * $totalVolume ,2) = $charge",
        ];
        Helper::writeLog("bulk-storage-charge", "大宗：ID:{$boxItem->id}, 商品:{$bulkCommodity->barCode}"  . ", 仓租计费明细:" . json_encode($logMeta, JSON_UNESCAPED_SLASHES));

        return [$finalCharge, $logMeta];
    }

    /**
     * @throws
     */
    public function extraCharge()
    {
        //处于非旺季区间内，无旺季附加费
        if (!$this->today->isBetween($this->busyTime[0], $this->busyTime[1])) {
            return null;
        }

        $boxItems = $this->getChargeableBoxItems();
        $priceTable = BulkStorageBoxItem::getBulkPriceTable($this->bulkCommodity->user_id, $this->meta['warehouse_id']);

        $totalChargeMoney = 0;
        $totalCommodityCount = 0;
        foreach ($boxItems as $_boxItem) {
            $totalCommodityCount += $_boxItem->mounted_count;
            $itemChargeRes = $this->boxItemExtraCharge($_boxItem, $this->bulkCommodity, $priceTable);
            if (!is_null($itemChargeRes)) {
                list($chargeMoney) = $itemChargeRes;
                $totalChargeMoney += $chargeMoney;
            }
        }

        $totalChargeMoney = round($totalChargeMoney, 2);
        //$this->newMessage[] = "{$this->bulkCommodity->barCode}, 在{$this->getWarehouseCode()}, {$this->today->toDateString()}, 数量:{$totalCommodityCount}, 旺季附加费:{$totalChargeMoney}";
        $this->newMessage[] = "旺季附加费:{$totalChargeMoney}";
        return new ChargeItem(static::getChargeName('CHARGE_NAME_STORAGE_BUSY_SEASON_ADDITIONAL'), $totalChargeMoney);
    }

    /**
     * @param BulkStorageBoxItem $boxItem
     * @param BulkCommodity $bulkCommodity
     * @param $priceTable
     * @return array|null
     * @throws \Exception
     * 旺季附加费
     */
    protected function boxItemExtraCharge(BulkStorageBoxItem $boxItem, BulkCommodity $bulkCommodity, $priceTable)
    {
        $originPrice =  $boxItem->getCurrentPrice($priceTable);

        //处于免租期内，无旺季附加费
        if ($originPrice <= 0) {
            return null;
        }

        $count = $boxItem->mounted_count;
        list($originVolume, $volume, $totalVolume) = $this->calcVolume($bulkCommodity->volume('m', 4), $count);
        //这里的价格计算都要保持足够精度，留待合并
        $charge = 0.1 * $totalVolume;
        $discount = $boxItem->getStorageBusySeasonAddtionChargeDiscount();
        $finalCharge = ChargeManager::countMoneyByDiscount($charge, $discount, 6);

        Helper::writeLog("bulk-storage-charge", "大宗：ID:{$boxItem->id}, 商品:{$bulkCommodity->barCode}, 体积：{$totalVolume}, 数量:{$count}, 折前{$charge}, 折扣{$discount}, 旺季附加费: {$finalCharge}");

        return [$finalCharge];
    }
}
