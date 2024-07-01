<?php

namespace App\Services\Charge\Manager;

use App\BulkStorageBoxItem;
use App\BulkWarehousesPutCommodityBatch;
use App\BulkWarehouseStorage;
use App\Exceptions\ChargeException;
use App\Helper;
use App\Services\Charge\Schedule\ScheduleDealer;
use App\Services\Notify\Feishu;
use App\Services\Notify\NotifyServer;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ReturnBulkStorageHistoryManager extends BulkPutCommodityBatchManager
{
    private $today;

    // 执行扣费的周期(天)
    private $costTerm = 1;

    public $newMessage = [];

    protected $chargeableBoxItems = null;

    protected $bulkCommodity = null;

    public static function getAllChargeables()
    {
        $query = BulkStorageBoxItem::query()
            // 有免租期的存在，所以在组织数据的时候排除还未到扣费时间的批次
            // 此处和非转运保持一致，不用担心免租期的问题
//            ->where('next_paid_at', '<=', Carbon::now())
            ->where('mounted_count', '>', 0)
            ->whereHas('batch', function ($query) {
                // 从上架批次这里只拿取退仓的数据来源
                return $query->where('source', BulkWarehouseStorage::SOURCE_RETURN_PLAN_ENTRY);
            })
            ->whereHas('box.container', function ($query) {
                // 由于拿的是所有的大宗的批次，会涉及到转运批次，所以此处去除转运部分的
                return $query->where('is_transport', false);
            });

        $query->setEagerLoads([]);
        self::getMountedCountRealAllChargeablesCountCache();

        $commodityBatchMap = [];
        $resultCollect = new Collection();
        foreach ($query->get() as $v) {
            $v->setAppends([]);
            if (!$v->storage_batch_id) {
                try {
                    //NotifyServer::sendError('该BulkStorageBoxItem找不到所属 storage_batch 记录, 无法扣费：id='.$v->id);
                    ScheduleDealer::setNeedForCheckId(ScheduleDealer::BULKSTORAGEBOXITEMNOBATCH, $v->id);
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
                        NotifyServer::sendError('该BulkStorageBoxItem找不到所属 commodity_batch 记录, 无法扣费：id=' . $v->id, [Feishu::TAG_CHARGE], Feishu::LEVEL_ERROR);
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
        $storageTable = (new BulkWarehouseStorage())->getTable();
        $boxItemTable = (new BulkStorageBoxItem())->getTable();
        $boxItemQuery = BulkStorageBoxItem::query()->select("{$boxItemTable}.storage_batch_id", "{$boxItemTable}.commodity_id")
            ->leftJoin($storageTable . ' as s', function ($join) use ($boxItemTable) {
                $join->on($boxItemTable . '.warehouse_id', '=', 's.warehouse_id')
                    ->on($boxItemTable . '.commodity_id', '=', 's.commodity_id')
                    ->on($boxItemTable . '.container_id', '=', DB::Raw('s.container_id::bigint'))
                    ->on($boxItemTable . '.storage_area', '=', 's.storage_area')
                    ->whereNull('s.release_at');
            })->where('mounted_count', '>', 0)
            ->where('s.is_transport', '=', false)
            ->where('s.source', '=', BulkWarehouseStorage::SOURCE_RETURN_PLAN_ENTRY)
            ->whereNull('released_at');
        $query = BulkWarehousesPutCommodityBatch::query()->whereRaw("(parent_batch_id,commodity_id) in (" . $boxItemQuery->toSql() . ')', $boxItemQuery->getBindings());
        return $query->count();
    }

    /**
     * 如果这里确定了 不收旺季附加费，那么这里删除掉旺季附加费的扣除
     * @return array
     * @throws ChargeException
     */
    public function chargeItemsPeriodically()
    {
        return collect([
            $this->getStorageCharge(),
            // 如果这里确定了 不收旺季附加费，那么这里删除掉旺季附加费的扣除
            $this->extraCharge(),
        ])->filter(function ($item, $key) {
            return $item && $item->base() > 0;
        })->toArray();
    }

    // 重写组织数据来源
    protected function getChargeableBoxItems()
    {
        if (is_null($this->chargeableBoxItems)) {
            $query = BulkStorageBoxItem::query()
                // 有免租期的存在，所以在组织数据的时候排除还未到扣费时间的批次
                ->where('next_paid_at', '<=', Carbon::now())
                ->where('mounted_count', '>', 0)
                ->whereHas('batch', function ($query) {
                    // 从上架批次这里只拿取退仓的数据来源
                    return $query->where('source', BulkWarehouseStorage::SOURCE_RETURN_PLAN_ENTRY);
                });
            $query->setEagerLoads([]);

            $query->where('storage_batch_id', $this->chargeable->parent_batch_id);
            $query->where('commodity_id', $this->chargeable->commodity_id);

            $this->chargeableBoxItems = $query->get();
        }
        return $this->chargeableBoxItems;
    }

    // 退仓部分暂不考虑折扣
    // https://github.com/zipto/backend-app/issues/172#issuecomment-1001058669
    public function getStorageChargeDiscount()
    {
        return 1;
    }

//    public function getStorageCharge()
//    {
//        $lastExecuted = $this->chargeable->last_executed_at;
//        if ($lastExecuted && Carbon::parse($lastExecuted)->diffInHours($this->today) < 12) {
//            throw new ChargeException("last_paid_at was executed in 12 hours.");
//        }
//
//        $releasedAt = $this->chargeable->released_at;
//        if ($releasedAt) {
//            Feishu::sendNotifyText("released_at bulk storage found. " . json_encode([$this->chargeable->id, $releasedAt]), Feishu::LEVEL_WARN, [
//                Feishu::TAG_STORAGE,
//            ]);
//        }
//
//        // 开始计仓储费的时间 = 开始占用储位的时间 + 免租期
//        $startPaidAt = Carbon::parse($this->chargeable->held_at)->startOfHour()->addDays(BulkStorageHistory::FREE_DAYS);
//
//        // 当下扣费提前收取的费用周期 = 上次扣费的周期结束日期开始，加15天，到下次扣费周期的开始日期结束
//        $this->meta["nextFeeStartedAt"] = $this->lastPaidAt()->format('Y-m-d');
//        $this->meta["nextFeeEndedAt"] = $this->nextPaidAt()->format('Y-m-d');
//
//        $containerId = $this->chargeable->container_id;
//        $divInHours = $this->lastPaidAt()->diffInHours($startPaidAt) % (15 * 24);
//
//        if ($divInHours != 0) {
//            // throw new ChargeException("Validate current paid % start paid != 0");
//        }
//
//        if (!$releasedAt) {
//            // 判断仓库是否存在库存
//            $ids = BulkStorageBox::where('container_id', $containerId)->pluck('id');
//            $totalMountedCount = BulkStorageBoxItem::whereIn('box_id', $ids)->get()->filter(function ($item, $key) {
//                return $item->mounted_count >= 0;
//            })->sum("mounted_count");
//
//            if ($totalMountedCount <= 0) {
//                return null;
//            }
//        }
//
//        $charge = 1 * $this->costTerm;
//
//        $logMeta = [
//            'last_executed_at' => $this->today,
//            'last_paid_at' => $this->lastPaidAt(),
//            'next_paid_at' => $this->nextPaidAt(),
//            'start_paid_at' => $startPaidAt,
//            'diff_in_hours' => $this->lastPaidAt()->diffInHours($startPaidAt),
//            'div_in_hours' => $divInHours,
//            'meta' => $this->meta,
//            'container_id' => $containerId,
//            'cost_term' => $this->costTerm,
//            'originPrice' => 1,
//            'charge' => $charge
//        ];
//        Helper::WriteLog('bulk-storage-charge-15days', json_encode($logMeta));
//
//        $this->newMessage[] = '仓库' . $this->getWarehouseCode() . ' 大宗储位仓租扣费' . $this->chargeable->container->join_container_id . ',仓租:' . $charge;
//        return new ChargeItem(static::getChargeName('CHARGE_NAME_STORAGE'), $charge, [
//            'discount' => [
//                'value' => $this->getStorageChargeDiscount(),
//                'operator' => "*"
//            ]
//        ], [], $logMeta);
//    }
}
