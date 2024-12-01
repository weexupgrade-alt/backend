<?php

namespace App\Services\Charge\Manager;

use App\Commodity;
use App\WarehouseStorage;
use App\Exceptions\ChargeException;
use App\Helper;
use App\PutawayWarehouseCommodityBatch;
use App\Services\Charge\ChargeItem;
use App\Services\Charge\Schedule\ScheduleDealer;
use App\Services\Notify\Feishu;
use App\Services\Notify\NotifyServer;
use App\Warehouse;
use App\WarehouseStorageBoxCommodity;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * @deprecated 大宗小包合并 仓储费合并，此manager已废弃。全部使用PutCommodityBatchManager小包ChargeManager
 */
class BulkPutCommodityBatchManager extends ChargeManager
{
    // TODO 2024-11-30 延期旺季附加费时间 2025-12-30
    //@todo 2024-11-30 旺季仓储费的计费逻辑这部分可能有问题 需要再确认
    // ReturnBulkStorageHistoryManager 中会继承 busyTime(旺季附加费时间) 和 today 属性
    protected $busyTime = ['2025-12-30 00:00:00', '2026-03-31 23:59:59'];
    protected $today;

    // 执行扣费的周期(天)
    private $costTerm = 1;

    public $newMessage = [];

    protected $chargeableBoxItems = null;

    protected $bulkCommodity = null;

