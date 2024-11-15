<?php

namespace App;

use App\Exceptions\LogicException as ExceptionsLogicException;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\Models\WarehouseStoragePutawayHoldLog;
use App\Models\WarehouseStorageTask;
use App\Services\CommodityMerge\BaseData;
use App\Services\CommodityMerge\MergeCommodity;
use App\Services\DataType\Scopes\DataTypeScope;
use App\Services\Notify\Feishu;
use App\Services\SnowflakeService;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use LogicException;
use OwenIt\Auditing\Contracts\Auditable;

class CommodityPlan extends AppModel implements Auditable
{
    use \OwenIt\Auditing\Auditable;
    use SoftDeletes;
    use HasSnowflakePrimary;

    protected $table = 'commodity_plans';

    protected $fillable = [
        'plan_type',
        'user_id',
        'from_commodity_id',
        'to_commodity_id',
        'state',
        'from_SKU',
        'from_barCode',
    ];

    /**
     * 表单验证字段中文对照表
     * @var string[]
     */
    public static $validationAttributes = [
        'id'                => '产品处理计划',
        'fromCommodityIds'  => '来源产品',
        'planType'          => '计划类型',
        'toCommodity'       => '目标产品',
    ];

    public const STATE_DRAFT = 'draft'; // 草稿
    public const STATE_PROCESSING = 'processing'; // 处理中
    public const STATE_WAITING_FOR_BUSINESS_END = 'waiting_for_business_end'; // 等待业务完成
    public const STATE_PROCESSED = 'processed'; // 已处理
    public const STATE_DELETED = 'deleted'; // 已删除

    public const PLAN_TYPE_PRESERVE = 'preserve'; // 保留
    public const PLAN_TYPE_DELETE = 'delete'; // 删除
    public const PLAN_TYPE_MODIFY = 'modify'; // 修改
    public const PLAN_TYPE_MERGE = 'merge'; // 合并

    public static $planTypesMap = [
        self::PLAN_TYPE_PRESERVE,
        self::PLAN_TYPE_DELETE,
        self::PLAN_TYPE_MODIFY,
        self::PLAN_TYPE_MERGE,
    ];

    /**
     * user
     * @return BelongsTo
     */
    public function user()
    {
        return $this->belongsTo(User::class);
    }

    /**
     * fromCommodity
     * @return HasOne
     */
    public function fromCommodity()
    {
        return $this->hasOne(Commodity::class, 'id', 'from_commodity_id')->withoutGlobalScope(DataTypeScope::class)->withTrashed();
    }

    /**
     * toCommodity
     * @return HasOne
     */
    public function toCommodity()
    {
        return $this->hasOne(UniqueCommodity::class, 'id', 'to_commodity_id')->withTrashed();
    }

    /**
     * 确认处理计划
     */
    public function confirm()
    {
        $mergeManager = new MergeCommodity($this->id, $this);
        $mergeManager->merge();

        // 计划确认以后，把除了计划中的来源商品以外的其他商品，按照「保留」类型的计划进行处理
        if (self::STATE_DRAFT != $this->refresh()->state) {
            $fromCommodityIds = CommodityPlan::query()
                ->where('to_commodity_id', $this->to_commodity_id)
                ->pluck('from_commodity_id')
                ->toArray();

            $uniqueCommoditiesAfterProcess = Commodity::query()
                ->withoutGlobalScope(DataTypeScope::class)
                ->whereDoesntHave('commodityPlan') // 过滤已经创建计划的商品
                ->where('user_id', $this->user_id)
                ->where('SKU', $this->from_SKU)
                ->whereNotIn('id', $fromCommodityIds)
                ->get();

            // 实际情况应该只有一个，如果还有多个不做处理（采用其他类型继续进行处理）
            if (1 == $uniqueCommoditiesAfterProcess->count()) {
                // 判断 SKU、barCode 在唯一表是否已存在
                if (
                    UniqueCommodity::query()
                        ->where('SKU', $uniqueCommoditiesAfterProcess->first()->SKU)
                        ->exists()
                    || UniqueCommodity::query()
                    ->where('barCode', $uniqueCommoditiesAfterProcess->first()->barCode)
                    ->exists()
                ) {
                    throw  new ExceptionsLogicException(
                        '产品：' . $uniqueCommoditiesAfterProcess->first()->id . ' - ' . $uniqueCommoditiesAfterProcess->first()->SKU . ' - SKU 或 barCode 已存在不能自动创建保留计划',
                        422
                    );
                }

                DB::transaction(function () use ($uniqueCommoditiesAfterProcess) {
                    $uniqueCommodityAfterProcess = $uniqueCommoditiesAfterProcess->first();
                    $uniqueCommodity = UniqueCommodity::create($uniqueCommodityAfterProcess->toArray());
                    // 保留这里应该插入原商品的 id
                    $uniqueCommodity->id = $uniqueCommodityAfterProcess->id;
                    $uniqueCommodity->save();

                    CommodityPlan::create([
                        'plan_type'         => self::PLAN_TYPE_PRESERVE,
                        'state'             => self::STATE_PROCESSED,
                        'user_id'           => $this->user_id,
                        'from_commodity_id' => $uniqueCommodityAfterProcess->id,
                        'to_commodity_id'   => $uniqueCommodity->id,
                        'from_SKU'          => $uniqueCommodityAfterProcess->SKU,
                        'from_barCode'      => $uniqueCommodityAfterProcess->barCode,
                    ]);

                    // 把来源商品的 unique_commodity_id 更新为处理计划的 to_commodity_id
                    $uniqueCommodityAfterProcess->unique_commodity_id = $uniqueCommodity->id;
                    $uniqueCommodityAfterProcess->save();
                });
            }
        }
    }

