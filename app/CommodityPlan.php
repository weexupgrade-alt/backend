<?php

namespace App;

use App\Models\WarehousesStorageCommoditiesBacklog;
use App\Models\WarehouseStoragePutawayHoldLog;
use App\Models\WarehouseStorageTask;
use App\Services\CommodityMerge\BaseData;
use App\Services\CommodityMerge\MergeCommodity;
use App\Services\DataType\Scopes\DataTypeScope;
use App\Traits\HasSnowflakePrimary;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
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

        // 判断是否有未完成的业务
//        $hasProcessinigBusiness = true;
//
//        if (!$hasProcessinigBusiness) { /** @phpstan-ignore-line */
//            // 没有未完成的业务开始处理
//            $this->state = self::STATE_PROCESSING;
//            $this->save();
//
//            // 分发异步任务进行处理
//        } else {
//            // 有完成的任务状态变为等待业务完成
//            $this->state = self::STATE_WAITING_FOR_BUSINESS_END;
//            $this->save();
//        }
    }

    /**
     * 作废处理计划
     */
    public function cancel()
    {
        DB::transaction(function () {
            $this->state = self::STATE_DELETED;
            $this->save();

            // 删除唯一产品表的记录
            if ($this->toCommodity) {
                $this->toCommodity->delete();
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
        // 查询关联方案
        $allCommodityPlan = CommodityPlan::query()
            ->where('to_commodity_id', $this->to_commodity_id)
            ->get();

        // 进行一些简单的验证
        $allCommodityId = $allCommodityPlan->pluck('from_commodity_id')->toArray();
        $allCommodity = Commodity::query()
            ->withoutGlobalScope(DataTypeScope::class)
            ->whereIn('id', $allCommodityId)
            ->get();
        if ($allCommodity->count() <= 2) {
            return;
        }
        if ($allCommodity->pluck('user_id')->unique()->count() > 1) {
            $errMeg = '【产品合并计划】' . PHP_EOL . '需要合并的产品用户不一致：方案ID：' . $this->id;
            Helper::writeLog('commodity-run-merge', $errMeg);
            throw new \Exception($errMeg);
        }
        // 查看小包产品的数量如果大于1 则报错， 一对多有且只能是 一个小包产品对应多个大宗产品
        $commodityCount = $allCommodity->filter(function ($commodity) {
            return $commodity->data_type == 'commodity';
        })->count();
        if ($commodityCount > 1) {
            $errMeg = '【产品合并计划】' . PHP_EOL . '一对多合并存在多个小包产品：方案ID：' . $this->id;
            Helper::writeLog('commodity-run-merge', $errMeg);
            throw new \Exception($errMeg);
        }

        // 开始进行合并，首先拿到最终合并的产品数据
        /** @var UniqueCommodity|null $toCommodity */
        $toCommodity = $this->toCommodity;

        if (is_null($toCommodity)) {
            $errMeg = '【产品合并计划】' . PHP_EOL . '没有查找到最终合并的产品：方案ID：' . $this->id;
            Helper::writeLog('commodity-run-merge', $errMeg);
            throw new \Exception($errMeg);
        }

        // 拿取原本小包产品
        $commodity = $allCommodity->filter(function ($commodity) {
            return $commodity->data_type = 'commodity';
        })->first();

        // 拿取原本小包产品id
        $minCommodityId = $commodity->id;
        // 创建新的小包产品，同时删除原本的小包产品
        $newCommodity = new Commodity($toCommodity->toArray());
        $newCommodity->data_type = 'commodity';

        // 修改原本小包产品id
        // 删除原本小包数据
        $commodity->id = $newCommodity->id;
        $commodity->save();
        $commodity->delete();

        // 修改新建产品的id为原本小包产品id
        $newCommodity->id = $minCommodityId;
        $newCommodity->save();

        // 开始处理大宗产品，直接创建大宗产品，删除其他大宗产品
        $bulkCommodityIds = [];
        $allCommodity->filter(function ($item) {
            return $item->data_type == 'bulk_commodity';
        })->each(function ($item) use (&$bulkCommodityIds) {
            $bulkCommodityIds[] = $item->id;
            $item->delete();
        });
        // 新建大宗产品
        $newBulkCommodity = new BulkCommodity($toCommodity->toArray());
        $newBulkCommodity->data_type = 'bulk_commodity';
        $newBulkCommodity->id = $toCommodity->id;
        $newBulkCommodity->save();

        foreach ($bulkCommodityIds as $bulkCommodityId) {
            // 推送队列出去处理
            dispatch(function () use ($bulkCommodityId, $newBulkCommodity) {
                // 解除超时限制
                DB::statement("set statement_timeout=0;");

                // 去各个业务表里面去批量替换大宗产品id
                // warehouses_storage_commodities_backlogs
                $query = WarehousesStorageCommoditiesBacklog::query()
                    ->where('commodity_id', $bulkCommodityId)
                    ->withTrashed();
                $sendStr = '合并方案ID：' . $this->id . '。开始处理表：warehouses_storage_commodities_backlogs，需要处理的条目数：' . $query->count();
                Helper::writeLog('commodity-run-merge', $sendStr);
                $query->update([
                    'commodity_id' => $newBulkCommodity->id,
                ]);

                // warehouses_commodities_areas
                $query = WarehouseCommoditiesArea::query()
                    ->where('commodity_id', $bulkCommodityId);
                $sendStr = '合并方案ID：' . $this->id . '。开始处理表：warehouses_commodities_areas，需要处理的条目数：' . $query->count();
                Helper::writeLog('commodity-run-merge', $sendStr);
                $query->update([
                    'commodity_id' => $newBulkCommodity->id,
                ]);

                // warehouse_storage_putaway_hold_logs
                $query = WarehouseStoragePutawayHoldLog::query()
                    ->where('commodity_id', $bulkCommodityId);
                $sendStr = '合并方案ID：' . $this->id . '。开始处理表：warehouse_storage_putaway_hold_logs，需要处理的条目数：' . $query->count();
                Helper::writeLog('commodity-run-merge', $sendStr);
                $query->update([
                    'commodity_id' => $newBulkCommodity->id,
                ]);

                // warehouse_handle_items
                $query = WarehouseHandleItem::query()
                    ->where('handleable_type', 'App\BulkCommodity')
                    ->where('handleable_id', $bulkCommodityId);
                $sendStr = '合并方案ID：' . $this->id . '。开始处理表：warehouse_handle_items，需要处理的条目数：' . $query->count();
                Helper::writeLog('commodity-run-merge', $sendStr);
                $query->update([
                    'handleable_id' => $newBulkCommodity->id,
                ]);

                // warehouse_entries_stocktake_item
                $query = WarehouseEntriesStocktakeItem::query()
                    ->where('commodity_id', $bulkCommodityId);
                $sendStr = '合并方案ID：' . $this->id . '。开始处理表：warehouse_entries_stocktake_item，需要处理的条目数：' . $query->count();
                Helper::writeLog('commodity-run-merge', $sendStr);
                $query->update([
                    'commodity_id' => $newBulkCommodity->id,
                ]);

                // v2_warehouses_storages
                $query = BulkWarehouseStorage::query()
                    ->where('commodity_id', $bulkCommodityId);
                $sendStr = '合并方案ID：' . $this->id . '。开始处理表：v2_warehouses_storages，需要处理的条目数：' . $query->count();
                Helper::writeLog('commodity-run-merge', $sendStr);
                $query->update([
                    'commodity_id' => $newBulkCommodity->id,
                ]);

                // v2_warehouse_inventory_logs
                $query = BulkWarehouseInventoryLog::query()
                    ->where('commodity_id', $bulkCommodityId)
                    ->withTrashed();
                $sendStr = '合并方案ID：' . $this->id . '。开始处理表：v2_warehouse_inventory_logs，需要处理的条目数：' . $query->count();
                Helper::writeLog('commodity-run-merge', $sendStr);
                $query->update([
                    'commodity_id' => $newBulkCommodity->id,
                ]);

                // v2_warehouse_inventory_log_histories
                $query = DB::table('v2_warehouse_inventory_log_histories')
                    ->where('commodity_id', $bulkCommodityId);
                $sendStr = '合并方案ID：' . $this->id . '。开始处理表：v2_warehouse_inventory_log_histories，需要处理的条目数：' . $query->count();
                Helper::writeLog('commodity-run-merge', $sendStr);
                $query->update([
                    'commodity_id' => $newBulkCommodity->id,
                ]);

                // warehouse_storage_tasks
                $query = WarehouseStorageTask::query()
                    ->where('commodity_id', $bulkCommodityId);
                $sendStr = '合并方案ID：' . $this->id . '。开始处理表：warehouse_storage_tasks，需要处理的条目数：' . $query->count();
                Helper::writeLog('commodity-run-merge', $sendStr);
                $query->update([
                    'commodity_id' => $newBulkCommodity->id,
                ]);

                // return_plan_entry_box_items
                $query = ReturnPlanEntryBoxItem::query()
                    ->where('commodity_id', $bulkCommodityId);
                $sendStr = '合并方案ID：' . $this->id . '。开始处理表：return_plan_entry_box_items，需要处理的条目数：' . $query->count();
                Helper::writeLog('commodity-run-merge', $sendStr);
                $query->update([
                    'commodity_id' => $newBulkCommodity->id,
                ]);

                // v2_warehouse_putaway_commodity_batches
                $query = BulkWarehousesPutCommodityBatch::query()
                    ->where('commodity_id', $bulkCommodityId);
                $sendStr = '合并方案ID：' . $this->id . '。开始处理表：v2_warehouse_putaway_commodity_batches，需要处理的条目数：' . $query->count();
                Helper::writeLog('commodity-run-merge', $sendStr);
                $query->update([
                    'commodity_id' => $newBulkCommodity->id,
                ]);

                // v2_commodity_warehouses
                $query = BulkCommodityWarehouse::query()
                    ->where('commodity_id', $bulkCommodityId)
                    ->withTrashed();
                $sendStr = '合并方案ID：' . $this->id . '。开始处理表：v2_commodity_warehouses，需要处理的条目数：' . $query->count();
                Helper::writeLog('commodity-run-merge', $sendStr);
                $query->update([
                    'commodity_id' => $newBulkCommodity->id,
                ]);

                // v2_warehouses_storage_box_commodities
                $query = BulkStorageBoxItem::query()
                    ->where('commodity_id', $bulkCommodityId)
                    ->withTrashed();
                $sendStr = '合并方案ID：' . $this->id . '。开始处理表：v2_warehouses_storage_box_commodities，需要处理的条目数：' . $query->count();
                Helper::writeLog('commodity-run-merge', $sendStr);
                $query->update([
                    'commodity_id' => $newBulkCommodity->id,
                ]);

                // recommend_warehouses_storage
                $query = RecommendWarehouseStorage::query()
                    ->where('commodity_id', $bulkCommodityId);
                $sendStr = '合并方案ID：' . $this->id . '。开始处理表：recommend_warehouses_storage，需要处理的条目数：' . $query->count();
                Helper::writeLog('commodity-run-merge', $sendStr);
                $query->update([
                    'commodity_id' => $newBulkCommodity->id,
                ]);

                // charge_details
                $query = ChargeDetail::query()
                    ->where('chargeable_type', 'App\BulkCommodity')
                    ->where('chargeable_id', $bulkCommodityId);
                $sendStr = '合并方案ID：' . $this->id . '。开始处理表：charge_details，需要处理的条目数：' . $query->count();
                Helper::writeLog('commodity-run-merge', $sendStr);
                $query->update([
                    'chargeable_id' => $newBulkCommodity->id,
                ]);

                // v2_warehouse_entry_box_items
                $query = BulkWarehouseEntryBoxItem::query()
                    ->where('commodity_id', $bulkCommodityId);
                $sendStr = '合并方案ID：' . $this->id . '。开始处理表：v2_warehouse_entry_box_items，需要处理的条目数：' . $query->count();
                Helper::writeLog('commodity-run-merge', $sendStr);
                $query->update([
                    'commodity_id' => $newBulkCommodity->id,
                ]);

                // bulk_outbound_order_delivery_temp_items
                $query = BulkOutboundOrderDeliveryTempItem::query()
                    ->where('commodity_id', $bulkCommodityId);
                $sendStr = '合并方案ID：' . $this->id . '。开始处理表：bulk_outbound_order_delivery_temp_items，需要处理的条目数：' . $query->count();
                Helper::writeLog('commodity-run-merge', $sendStr);
                $query->update([
                    'commodity_id' => $newBulkCommodity->id,
                ]);

                // bulk_outbound_order_delivery_temp_boxes
                $query = BulkOutboundOrderDeliveryTempBox::query()
                    ->where('commodity_id', $bulkCommodityId);
                $sendStr = '合并方案ID：' . $this->id . '。开始处理表：bulk_outbound_order_delivery_temp_boxes，需要处理的条目数：' . $query->count();
                Helper::writeLog('commodity-run-merge', $sendStr);
                $query->update([
                    'commodity_id' => $newBulkCommodity->id,
                ]);

                // bulk_outbound_order_delivery_items
                $query = BulkOutboundOrderDeliveryItem::query()
                    ->where('commodity_id', $bulkCommodityId);
                $sendStr = '合并方案ID：' . $this->id . '。开始处理表：bulk_outbound_order_delivery_items，需要处理的条目数：' . $query->count();
                Helper::writeLog('commodity-run-merge', $sendStr);
                $query->update([
                    'commodity_id' => $newBulkCommodity->id,
                ]);

                // bulk_outbound_order_delivery_box_items
                $query = BulkOutboundOrderDeliveryBoxItem::query()
                    ->where('commodity_id', $bulkCommodityId);
                $sendStr = '合并方案ID：' . $this->id . '。开始处理表：bulk_outbound_order_delivery_box_items，需要处理的条目数：' . $query->count();
                Helper::writeLog('commodity-run-merge', $sendStr);
                $query->update([
                    'commodity_id' => $newBulkCommodity->id,
                ]);

                // bulk_commodity_discards
                $query = BulkCommodityDiscard::query()
                    ->where('commodity_id', $bulkCommodityId);
                $sendStr = '合并方案ID：' . $this->id . '。开始处理表：bulk_commodity_discards，需要处理的条目数：' . $query->count();
                Helper::writeLog('commodity-run-merge', $sendStr);
                $query->update([
                    'commodity_id' => $newBulkCommodity->id,
                ]);

                // audits_2024
                $query = DB::table('audits_2024')
                    ->where('auditable_type', 'App\BulkCommodity')
                    ->where('auditable_id', $bulkCommodityId);
                $sendStr = '合并方案ID：' . $this->id . '。开始处理表：audits_2024，需要处理的条目数：' . $query->count();
                Helper::writeLog('commodity-run-merge', $sendStr);
                $query->update([
                    'auditable_id' => $newBulkCommodity->id,
                ]);

                // 合并完成之后，解锁产品id
                $key = vsprintf(BaseData::COMMODITY_MERGE_LOCK_FOR_COMMODITY_ID, [$bulkCommodityId]);
                Cache::forget($key);
            })->onQueue('commodity_merge');
            // 就算队列出错也不解锁产品，管理人员查出来问题之后再解锁
        }
    }

    public function runMerge()
    {
        if (self::STATE_PROCESSING != $this->state) {
            throw  new LogicException('计划为「' . $this->state . '」状态不支持执行合并');
        }

        switch ($this->plan_type) {
            case self::PLAN_TYPE_DELETE:
                // 软删来源商品和目标商品
                $this->fromCommodity->delete();
                $this->toCommodity->delete();
                $this->state = self::STATE_PROCESSED;
                $this->save();

                // 合并完成之后，解锁产品id
                $key = vsprintf(BaseData::COMMODITY_MERGE_LOCK_FOR_COMMODITY_ID, [$this->from_commodity_id]);
                Cache::forget($key);
                break;
            case self::PLAN_TYPE_MODIFY:
                $fromCommodity = $this->fromCommodity;
                $fromCommodityId = $fromCommodity->id;
                $toCommodity = $this->toCommodity;
                $toCommodityId = $toCommodity->id;

                // 来源商品插入到「唯一商品」表
                $uniqueFromCommodity = new UniqueCommodity($fromCommodity->toArray());

                // 「唯一商品表」的目标商品 id 更新为来源商品 id
                $toCommodity->id = $fromCommodityId;
                $toCommodity->save();

                // 「唯一商品表」的来源商品 id 更新为目标商品 id
                $uniqueFromCommodity->id = $toCommodityId;
                $uniqueFromCommodity->save();
                $uniqueFromCommodity->delete();

                // 目标商品插入到「v2_commodities」表
                $commodity = null;
                if ('bulk_commodity' == $fromCommodity->data_type) {
                    $commodity = new BulkCommodity($toCommodity->toArray());
                    $commodity->data_type = 'bulk_commodity';
                } elseif ('commodity' == $fromCommodity->data_type) {
                    $commodity = new Commodity($toCommodity->toArray());
                    $commodity->data_type = 'commodity';
                }

                // 「v2_commodities」表的来源商品 id 更新为目标商品 id
                $fromCommodity->id = $toCommodityId;
                $fromCommodity->save();
                $fromCommodity->delete();

                // 「v2_commodities」表的目标商品 id 更新为来源商品 id
                $commodity->id = $fromCommodityId;
                $commodity->save();

                // 更新计划为已处理
                $this->state = self::STATE_PROCESSED;
                $this->save();

                // 合并完成之后，解锁产品id
                $key = vsprintf(BaseData::COMMODITY_MERGE_LOCK_FOR_COMMODITY_ID, [$this->from_commodity_id]);
                Cache::forget($key);
                break;
            case self::PLAN_TYPE_MERGE:
                // 查询相同 to_commodity_id 的计划，如果 from_commodity_id 为一个大宗、一个小包则为大宗小包「一对一合并」，否则为「一对多」
                $commodityPlans = CommodityPlan::query()
                    ->where('to_commodity_id', $this->to_commodity_id)
                    ->get();

                // 统计来源商品的类型
                $bulkCommodityCount = 0;
                $commodityCount = 0;
                foreach ($commodityPlans as $commodityPlan) {
                    if ('bulk_commodity' == $commodityPlan->fromCommodity->data_type) {
                        $bulkCommodityCount++;
                    } elseif ('commodity' == $commodityPlan->fromCommodity->data_type) {
                        $commodityCount++;
                    }
                }

                // 大宗小包一对一合并
                if (1 == $bulkCommodityCount && 1 == $commodityCount) {
                    // 循环处理产品计划
                    /** @var CommodityPlan $commodityPlanToProcess */
                    foreach ($commodityPlans as $commodityPlanToProcess) {
                        $fromCommodity = $commodityPlanToProcess->fromCommodity;
                        $fromCommodityId = $fromCommodity->id;
                        $toCommodity = $commodityPlanToProcess->toCommodity;

                        // 往「v2_commodities」创建一个大宗商品
                        $commodity = null;
                        if ('bulk_commodity' == $fromCommodity->data_type) {
                            $commodity = new BulkCommodity($toCommodity->toArray());
                            $commodity->data_type = 'bulk_commodity';
                        } elseif ('commodity' == $fromCommodity->data_type) {
                            // 往「v2_commodities」创建一个小包商品
                            $commodity = new Commodity($toCommodity->toArray());
                            $commodity->data_type = 'commodity';
                        }

                        // 「v2_commodities」表的来源商品 id 更新为目标商品 id
                        $fromCommodity->id = $commodity->id;
                        $fromCommodity->save();
                        $fromCommodity->delete();

                        // 「v2_commodities」表的目标商品 id 更新为来源商品 id
                        $commodity->id = $fromCommodityId;
                        $commodity->save();

                        // 更新计划为已处理
                        $commodityPlanToProcess->state = self::STATE_PROCESSED;
                        $commodityPlanToProcess->save();

                        // 合并完成之后，解锁产品id
                        $key = vsprintf(BaseData::COMMODITY_MERGE_LOCK_FOR_COMMODITY_ID, [$commodityPlanToProcess->from_commodity_id]);
                        Cache::forget($key);
                    }
                } else {
                    // 大宗小包一对多合并
                    $this->oneToManyMerge();
                }
                break;
        }
    }
}
