<?php

namespace App\Services\Charge\Manager;

use App\BulkCommodity;
use App\BulkStorageBoxItem;
use App\BulkWarehousesPutCommodityBatch;
use App\BulkWarehouseStorage;
use App\Commodity;
use App\Exceptions\ChargeException;
use App\Helper;
use App\Services\Charge\ChargeItem;
use App\Services\Charge\Schedule\ScheduleDealer;
use App\Services\Notify\Feishu;
use App\Services\Notify\NotifyServer;
use App\Services\UserPanel\UserPanelService;
use App\Warehouse;
use App\WarehousesPutCommodityBatch;
use App\WarehousesStorage;
use App\WarehousesStorageCommodity;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ReturnBulkStorageHistoryManager extends PutCommodityBatchManager
{
    // 执行扣费的周期(天)
    private $costTerm = 1;

    public $newMessage = [];

    protected $chargeableBoxItems = null;

    protected $commodity = null;

    public static function getAllChargeables()
    {
        $query = WarehousesStorageCommodity::query()
            // 有免租期的存在，所以在组织数据的时候排除还未到扣费时间的批次
            // 此处和非转运保持一致，不用担心免租期的问题
            // ->where('next_paid_at', '<=', Carbon::now())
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
                $commodityBatch = WarehousesPutCommodityBatch::query()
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
        $storageTable = (new WarehousesStorage())->getTable();
        $boxItemTable = (new WarehousesStorageCommodity())->getTable();
        $boxItemQuery = WarehousesStorageCommodity::query()->select(["{$boxItemTable}.storage_batch_id", "{$boxItemTable}.commodity_id"])
            ->leftJoin($storageTable . ' as s', function ($join) use ($boxItemTable) {
                $join->on($boxItemTable . '.warehouse_id', '=', 's.warehouse_id')
                    ->on($boxItemTable . '.commodity_id', '=', 's.commodity_id')
                    ->on($boxItemTable . '.container_id', '=', DB::Raw('s.container_id::bigint'))
                    ->on($boxItemTable . '.storage_area', '=', 's.storage_area')
                    ->whereNull('s.release_at');
            })->where('mounted_count', '>', 0)
            ->where('s.is_transport', '=', false)
            ->where($boxItemTable . '.source', '=', BulkWarehouseStorage::SOURCE_RETURN_PLAN_ENTRY)
            ->whereNull('released_at');
        $query = WarehousesPutCommodityBatch::query()->whereRaw("(parent_batch_id,commodity_id) in (" . $boxItemQuery->toSql() . ')', $boxItemQuery->getBindings());
        return $query->count();
    }

    /**
     * @return array
     * @throws ChargeException
     */
    public function chargeItemsPeriodically()
    {
        return collect([
            $this->getStorageCharge(),
            $this->extraCharge(),
        ])->filter(function ($item, $key) {
            return $item && $item->base() > 0;
        })->toArray();
    }

    // 重写组织数据来源
    protected function getChargeableBoxItems()
    {
        if (is_null($this->chargeableBoxItems)) {
            $query = WarehousesStorageCommodity::query()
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

            $query->where('storage_batch_id', $this->chargeable->parent_batch_id);
            $query->where('commodity_id', $this->chargeable->commodity_id);

            $this->chargeableBoxItems = $query->get();
        }
        return $this->chargeableBoxItems;
    }
    /**
     * 获取退仓储位费价格表
     * 用户面板配置 > 用户单独配置 > 通用配置
     * 最终价格表将按上述优先级覆盖
     */
    private function getPriceTable($userId, $warehouseId)
    {
        $service = app('user_panel');
        $panelConfig = $service->getVendorConfig(
            $userId,
            $warehouseId,
            UserPanelService::NAME_VENDOR_SYS_STORAGE,
            UserPanelService::TYPE_RETURN_PLAN,
            'price_table'
        ) ?: [];

        // 价格表通用配置文件
        $filePath = Helper::getCurrencyData([
            Warehouse::CURRENCY_USD => config_path() . '/storage/price_table/return_plan.csv',
            Warehouse::CURRENCY_CAD => config_path() . '/storage/price_table/return_plan_cad.csv',
        ], null, $warehouseId);
        $priceTableFilePath = $filePath;
        $priceTable = ["price_table" => Helper::readCsv($priceTableFilePath)];
        // 价格表用户单独配置文件
        /** @var string $userPath */
        $userPath = Helper::getCurrencyData([
            Warehouse::CURRENCY_USD => config_path() . "/storage/price_table/{$userId}/return_plan.csv",
            Warehouse::CURRENCY_CAD => config_path() . "/storage/price_table/{$userId}/return_plan_cad.csv",
        ], null, $warehouseId);
        $userConfig = file_exists($userPath) ? Helper::readCsv($userPath) : [];
        // 存在用户自定义价格表则覆盖
        if (!empty($userConfig)) {
            $userConfig = collect($userConfig)->filter()->all();
            $priceTable = array_merge(
                $priceTable,
                ["price_table" => $userConfig]
            );
        }
        // 存在自定义价格表则覆盖
        if (!empty($panelConfig)) {
            $panelConfig = collect($panelConfig)->filter()->all();
            $priceTable = array_merge(
                $priceTable,
                ["price_table" => $panelConfig]
            );
        }
        return $priceTable;
    }


    /**
     * 获取退仓储位费
     * 延用大宗非转运逻辑，只是获取价格表和折扣不同
     */
    public function getStorageCharge()
    {
        $boxItems = $this->getChargeableBoxItems();
        Helper::WriteLog('charge_schedule', 'ReturnBulkStorageHistoryManager getChargeableBoxItems: ' . $this->chargeable->id . '|' . json_encode($boxItems->toArray()));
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
        $priceTable = $this->getPriceTable($this->commodity->user_id, $this->meta['warehouse_id']);
        $discount = $this->chargeable->getRawStorageChargeDiscount();

        /** @var WarehousesStorageCommodity $_boxItem */
        foreach ($boxItems as $_boxItem) {
            $totalCommodityCount += $_boxItem->mounted_count;
            list($chargeMoney, $logMeta) = $this->getBoxItemCharge($_boxItem, $this->commodity, $priceTable, $discount);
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
        $this->newMessage[] = "{$this->commodity->barCode}, 在{$this->getWarehouseCode()}, {$batchStartPaidAtText}~{$this->today->toDateString()}, 数量:{$totalCommodityCount}, 退仓仓租:{$totalChargeMoney}";

        return new ChargeItem(static::getChargeName('CHARGE_NAME_STORAGE'), $totalChargeMoney, [], [], $logMetaList);
    }
    /**
     * @param WarehousesStorageCommodity $boxItem
     * @param Commodity $commodity
     * @param $priceTable
     * @return array|null
     * @throws \Exception
     * 退仓旺季附加费
     */
    protected function boxItemExtraCharge(WarehousesStorageCommodity $boxItem, Commodity $commodity, $priceTable)
    {
        $chargePrice = 0.1; // 退仓旺季附加费的单价
        $originPrice = $boxItem->getCurrentPrice($priceTable);

        //处于免租期内，无旺季附加费
        if ($originPrice <= 0) {
            return null;
        }

        $count = $boxItem->mounted_count;
        list($originVolume, $volume, $totalVolume) = $this->calcVolume($commodity->volume('m', 4), $count);
        //这里的价格计算都要保持足够精度，留待合并
        $charge = $chargePrice * $totalVolume;
        $discount = $boxItem->getStorageBusySeasonAddtionChargeDiscount();
        $finalCharge = ChargeManager::countMoneyByDiscount($charge, $discount, 6);

        Helper::writeLog("return-plan-charge", "大宗：ID:{$boxItem->id}, 商品:{$commodity->barCode}, 体积：{$totalVolume}, 数量:{$count}, 折前{$charge}, 折扣{$discount}, 旺季附加费: {$finalCharge}");

        return [$finalCharge];
    }
}