    public static function getAllChargeables()
    {
        $query = WarehouseStorageBoxCommodity::chargeableItemsQuery();
        self::getMountedCountRealAllChargeablesCountCache();

        $commodityBatchMap = [];
        $resultCollect = new Collection();
        foreach ($query->get() as $v) {
            $v->setAppends([]);
            if (!$v->storage_batch_id) {
                try {
                    //NotifyServer::sendError('该WarehouseStorageBoxCommodity找不到所属 storage_batch 记录, 无法扣费：id='.$v->id);
                    ScheduleDealer::setNeedForCheckId(ScheduleDealer::BULKSTORAGEBOXITEMNOBATCH, $v->id);
                } catch (\Exception $e) {
                }
                continue;
            }
            if (!isset($commodityBatchMap[$v->storage_batch_id])) {
                $commodityBatchMap[$v->storage_batch_id] = [];
            }
            if (!isset($commodityBatchMap[$v->storage_batch_id][$v->commodity_id])) {
                $commodityBatch = PutawayWarehouseCommodityBatch::query()
                    ->where('parent_batch_id', $v->storage_batch_id)
                    ->where('commodity_id', $v->commodity_id)
                    ->first();
                if (!$commodityBatch) {
                    try {
                        NotifyServer::sendError('该WarehouseStorageBoxCommodity找不到所属 commodity_batch 记录, 无法扣费：id=' . $v->id, [Feishu::TAG_CHARGE], Feishu::LEVEL_ERROR);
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

    public static function getMountedCountRealAllChargeablesCountCache()
    {
        $startTime = microtime(true);
        $count = self::getMountedCountRealAllChargeablesCount();
        $key = 'CHARGE_SCHEDULE:' . get_called_class() . ':' . Carbon::now()->format('Y-m-d');
        Helper::WriteLog('charge_schedule', 'getMountedCountRealAllChargeablesCountCache count=' . $count . ',key=' . $key . ',time=' . number_format((microtime(true) - $startTime) * 1000, 2));
        return Cache::put($key, $count, 3600 * 3 + 1800);
    }

    /**
     * 以储位箱子表为主表关联储位表获取当前储位费计费总数
     * @return int
     */
    public static function getMountedCountRealAllChargeablesCount()
    {
        $storageTable = (new WarehouseStorage())->getTable();
        $boxItemTable = (new WarehouseStorageBoxCommodity())->getTable();
        $boxItemQuery = WarehouseStorageBoxCommodity::query()->select(["{$boxItemTable}.storage_batch_id", "{$boxItemTable}.commodity_id"])
            ->leftJoin($storageTable . ' as s', function ($join) use ($boxItemTable) {
                $join->on($boxItemTable . '.warehouse_id', '=', 's.warehouse_id')
                    ->on($boxItemTable . '.commodity_id', '=', 's.commodity_id')
                    ->on($boxItemTable . '.container_id', '=', DB::Raw('s.container_id::bigint'))
                    ->on($boxItemTable . '.storage_area', '=', 's.storage_area')
                    ->whereNull('s.release_at');
            })->where('mounted_count', '>', 0)
            ->where('s.is_transport', '=', false)
            ->where($boxItemTable . '.source', '!=', WarehouseStorage::SOURCE_RETURN_PLAN_ENTRY)
            ->whereNull('released_at');
        $query = PutawayWarehouseCommodityBatch::query()->whereRaw("(parent_batch_id,commodity_id) in (" . $boxItemQuery->toSql() . ')', $boxItemQuery->getBindings());
        return $query->count();
    }

    public function __construct(PutawayWarehouseCommodityBatch $putCommodityBatch)
    {
        Helper::deprecatedLog('BulkPutCommodityBatchManager');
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

    protected function lastPaidAt(WarehouseStorageBoxCommodity $boxItem)
    {
        $scheduleDate = $this->scheduleService->getScheduleDate();
        return Carbon::parse($scheduleDate . ' ' . $this->scheduleService::PAID_AT_STATIC_TIME);
    }

    protected function nextPaidAt(WarehouseStorageBoxCommodity $boxItem)
    {
        return $this->lastPaidAt($boxItem)->addDays($this->costTerm);
    }

    protected function refreshPaidAt()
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

    protected function getWarehouseCode()
    {
        $warehouse = Warehouse::singleton($this->meta['warehouse_id']);
        return $warehouse->code;
    }

    protected function calcVolume($volumeOfMeter, $count)
    {
        // 体积换算 cm转换成m. 精度取小数4位
        $originVolume = sprintf("%f", $volumeOfMeter);
        //体积计算，不足0.001立方米按0.001立方米计算
        $volume = ceil($originVolume * 1000) / 1000;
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

        // 递归处理 某些字段精度损失问题，函数有详细说明
        $meta = $this->convertSpecificKeysToStrings($meta);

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
            if (intval($_boxItem->commodity_id) !== intval($this->chargeable->commodity_id)) {
                throw new \Exception("boxItem commodity_id not equal to batch commodity_id. itemId=" . $_boxItem->id);
            }
        }
        $totalCommodityCount = 0;
        $batchStartPaidAt = null;
        $priceTable = WarehouseStorageBoxCommodity::getBulkPriceTable($this->bulkCommodity->user_id, $this->meta['warehouse_id']);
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
     * @param WarehouseStorageBoxCommodity $boxItem
     * @param Commodity $bulkCommodity
     * @param array $priceTable
     * @param $bulkDiscount
     * @return array
     * @throws ChargeException
     * @throws \App\Exceptions\InventoryException
     * @throws \App\Exceptions\LogicException
     */
    protected function getBoxItemCharge(WarehouseStorageBoxCommodity $boxItem, Commodity $bulkCommodity, array $priceTable, $bulkDiscount)
    {
        $currentStorageHistory = $boxItem->container->currentHistory();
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
        $commodityType = $bulkCommodity->getCommodityType();
        // 库龄
        $putOnDays = $boxItem->putOnDays();
        // 获取当前库龄所处的价格区间
        // $putOnDayRange = $boxItem->getCurrentPrice($priceTable, true);
        // 库存
        $count = $boxItem->mounted_count;

        list($originVolume, $volume, $totalVolume) = $this->calcVolume($bulkCommodity->volume('m', 4), $count);
        //这里的价格计算都要保持足够精度，留待合并
        $originPrice = $boxItem->getCurrentPrice($priceTable);
        $charge = $originPrice * $totalVolume;
        $discount = $boxItem->getStorageChargeDiscountByPath($bulkDiscount, $commodityType, $putOnDays);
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
            'originVolume' => (string)$originVolume,
            'volume' => $volume,
            'totalVolume' => $totalVolume,
            'count' => $count,
            'originPrice' => $originPrice,
            'charge' => $charge,
            'discount' => $discount,
            'finalCharge' => $finalCharge,
            'detail' => "单商品原始体积（立方米）： $originVolume, 单商品计算后体积 : ceil($originVolume *1000) / 1000 = $volume, 总体积： ceil($volume * $count) =  $totalVolume ,金额计算 round($originPrice * $totalVolume ,2) = $charge",
        ];
        Helper::writeLog("bulk-storage-charge", "大宗：ID:{$boxItem->id}, 商品:{$bulkCommodity->barCode}" . ", 仓租计费明细:" . json_encode($logMeta, JSON_UNESCAPED_SLASHES));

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
        $priceTable = WarehouseStorageBoxCommodity::getBulkPriceTable($this->bulkCommodity->user_id, $this->meta['warehouse_id']);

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
     * @param WarehouseStorageBoxCommodity $boxItem
     * @param Commodity $bulkCommodity
     * @param $priceTable
     * @return array|null
     * @throws \Exception
     * 旺季附加费
     */
    protected function boxItemExtraCharge(WarehouseStorageBoxCommodity $boxItem, Commodity $bulkCommodity, $priceTable)
    {
        $originPrice = $boxItem->getCurrentPrice($priceTable);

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