    /**
     * 作废处理计划
     */
    public function cancel()
    {
        DB::transaction(function () {
            $this->state = self::STATE_DELETED;
            $this->save();

            // 作废时清除掉来源商品的 unique_commodity_id
            $this->fromCommodity->unique_commodity_id = null;
            $this->fromCommodity->save();

            // 删除唯一产品表的记录
            if ($this->toCommodity) {
                // 如果是 delete 类型执行应删除
                if (self::PLAN_TYPE_DELETE == $this->plan_type) {
                    $this->toCommodity->forceDelete();
                } else {
                    $this->toCommodity->delete();
                }
            }

            $this->delete();
        });
    }

    /**
     * 一对多处理
     * @return void
     */
    public function oneToManyMerge()
    {
//        // 查询关联方案
//        $allCommodityPlan = CommodityPlan::query()
//            ->where('to_commodity_id', $this->to_commodity_id)
//            ->get();
//
//        // 进行一些简单的验证
//        $allCommodityId = $allCommodityPlan->pluck('from_commodity_id')->toArray();
//        $allCommodity = Commodity::query()
//            ->withoutGlobalScope(DataTypeScope::class)
//            ->whereIn('id', $allCommodityId)
//            ->get();
//        if ($allCommodity->count() <= 1) {
//            return;
//        }
//        if ($allCommodity->pluck('user_id')->unique()->count() > 1) {
//            $errMeg = '【产品合并计划】' . PHP_EOL . '需要合并的产品用户不一致：方案ID：' . $this->id;
//            Helper::writeLog('commodity-run-merge', $errMeg);
//            throw new \Exception($errMeg);
//        }
//        // 查看小包产品的数量如果大于1 则报错， 一对多有且只能是 一个小包产品对应多个大宗产品
//        $commodityCount = $allCommodity->filter(function ($commodity) {
//            return $commodity->data_type == 'commodity';
//        })->count();
//        if ($commodityCount > 1) {
//            $errMeg = '【产品合并计划】' . PHP_EOL . '一对多合并存在多个小包产品：方案ID：' . $this->id;
//            Helper::writeLog('commodity-run-merge', $errMeg);
//            throw new \Exception($errMeg);
//        }
//
//        // 开始进行合并，首先拿到最终合并的产品数据
//        /** @var UniqueCommodity|null $toCommodity */
//        $toCommodity = $this->toCommodity;
//
//        if (is_null($toCommodity)) {
//            $errMeg = '【产品合并计划】' . PHP_EOL . '没有查找到最终合并的产品：方案ID：' . $this->id;
//            Helper::writeLog('commodity-run-merge', $errMeg);
//            throw new \Exception($errMeg);
//        }
//
//        // 拿取原本小包产品
//        $commodity = $allCommodity->filter(function ($commodity) {
//            return $commodity->data_type == 'commodity';
//        })->first();
//
//        if ($commodity) {
//            // 拿取原本小包产品id
//            $minCommodityId = $commodity->id;
//            // 创建新的小包产品，同时删除原本的小包产品
//            $newCommodity = new Commodity($toCommodity->toArray());
//            $newCommodity->data_type = 'commodity';
//
//            // 修改原本小包产品id
//            // 删除原本小包数据
//            $commodity->id = $newCommodity->id;
//            $commodity->save();
//            $commodity->delete();
//
//            // 修改新建产品的id为原本小包产品id
//            $newCommodity->id = $minCommodityId;
//
//            // 设置新建小包产品的 unique_commodity_id 为计划的 to_commodity_id
//            $newCommodity->unique_commodity_id = $toCommodity->id;
//
//            $newCommodity->save();
//
//            //小包产品处理完毕，去除产品锁定
//            $key = vsprintf(BaseData::COMMODITY_MERGE_LOCK_FOR_COMMODITY_ID, [$minCommodityId]);
//            Cache::forget($key);
//            // 合并计划改为已完成
//            $minCommodityPlan = $allCommodityPlan->filter(function ($item) use ($minCommodityId) {
//                return $item->from_commodity_id == $minCommodityId;
//            })->first();
//            $minCommodityPlan->state = CommodityPlan::STATE_PROCESSED;
//            $minCommodityPlan->save();
//            Helper::writeLog('commodity-run-merge', "【产品计划完成】计划id：{$minCommodityPlan->id}。产品ID：{$minCommodityPlan->from_commodity_id}");
//        }
//
//        // 开始处理大宗产品，直接创建大宗产品，删除其他大宗产品
//        $bulkCommodityIds = [];
//        $allCommodity->filter(function ($item) {
//            return $item->data_type == 'bulk_commodity';
//        })->each(function ($item) use (&$bulkCommodityIds) {
//            $bulkCommodityIds[] = $item->id;
//            $item->delete();
//        });
//        // 新建大宗产品
//        $newBulkCommodity = new Commodity($toCommodity->toArray());
//        $newBulkCommodity->data_type = 'bulk_commodity';
//
//        // 设置新建大宗产品的 unique_commodity_id 为计划的 to_commodity_id
//        $newBulkCommodity->unique_commodity_id = $toCommodity->id;
//        $newBulkCommodity->save();
//
//        // 处理出入库日志
//        // 记录每个仓库的库存数量, 都是相同仓库，那么出入库日志记录的剩余数量是要累加的。
//        $inventoryQuantity = [];
//        foreach ($bulkCommodityIds as $bulkCommodityId) {
//            $bulkCommodity = $allCommodity->filter(function ($item) use ($bulkCommodityId) {
//                return $item->id == $bulkCommodityId;
//            })->first();
//            // 不从出入库日志来反写出入库日志了，直接查询产品对应的库存数，根据库存数来进行零星下架，并且给新的产品零星上架
//            $commodityStorageItems = DB::table('v2_warehouses_storage_box_commodities')
//                // 区分不同仓库，不同储位，不同发货区域来处理，发货区域不同储位编号相同其实就是两个储位
//                ->select(['warehouse_id', 'container_id', 'storage_area', 'commodity_id', DB::raw("sum(mounted_count) as mounted_count")])
//                ->where('commodity_id', $bulkCommodityId)
//                ->where('mounted_count', '>', 0)
//                ->whereNull('deleted_at')
//                ->groupBy(['warehouse_id', 'container_id', 'storage_area', 'commodity_id'])
//                ->get()
//                // 区分不同仓库来处理
//                ->groupBy('warehouse_id')
//                ->toArray();
//
//            // 统一请求request_id
//            $request_id = SnowflakeService::getInstance()->getRequestId();
//
//            foreach ($commodityStorageItems as $warehouseId => $items) {
//                // 记录当前仓库总的库存数
//                $allMountedCount = 0;
//                foreach ($items as $tempCommodityItem) {
//                    $allMountedCount += $tempCommodityItem->mounted_count;
//                }
//                foreach ($items as $commodityItem) {
//                    // 整理数据：
//                    // 查询对应储位
//                    $storage = BulkWarehouseStorage::query()
//                        ->where([
//                            'warehouse_id' => $commodityItem->warehouse_id,
//                            'storage_area' => $commodityItem->storage_area,
//                            'container_id' => $commodityItem->container_id,
//                        ])->first();
//
//                    // 单次的下架上架出入库日志备注，使用相同的uuid
//                    $uuid = Str::uuid();
//                    $date = now()->format('Ymd');
//                    // 这里就是当前储位的库存，给库存全下了
//                    $remark = "产品预处理合并 - {$date} - {$uuid} - ";
//                    $remark .= "条码：{$bulkCommodity->barCode} / SKU：{$bulkCommodity->SKU} / 储位：{$commodityItem->container_id} 的库存 {$commodityItem->mounted_count}, ";
//                    $remark .= "数据迁移至新产品条码：{$newBulkCommodity->barCode} / SKU：{$newBulkCommodity->SKU} / 储位：{$commodityItem->container_id} - ";
//                    $delintingRemark = $remark . " - 原产品库存清零";
//                    $listingRemark = $remark . " - 新产品库存上架";
//
//                    // 以下备注记录到日志
//                    $logRemark = "产品预处理合并 - {$date} - {$uuid} - ";
//                    $logRemark .= "转移旧产品ID：{$bulkCommodity->id} / 条码：{$bulkCommodity->barCode} / SKU：{$bulkCommodity->SKU} / 储位：{$commodityItem->container_id} 的库存，";
//                    $logRemark .= "合并至新产品ID：{$newBulkCommodity->id} / 条码：{$newBulkCommodity->barCode} / SKU：{$newBulkCommodity->SKU} / 储位：{$commodityItem->container_id}";
//                    $delintingLogRemark = $logRemark . " - 原储位库存下架清零";
//                    $listingLogRemark = $logRemark . " - 新储位库存上架";
//                    // 记录一条下架的以及对应的上架的记录
//                    Helper::writeLog('commodity-merge-inventory-log', $delintingLogRemark);
//                    Helper::writeLog('commodity-merge-inventory-log', $listingLogRemark);
//
//                    // 开始处理下架记录
//                    $log = new BulkWarehouseInventoryLog();
//                    $log->storage_area = $commodityItem->storage_area;
//                    $log->container_type = $storage->container_type;
//                    $log->container_id = strval($storage->id); //储位的id字;
//                    $log->container = $commodityItem->container_id; // 储位的编号字;
//                    // 老的大宗id
//                    $log->commodity_id = $bulkCommodityId;
//                    $log->user_id = $newBulkCommodity->user_id;
//                    $log->warehouse_id = $commodityItem->warehouse_id;
//                    $log->before_quantity = $allMountedCount;
////                    $log->before_quantity = $commodityItem->mounted_count;
//                    $log->after_quantity = ($allMountedCount - $commodityItem->mounted_count);
//                    $log->add_quantity = 0;
//                    $log->deduce_quantity = $commodityItem->mounted_count;
//                    $log->remark = $delintingRemark;
//                    $log->total_quantity = strval($allMountedCount - $commodityItem->mounted_count);
//                    $log->before_maxcount = $storage->maxcount;
//                    $log->after_maxcount = $storage->maxcount;
//                    $log->data_type = 'bulk_commodity';
//                    $log->event = InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE;
//                    $log->change_method = InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY;
//                    $log->request_id = $request_id;
//                    $log->meta = [];
//                    $log->save();
//
//                    $allMountedCount -= $commodityItem->mounted_count;
//
//                    // 记录产品在对应储位的累加数据
//                    // 初始化存储数据
//                    if (empty($inventoryQuantity[$warehouseId])) {
//                        $inventoryQuantity[$warehouseId] = [0];
//                    }
//                    // 获取上一次的数量
//                    $lastQuantityIndex = count($inventoryQuantity[$warehouseId]) - 1;
//                    // 现在需要存入的数量
//                    $nowQuantity = $inventoryQuantity[$warehouseId][$lastQuantityIndex] + intval($commodityItem->mounted_count);
//                    $inventoryQuantity[$warehouseId][] = $nowQuantity;
//
//                    $beforeQuantity = $inventoryQuantity[$warehouseId][$lastQuantityIndex];
//                    $afterQuantity = $inventoryQuantity[$warehouseId][$lastQuantityIndex + 1];
//
//                    // 对应的下架之后，要在进行上架，使用新产品上架，
//                    $log = new BulkWarehouseInventoryLog();
//                    $log->storage_area = $commodityItem->storage_area;
//                    $log->container_type = $storage->container_type;
//                    $log->container_id = strval($storage->id); //储位的id字;
//                    $log->container = $commodityItem->container_id; // 储位的编号字;
//                    $log->commodity_id = $newBulkCommodity->id;
//                    $log->user_id = $newBulkCommodity->user_id;
//                    $log->warehouse_id = $commodityItem->warehouse_id;
//                    // 之前数量去拿取数据对应仓库的数组的倒数第二条的数量
//                    $log->before_quantity = $beforeQuantity;
//                    // 之后数量去拿取数据对应仓库数组的最后一条的数量
//                    $log->after_quantity = $afterQuantity;
//                    $log->add_quantity = $commodityItem->mounted_count;
//                    $log->deduce_quantity = 0;
//                    $log->remark = $listingRemark;
//                    $log->total_quantity = strval($afterQuantity);
//                    $log->before_maxcount = $storage->maxcount;
//                    $log->after_maxcount = $storage->maxcount;
//                    $log->data_type = 'bulk_commodity';
//                    $log->event = InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE;
//                    $log->change_method = InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY;
//                    $log->request_id = $request_id;
//                    $log->meta = [];
//                    $log->save();
//                }
//            }
//
//            // 两个出入库日志文件，要单独处理一下
//            // 先从最近的开始找
////            $currentLogs = DB::table('v2_warehouse_inventory_logs')
////                ->select(DB::raw('DISTINCT ON (container_id) *'))
////                ->where('commodity_id', $bulkCommodityId)
////                ->orderBy('container_id')
////                ->orderByDesc('created_at')
////                ->get()
////                // 旧表没有 container_type 字段
////                ->except('container_type');
////            $historyLogs = DB::table('v2_warehouse_inventory_log_histories')
////                ->select(DB::raw('DISTINCT ON (container_id) *'))
////                ->where('commodity_id', $bulkCommodityId)
////                ->orderBy('container_id')
////                ->orderByDesc('created_at')
////                ->get();
//
////            $allLogs = $currentLogs->merge($historyLogs);
//            // 去重 container_id
////            $allLogs = $allLogs->unique('container_id');
//        }
//
//        foreach ($bulkCommodityIds as $bulkCommodityId) {
//            $thisPlanId = $this->id;
//            // 开始推送队列出去处理
//            Helper::writeLog('commodity-run-merge', "推送队列处理大宗批量替换产品id，bulkCommodityId：{$bulkCommodityId}，newBulkCommodity：{$newBulkCommodity->id}，thisPlanId：{$thisPlanId}");
//            // 推送队列出去处理
////            dispatch(function () use ($bulkCommodityId, $newBulkCommodity, $allCommodityPlan, $thisPlanId) {
////                DB::transaction(function () use ($bulkCommodityId, $newBulkCommodity, $allCommodityPlan, $thisPlanId) {
//            // 解除超时限制
//            DB::statement("set statement_timeout=0;");
//
//            // 去各个业务表里面去批量替换大宗产品id
//            // warehouses_storage_commodities_backlogs
//            $query = WarehousesStorageCommoditiesBacklog::query()
//                ->where('commodity_id', $bulkCommodityId)
//                ->withTrashed();
//            $sendStr = '合并方案ID：' . $thisPlanId . '。开始处理表：warehouses_storage_commodities_backlogs，处理前ID：' . $bulkCommodityId . '，处理后ID：' . $newBulkCommodity->id . '，需要处理的条目数：' . $query->count();
//            Helper::writeLog('commodity-run-merge', $sendStr);
//            $query->update([
//                'commodity_id' => $newBulkCommodity->id,
//            ]);
//
//            // warehouses_commodities_areas
//            // 发货区域的替换，这里要看一下，首先查询出来要修改的数据
//            // 如果要修改的仓库里面已经有目标数据存在，那么删除现在准备修改的数据
//            $query = WarehouseCommoditiesArea::query()
//                ->where('commodity_id', $bulkCommodityId);
//            $sendStr = '合并方案ID：' . $thisPlanId . '。开始处理表：warehouses_commodities_areas，处理前ID：' . $bulkCommodityId . '，处理后ID：' . $newBulkCommodity->id . '，需要处理的条目数：' . $query->count();
//            Helper::writeLog('commodity-run-merge', $sendStr);
//            $query->get()->each(function ($item) use ($newBulkCommodity) {
//                // 首先去查询当前仓库是否有目标数据已经存在
//                $query = WarehouseCommoditiesArea::query()
//                    ->where('commodity_id', $newBulkCommodity->id)
//                    ->where('warehouse_id', $item->warehouse_id);
//                if ($query->exists()) {
//                    $item->delete();
//                } else {
//                    // 不存在则修改
//                    $item->commodity_id = $newBulkCommodity->id;
//                    $item->save();
//                }
//            });
//
//            // warehouse_storage_putaway_hold_logs
//            $query = WarehouseStoragePutawayHoldLog::query()
//                ->where('commodity_id', $bulkCommodityId);
//            $sendStr = '合并方案ID：' . $thisPlanId . '。开始处理表：warehouse_storage_putaway_hold_logs，处理前ID：' . $bulkCommodityId . '，处理后ID：' . $newBulkCommodity->id . '，需要处理的条目数：' . $query->count();
//            Helper::writeLog('commodity-run-merge', $sendStr);
//            $query->update([
//                'commodity_id' => $newBulkCommodity->id,
//            ]);
//
//            // warehouse_handle_items
//            $query = WarehouseHandleItem::query()
//                ->where('handleable_type', 'App\BulkCommodity')
//                ->where('handleable_id', $bulkCommodityId);
//            $sendStr = '合并方案ID：' . $thisPlanId . '。开始处理表：warehouse_handle_items，处理前ID：' . $bulkCommodityId . '，处理后ID：' . $newBulkCommodity->id . '，需要处理的条目数：' . $query->count();
//            Helper::writeLog('commodity-run-merge', $sendStr);
//            $query->update([
//                'handleable_id' => $newBulkCommodity->id,
//            ]);
//
//            // warehouse_entries_stocktake_item
//            $query = InboundOrderStocktakeItem::query()
//                ->where('commodity_id', $bulkCommodityId);
//            $sendStr = '合并方案ID：' . $thisPlanId . '。开始处理表：warehouse_entries_stocktake_item，处理前ID：' . $bulkCommodityId . '，处理后ID：' . $newBulkCommodity->id . '，需要处理的条目数：' . $query->count();
//            Helper::writeLog('commodity-run-merge', $sendStr);
//            $query->update([
//                'commodity_id' => $newBulkCommodity->id,
//            ]);
//
//            // v2_warehouses_storages
//            $query = BulkWarehouseStorage::query()
//                ->where('commodity_id', $bulkCommodityId);
//            $sendStr = '合并方案ID：' . $thisPlanId . '。开始处理表：v2_warehouses_storages，处理前ID：' . $bulkCommodityId . '，处理后ID：' . $newBulkCommodity->id . '，需要处理的条目数：' . $query->count();
//            Helper::writeLog('commodity-run-merge', $sendStr);
//            $query->update([
//                'commodity_id' => $newBulkCommodity->id,
//            ]);
//
//            // v2_warehouse_inventory_logs
////                    $query = BulkWarehouseInventoryLog::query()
////                        ->where('commodity_id', $bulkCommodityId);
////                    $sendStr = '合并方案ID：' . $thisPlanId . '。开始处理表：v2_warehouse_inventory_logs，处理前ID：' . $bulkCommodityId . '，处理后ID：' . $newBulkCommodity->id . '，需要处理的条目数：' . $query->count();
////                    Helper::writeLog('commodity-run-merge', $sendStr);
////                    $query->update([
////                        'commodity_id' => $newBulkCommodity->id,
////                    ]);
////
////                    // v2_warehouse_inventory_log_histories
////                    $query = DB::table('v2_warehouse_inventory_log_histories')
////                        ->where('commodity_id', $bulkCommodityId);
////                    $sendStr = '合并方案ID：' . $thisPlanId . '。开始处理表：v2_warehouse_inventory_log_histories，处理前ID：' . $bulkCommodityId . '，处理后ID：' . $newBulkCommodity->id . '，需要处理的条目数：' . $query->count();
////                    Helper::writeLog('commodity-run-merge', $sendStr);
////                    $query->update([
////                        'commodity_id' => $newBulkCommodity->id,
////                    ]);
//
//            // warehouse_storage_tasks
//            $query = WarehouseStorageTask::query()
//                ->where('commodity_id', $bulkCommodityId);
//            $sendStr = '合并方案ID：' . $thisPlanId . '。开始处理表：warehouse_storage_tasks，处理前ID：' . $bulkCommodityId . '，处理后ID：' . $newBulkCommodity->id . '，需要处理的条目数：' . $query->count();
//            Helper::writeLog('commodity-run-merge', $sendStr);
//            $query->update([
//                'commodity_id' => $newBulkCommodity->id,
//            ]);
//
//            // return_plan_entry_box_items
//            $query = ReturnPlanEntryBoxItem::query()
//                ->where('commodity_id', $bulkCommodityId);
//            $sendStr = '合并方案ID：' . $thisPlanId . '。开始处理表：return_plan_entry_box_items，处理前ID：' . $bulkCommodityId . '，处理后ID：' . $newBulkCommodity->id . '，需要处理的条目数：' . $query->count();
//            Helper::writeLog('commodity-run-merge', $sendStr);
//            $query->update([
//                'commodity_id' => $newBulkCommodity->id,
//            ]);
//
//            // v2_warehouse_putaway_commodity_batches
//            $query = BulkWarehousesPutCommodityBatch::query()
//                ->where('commodity_id', $bulkCommodityId);
//            $sendStr = '合并方案ID：' . $thisPlanId . '。开始处理表：v2_warehouse_putaway_commodity_batches，处理前ID：' . $bulkCommodityId . '，处理后ID：' . $newBulkCommodity->id . '，需要处理的条目数：' . $query->count();
//            Helper::writeLog('commodity-run-merge', $sendStr);
//            $query->get()->each(function ($item) use ($newBulkCommodity) {
//                // 首先去查询当前仓库是否有目标数据已经存在
//                $query = BulkWarehousesPutCommodityBatch::query()
//                    ->where('commodity_id', $newBulkCommodity->id)
//                    ->where('parent_batch_id', $item->parent_batch_id);
//                if ($query->exists()) {
//                    $item->delete();
//                } else {
//                    // 不存在则修改
//                    $item->commodity_id = $newBulkCommodity->id;
//                    $item->save();
//                }
//            });
//
//            // v2_commodity_warehouses
//            $query = BulkCommodityWarehouse::query()
//                ->where('commodity_id', $bulkCommodityId)
//                ->withTrashed();
//            $sendStr = '合并方案ID：' . $thisPlanId . '。开始处理表：v2_commodity_warehouses，处理前ID：' . $bulkCommodityId . '，处理后ID：' . $newBulkCommodity->id . '，需要处理的条目数：' . $query->count();
//            Helper::writeLog('commodity-run-merge', $sendStr);
//            $query->get()->each(function ($item) use ($newBulkCommodity) {
//                // 首先去查询当前仓库是否有目标数据已经存在
//                $query = BulkCommodityWarehouse::query()
//                    ->where('commodity_id', $newBulkCommodity->id)
//                    ->where('warehouse_id', $item->warehouse_id);
//                if ($query->exists()) {
//                    $toModel = $query->first();
//                    $toModel->total_mounted_count += $item->total_mounted_count;
//                    $toModel->sorting_count += $item->sorting_count;
//                    $toModel->deleted_at = null;
//                    $toModel->save();
//                    $item->delete();
//                } else {
//                    // 不存在则修改
//                    $item->commodity_id = $newBulkCommodity->id;
//                    $item->save();
//                }
//            });
//
//            // v2_warehouses_storage_box_commodities
//            $query = BulkStorageBoxItem::query()
//                ->where('commodity_id', $bulkCommodityId)
//                ->withTrashed();
//            $sendStr = '合并方案ID：' . $thisPlanId . '。开始处理表：v2_warehouses_storage_box_commodities，处理前ID：' . $bulkCommodityId . '，处理后ID：' . $newBulkCommodity->id . '，需要处理的条目数：' . $query->count();
//            Helper::writeLog('commodity-run-merge', $sendStr);
//            $query->update([
//                'commodity_id' => $newBulkCommodity->id,
//            ]);
//
//            // recommend_warehouses_storage
//            $query = RecommendWarehouseStorage::query()
//                ->where('commodity_id', $bulkCommodityId);
//            $sendStr = '合并方案ID：' . $thisPlanId . '。开始处理表：recommend_warehouses_storage，处理前ID：' . $bulkCommodityId . '，处理后ID：' . $newBulkCommodity->id . '，需要处理的条目数：' . $query->count();
//            Helper::writeLog('commodity-run-merge', $sendStr);
//            $query->update([
//                'commodity_id' => $newBulkCommodity->id,
//            ]);
//
//            // charge_details
//            $query = ChargeDetail::query()
//                ->where('chargeable_type', 'App\BulkCommodity')
//                ->where('chargeable_id', $bulkCommodityId);
//            $sendStr = '合并方案ID：' . $thisPlanId . '。开始处理表：charge_details，处理前ID：' . $bulkCommodityId . '，处理后ID：' . $newBulkCommodity->id . '，需要处理的条目数：' . $query->count();
//            Helper::writeLog('commodity-run-merge', $sendStr);
//            $query->update([
//                'chargeable_id' => $newBulkCommodity->id,
//            ]);
//
//            // v2_warehouse_entry_box_items
//            $query = BulkWarehouseEntryBoxItem::query()
//                ->where('commodity_id', $bulkCommodityId);
//            $sendStr = '合并方案ID：' . $thisPlanId . '。开始处理表：v2_warehouse_entry_box_items，处理前ID：' . $bulkCommodityId . '，处理后ID：' . $newBulkCommodity->id . '，需要处理的条目数：' . $query->count();
//            Helper::writeLog('commodity-run-merge', $sendStr);
//            $query->update([
//                'commodity_id' => $newBulkCommodity->id,
//            ]);
//
//            // bulk_outbound_order_delivery_temp_items
//            $query = BulkOutboundOrderDeliveryTempItem::query()
//                ->where('commodity_id', $bulkCommodityId);
//            $sendStr = '合并方案ID：' . $thisPlanId . '。开始处理表：bulk_outbound_order_delivery_temp_items，处理前ID：' . $bulkCommodityId . '，处理后ID：' . $newBulkCommodity->id . '，需要处理的条目数：' . $query->count();
//            Helper::writeLog('commodity-run-merge', $sendStr);
//            $query->update([
//                'commodity_id' => $newBulkCommodity->id,
//            ]);
//
//            // bulk_outbound_order_delivery_temp_boxes
//            $query = BulkOutboundOrderDeliveryTempBox::query()
//                ->where('commodity_id', $bulkCommodityId);
//            $sendStr = '合并方案ID：' . $thisPlanId . '。开始处理表：bulk_outbound_order_delivery_temp_boxes，处理前ID：' . $bulkCommodityId . '，处理后ID：' . $newBulkCommodity->id . '，需要处理的条目数：' . $query->count();
//            Helper::writeLog('commodity-run-merge', $sendStr);
//            $query->update([
//                'commodity_id' => $newBulkCommodity->id,
//            ]);
//
//            // bulk_outbound_order_delivery_items
//            $query = BulkOutboundOrderDeliveryItem::query()
//                ->where('commodity_id', $bulkCommodityId);
//            $sendStr = '合并方案ID：' . $thisPlanId . '。开始处理表：bulk_outbound_order_delivery_items，处理前ID：' . $bulkCommodityId . '，处理后ID：' . $newBulkCommodity->id . '，需要处理的条目数：' . $query->count();
//            Helper::writeLog('commodity-run-merge', $sendStr);
//            $query->update([
//                'commodity_id' => $newBulkCommodity->id,
//            ]);
//
//            // bulk_outbound_order_delivery_box_items
//            $query = BulkOutboundOrderDeliveryBoxItem::query()
//                ->where('commodity_id', $bulkCommodityId);
//            $sendStr = '合并方案ID：' . $thisPlanId . '。开始处理表：bulk_outbound_order_delivery_box_items，处理前ID：' . $bulkCommodityId . '，处理后ID：' . $newBulkCommodity->id . '，需要处理的条目数：' . $query->count();
//            Helper::writeLog('commodity-run-merge', $sendStr);
//            $query->update([
//                'commodity_id' => $newBulkCommodity->id,
//            ]);
//
//            // bulk_commodity_discards
//            $query = BulkCommodityDiscard::query()
//                ->where('commodity_id', $bulkCommodityId);
//            $sendStr = '合并方案ID：' . $thisPlanId . '。开始处理表：bulk_commodity_discards，处理前ID：' . $bulkCommodityId . '，处理后ID：' . $newBulkCommodity->id . '，需要处理的条目数：' . $query->count();
//            Helper::writeLog('commodity-run-merge', $sendStr);
//            $query->update([
//                'commodity_id' => $newBulkCommodity->id,
//            ]);
//
//            // audits_2024
//            $query = DB::table('audits_2024')
//                ->where('auditable_type', 'App\BulkCommodity')
//                ->where('auditable_id', $bulkCommodityId);
//            $sendStr = '合并方案ID：' . $thisPlanId . '。开始处理表：audits_2024，处理前ID：' . $bulkCommodityId . '，处理后ID：' . $newBulkCommodity->id . '，需要处理的条目数：' . $query->count();
//            Helper::writeLog('commodity-run-merge', $sendStr);
//            $query->update([
//                'auditable_id' => $newBulkCommodity->id,
//            ]);
//
//            // 合并完成之后，解锁产品id
//            $key = vsprintf(BaseData::COMMODITY_MERGE_LOCK_FOR_COMMODITY_ID, [$bulkCommodityId]);
//            Cache::forget($key);
//
//            // 合并计划改为已完成
//            $bulkCommodityPlan = $allCommodityPlan->filter(function ($item) use ($bulkCommodityId) {
//                return $item->from_commodity_id == $bulkCommodityId;
//            })->first();
//            $bulkCommodityPlan->state = CommodityPlan::STATE_PROCESSED;
//            $bulkCommodityPlan->save();
//            Helper::writeLog('commodity-run-merge', "【产品计划完成】计划id：{$bulkCommodityPlan->id}。产品ID：{$bulkCommodityPlan->from_commodity_id}");
////                });
////            })->onQueue('commodity_merge')
////                ->catch(function (\Throwable $e) use ($thisPlanId) {
////                    // 记录日志 以及飞书推送错误
////                    $sendStr = "【一对多产品合并出错】" . PHP_EOL;
////                    $sendStr .= "产品合并方案ID：{$thisPlanId}" . PHP_EOL;
////                    $sendStr .= $e->getMessage() . PHP_EOL;
////                    $sendStr .= $e->getTraceAsString();
////                    Helper::writeLog('commodity-run-merge', $sendStr);
////                    Feishu::sendNotifyText($sendStr, Feishu::LEVEL_ERROR);
////                });
//            // 就算队列出错也不解锁产品，管理人员查出来问题之后再解锁
//        }
    }

    public function runMerge()
    {
//        if (self::STATE_PROCESSING != $this->state) {
//            throw  new LogicException('计划 - ' . $this->id . ' - 为「' . $this->state . '」状态不支持执行合并');
//        }
//
//        // 开始进行合并，关闭相同产品间属性同步修改
//        Commodity::$shouldListenToUpdated = false;
//
//        switch ($this->plan_type) {
//            case self::PLAN_TYPE_DELETE:
//                DB::transaction(function () {
//                    $uniqueCommodity = UniqueCommodity::query()
//                        ->withTrashed()
//                        ->find($this->from_commodity_id);
//
//                    if (!$uniqueCommodity) {
//                        $toCommodityArr = $this->fromCommodity->toArray();
//                        $toCommodityArr['deleted_at'] = now();
//                        $uniqueCommodity = UniqueCommodity::create($toCommodityArr);
//
//                        // 删除这里应该插入原商品的 id
//                        $uniqueCommodity->id = $this->from_commodity_id;
//                        $uniqueCommodity->save();
//                    }
//
//                    // 软删来源商品和目标商品
//                    $this->refresh();
//                    $this->fromCommodity->delete();
//                    $this->toCommodity->delete();
//                    $this->state = self::STATE_PROCESSED;
//                    $this->save();
//                });
//
//                // 合并完成之后，解锁产品id
//                $key = vsprintf(BaseData::COMMODITY_MERGE_LOCK_FOR_COMMODITY_ID, [$this->from_commodity_id]);
//                Cache::forget($key);
//                break;
//            case self::PLAN_TYPE_MODIFY:
//                DB::transaction(function () {
//                    $fromCommodity = $this->fromCommodity;
//                    $fromCommodityId = $fromCommodity->id;
//                    $toCommodity = $this->toCommodity;
//                    $toCommodityId = $toCommodity->id;
//
//                    // 来源商品插入到「唯一商品」表
//                    $fromCommodityArr = $fromCommodity->toArray();
//                    $fromCommodityArr['deleted_at'] = now();
//                    $uniqueFromCommodity = new UniqueCommodity($fromCommodityArr);
//
//                    // 「唯一商品表」的目标商品 id 更新为来源商品 id
//                    $toCommodity->id = $fromCommodityId;
//                    $toCommodity->save();
//
//                    // 「唯一商品表」的来源商品 id 更新为目标商品 id
//                    $uniqueFromCommodity->id = $toCommodityId;
//                    $uniqueFromCommodity->save();
//                    $uniqueFromCommodity->delete();
//
//                    // 目标商品插入到「v2_commodities」表
//                    $commodity = null;
//                    if ('bulk_commodity' == $fromCommodity->data_type) {
//                        $commodity = new BulkCommodity($toCommodity->toArray());
//                        $commodity->data_type = 'bulk_commodity';
//                    } elseif ('commodity' == $fromCommodity->data_type) {
//                        $commodity = new Commodity($toCommodity->toArray());
//                        $commodity->data_type = 'commodity';
//                    }
//
//                    // 「v2_commodities」表的来源商品 id 更新为目标商品 id
//                    $fromCommodity->id = $toCommodityId;
//                    $fromCommodity->save();
//                    $fromCommodity->delete();
//
//                    // 「v2_commodities」表的目标商品 id 更新为来源商品 id
//                    $commodity->id = $fromCommodityId;
//                    $commodity->save();
//
//                    // 更新最终商品的 unique_commodity_id 为自身 id
//                    $commodity->unique_commodity_id = $fromCommodityId;
//                    $commodity->save();
//
//                    // 更新计划为已处理
//                    $this->state = self::STATE_PROCESSED;
//                    $this->save();
//                });
//
//                // 合并完成之后，解锁产品id
//                $key = vsprintf(BaseData::COMMODITY_MERGE_LOCK_FOR_COMMODITY_ID, [$this->from_commodity_id]);
//                Cache::forget($key);
//                break;
//            case self::PLAN_TYPE_MERGE:
//                // 查询相同 to_commodity_id 的计划，如果 from_commodity_id 为一个大宗、一个小包则为大宗小包「一对一合并」，否则为「一对多」
//                $commodityPlans = CommodityPlan::query()
//                    ->where('to_commodity_id', $this->to_commodity_id)
//                    ->get();
//
//                // 统计来源商品的类型
//                $bulkCommodityCount = 0;
//                $commodityCount = 0;
//                foreach ($commodityPlans as $commodityPlan) {
//                    if ('bulk_commodity' == $commodityPlan->fromCommodity->data_type) {
//                        $bulkCommodityCount++;
//                    } elseif ('commodity' == $commodityPlan->fromCommodity->data_type) {
//                        $commodityCount++;
//                    }
//                }
//
//                // 大宗小包一对一合并
//                if (1 == $bulkCommodityCount && 1 == $commodityCount) {
//                    DB::transaction(function () use ($commodityPlans) {
//                        // 循环处理产品计划
//                        /** @var CommodityPlan $commodityPlanToProcess */
//                        foreach ($commodityPlans as $commodityPlanToProcess) {
//                            $commodityPlanToProcess->refresh();
//                            if (self::STATE_PROCESSING != $commodityPlanToProcess->state) {
//                                throw  new LogicException('计划 - ' . $commodityPlanToProcess->id . ' - 为「' . $commodityPlanToProcess->state . '」状态不支持执行合并');
//                            }
//
//                            $fromCommodity = $commodityPlanToProcess->fromCommodity;
//                            $fromCommodityId = $fromCommodity->id;
//                            $toCommodity = $commodityPlanToProcess->toCommodity;
//
//                            // 往「v2_commodities」创建一个大宗商品
//                            $commodity = null;
//                            if ('bulk_commodity' == $fromCommodity->data_type) {
//                                $commodity = new BulkCommodity($toCommodity->toArray());
//                                $commodity->data_type = 'bulk_commodity';
//                            } elseif ('commodity' == $fromCommodity->data_type) {
//                                // 往「v2_commodities」创建一个小包商品
//                                $commodity = new Commodity($toCommodity->toArray());
//                                $commodity->data_type = 'commodity';
//                            }
//
//                            // 「v2_commodities」表的来源商品 id 更新为目标商品 id
//                            $fromCommodity->id = $commodity->id;
//                            $fromCommodity->save();
//                            $fromCommodity->delete();
//
//                            // 「v2_commodities」表的目标商品 id 更新为来源商品 id
//                            $commodity->id = $fromCommodityId;
//                            $commodity->save();
//
//                            // 更新最终商品的 unique_commodity_id 目标商品 id
//                            $commodity->unique_commodity_id = $toCommodity->id;
//                            $commodity->save();
//
//                            // 更新计划为已处理
//                            $commodityPlanToProcess->state = self::STATE_PROCESSED;
//                            $commodityPlanToProcess->save();
//
//                            // 合并完成之后，解锁产品id
//                            $key = vsprintf(BaseData::COMMODITY_MERGE_LOCK_FOR_COMMODITY_ID, [$commodityPlanToProcess->from_commodity_id]);
//                            Cache::forget($key);
//                        }
//                    });
//                } else {
//                    // 大宗小包一对多合并
//                    $this->oneToManyMerge();
//                }
//                break;
//        }
//
//        // 合并结束，开启相同产品间属性同步修改
//        Commodity::$shouldListenToUpdated = true;
    }

//    public function getFromSKUAttribute($value)
//    {
//        if (!$value) {
//            $commodity = $this->fromCommodity;
//            if (empty($commodity)) {
//                $commodity = BulkCommodity::query()
//                    ->withoutGlobalScope(DataTypeScope::class)
//                    ->withTrashed()
//                    ->find($this->from_commodity_id);
//            }
//
//            return $commodity->SKU;
//        }
//        return $value;
//    }

//    public function getFromBarCodeAttribute($value)
//    {
//        if (!$value) {
//            $commodity = $this->fromCommodity;
//            if (empty($commodity)) {
//                $commodity = BulkCommodity::query()
//                    ->withoutGlobalScope(DataTypeScope::class)
//                    ->withTrashed()
//                    ->find($this->from_commodity_id);
//            }
//
//            return $commodity->barCode;
//        }
//        return $value;
//    }

    // 重写 toArray 方法，手动触发访问器
    public function toArray()
    {
        $attributes = parent::toArray();

        // 手动触发访问器
        $attributes['from_SKU'] = $this->from_SKU;
        $attributes['from_barCode'] = $this->from_barCode;

        if (CommodityPlan::STATE_PROCESSED == $this->state && CommodityPlan::PLAN_TYPE_MODIFY == $this->plan_type) {
            $attributes['from_commodity'] = $this->toCommodity;
            $attributes['to_commodity'] = $this->fromCommodity;
        }

        return $attributes;
    }
}
