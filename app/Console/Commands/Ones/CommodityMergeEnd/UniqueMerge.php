<?php

namespace App\Console\Commands\Ones\CommodityMergeEnd;

use App\BulkCommodityDiscard;
use App\BulkCommodityWarehouse;
use App\BulkOutboundOrderDeliveryBoxItem;
use App\BulkOutboundOrderDeliveryItem;
use App\BulkOutboundOrderDeliveryTempBox;
use App\BulkOutboundOrderDeliveryTempItem;
use App\BulkStorageBoxItem;
use App\BulkWarehouseEntryBoxItem;
use App\BulkWarehouseInventoryLog;
use App\BulkWarehousesPutCommodityBatch;
use App\BulkWarehouseStorage;
use App\ChargeDetail;
use App\CommodityDiscard;
use App\CommodityPlan;
use App\CommodityWarehouse;
use App\Exceptions\LogicException;
use App\Helper;
use App\InventoryLog;
use App\Models\RobotOrderJobTask;
use App\Models\RobotPutawayJobTask;
use App\Models\WarehouseStorageCommodityBacklog;
use App\Models\WarehouseStoragePutawayHoldLog;
use App\Models\WarehouseStorageTask;
use App\OrderItem;
use App\WarehouseStocktakeRecommendStorageLog;
use App\ReturnPlanEntryBoxItem;
use App\Services\SnowflakeService;
use App\WarehouseStorageBox;
use App\Warehouse;
use App\WarehouseCommoditiesArea;
use App\InboundOrderStocktakeItem;
use App\WarehouseEntryBoxItem;
use App\DataScopePermission;
use App\WarehouseInventoryLog;
use App\PutawayWarehouseCommodityBatch;
use App\WarehouseStorage;
use App\WarehouseStorageBoxCommodity;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class UniqueMerge extends Command
{
    protected $signature = 'ones:commodity-merge-end:unique-merge';

    protected $description = '产品合并最终脚本，将大宗小包产品最终合并在一起， 包括库存等一系列数据库信息';

    public function handle()
    {
        DB::transaction(function () {
            // 由于此阶段 数据库表在频繁变动当中，所以用直接查询sql的形式来进行查询与修改
            // 首先拿取所有唯一产品
//            $uniques = Cache::rememberForever('unique_local_test', function () {
            $uniques = collect();
            DB::table('unique_commodities')
                ->orderBy('id')
                ->chunkById(5000, function ($chunk) use (&$uniques) {
                    $uniques = $uniques->merge($chunk);
                });
//                return $uniques;
//            });

            $this->info('唯一产品表查询完毕');

//            $plans = Cache::rememberForever('plan_local_test', function () {
            $plans = DB::table('commodity_plans')
                ->get();
//                return $plans;
//            });
            $this->info('计划表查询完毕');

//            $commodities = Cache::rememberForever('commodities_local_test', function () {
            $commodities = collect();
            DB::table('v2_commodities')
                ->orderBy('id')
                ->chunkById(5000, function ($chunk) use (&$commodities) {
                    $commodities = $commodities->merge($chunk);
                });
//                return $commodities;
//            });
            $this->info('v2产品表查询完毕');

            // 创建一下索引
            $planForToCommodityId = $plans->groupBy('to_commodity_id');
            $planForFromCommodityId = $plans->groupBy('from_commodity_id');
            $commodityForUnique = $commodities->groupBy('unique_commodity_id');

            $bar = $this->output->createProgressBar($uniques->count());

            // 拿取需要处理的唯一产品，只处理合并计划和修改计划的产品，其他计划不需要额外处理
            $uniques->each(function ($unique) use ($planForToCommodityId, $commodityForUnique, $planForFromCommodityId, &$bar) {
                $bar->advance();
                if (empty($planForToCommodityId[$unique->id])) {
                    // 反向找一下看看是否存在
                    if (empty($commodityForUnique[$unique->id])) {
                        if (is_null($unique->deleted_at)) {
                            // 如果没有找到对应v2产品，并且唯一产品是正常的没有删除的情况的话，报错
                            throw new LogicException('唯一产品：' . $unique->id . '；没有合并计划，也没有v2产品对应');
                        }
                        // 已经被删除的话，正常跳过
                        return;
                    }
                    $firstCommodity = $commodityForUnique[$unique->id]->first();
                    // 再去看下合并计划表
                    if (empty($planForFromCommodityId[$firstCommodity->id])) {
                        // 正常创建出来的，不处理
                        // 这里要看下， 如果是正常创建的话，但是有两个以上的产品的话，那就说明执行过大小转换了，还是要处理
                        if ($commodityForUnique[$unique->id]->count() == 1) {
                            return;
                        }
                    } else {
                        $planGroup = $planForFromCommodityId[$firstCommodity->id];
                        if (!in_array($planGroup->first()->plan_type, [CommodityPlan::PLAN_TYPE_MERGE, CommodityPlan::PLAN_TYPE_MODIFY, CommodityPlan::PLAN_TYPE_PRESERVE])) {
                            return;
                        }
                    }
                } else {
                    $planGroup = $planForToCommodityId[$unique->id];
                    if (!$planGroup->whereIn('plan_type', [
                        // 保留也要处理，一些产品在保留之后进行了大转小或者小转大，这种也需要处理
                        CommodityPlan::PLAN_TYPE_MERGE, CommodityPlan::PLAN_TYPE_MODIFY, CommodityPlan::PLAN_TYPE_PRESERVE
                    ])->first()) {
                        // 如果不是这三种计划的产品，那么则不处理
                        return;
                    }
                }

                // 开始正式进行处理
                if (empty($commodityForUnique[$unique->id])) {
                    if (!is_null($unique->deleted_at)) {
                        // 如果已经被删除了，那么正常跳过
                        return;
                    }
                    throw new LogicException('唯一产品：' . $unique->id . '；没有找到对应的v2产品。');
                }
                Helper::writeLog('commodity-merge-end-command', '开始处理唯一产品：' . $unique->id);

                $planType = '';
                $plan = null;
                if (!empty($planForToCommodityId[$unique->id])) {
                    $plan = $planForToCommodityId[$unique->id];
                    $planType = $plan->first()->plan_type;
                }
                if (!$plan) {
                    if (!empty($planForFromCommodityId[$unique->id])) {
                        $plan = $planForFromCommodityId[$unique->id];
                        $planType = $plan->first()->plan_type;
                    }
                }
                // 如果是保留计划， 那么看下对应的v2产品有几个，如果只有一个则跳过不处理
                if ($planType == CommodityPlan::PLAN_TYPE_PRESERVE && $commodityForUnique[$unique->id]->count() == 1) {
                    return;
                }
                $this->warn('开始处理唯一产品：' . $unique->id . '；计划类型：' . $planType);

                // 处理完成后， 唯一产品表保存 v2产品对应的sku 和 barcode
                $nowBarCode = explode(',', $unique->platformBarCodes);
                $nowSku = explode(',', $unique->platformSKUs);

                $commodityForUnique[$unique->id]->each(function ($commodity) use ($unique, &$nowBarCode, &$nowSku, $plan, $planType) {
                    if ($planType) {
                        if ($planType == CommodityPlan::PLAN_TYPE_MERGE) {
                            // 提过已经被删除的产品
                            if (!is_null($commodity->deleted_at)) {
                                return;
                            }
                        }
                    }
                    Helper::writeLog('commodity-merge-end-command', '开始处理唯一产品对应v2产品：' . $commodity->id);
                    $this->info('开始处理唯一产品对应v2产品：' . $commodity->id);
                    $this->handleCommodity($commodity, $unique);

                    $nowBarCode[] = $commodity->barCode;
                    $nowSku[] = $commodity->SKU;

                    if ($plan) {
                        $plan->each(function ($p) use (&$nowBarCode, &$nowSku) {
                            $nowBarCode[] = $p->from_barCode;
                            $nowSku[] = $p->from_SKU;
                        });
                    }
                });

                $barCode = implode(',', collect($nowBarCode)->filter()->unique()->toArray());
                $sku = implode(',', collect($nowSku)->filter()->unique()->toArray());
                // 修复部分唯一产品表缺失的 合并前SKU和barCode记录
                DB::table('unique_commodities')
                    ->where('id', $unique->id)
                    ->update([
                        'platformSKUs' => $sku,
                        'platformBarCodes' => $barCode
                    ]);
            });
            echo PHP_EOL;
            $this->info('处理完毕');
        });
    }

    private function handleCommodity($commodity, $uniqueCommodity)
    {
        switch ($commodity->data_type) {
            case 'commodity':
                // 按照小包来处理
                $this->smallWork($commodity, $uniqueCommodity);
                break;
            case 'bulk_commodity':
                // 按照大宗来处理
                $this->bulkWork($commodity, $uniqueCommodity);
                break;
            default:
                // 直接报错
                throw new LogicException('v2产品：' . $commodity->id . '；data_type 无法识别');
        }
    }

    private function handleInveotry($oldCommodity, $newCommodity, $event, $changeMethod, $dataType)
    {
        $oldCommodityId = $oldCommodity->id;
        if ($oldCommodityId == $newCommodity->id) {
            // 老旧id相同不做处理
            return;
        }
        // 处理出入库日志
        // 处理出入库日志
        // 记录每个仓库的库存数量, 都是相同仓库，那么出入库日志记录的剩余数量是要累加的。
        $inventoryQuantity = [];
        // 不从出入库日志来反写出入库日志了，直接查询产品对应的库存数，根据库存数来进行零星下架，并且给新的产品零星上架
        $commodityStorageItems = DB::table('v2_warehouses_storage_box_commodities')
            // 区分不同仓库，不同储位，不同发货区域来处理，发货区域不同储位编号相同其实就是两个储位
            ->select(['warehouse_id', 'container_id', 'storage_area', 'commodity_id', DB::raw("sum(mounted_count) as mounted_count")])
            ->where('commodity_id', $oldCommodityId)
            ->where('mounted_count', '>', 0)
            ->whereNull('deleted_at')
            ->groupBy(['warehouse_id', 'container_id', 'storage_area', 'commodity_id'])
            ->get()
            // 区分不同仓库来处理
            ->groupBy('warehouse_id')
            ->toArray();

        // 统一请求request_id
        $request_id = SnowflakeService::getInstance()->getRequestId();

        foreach ($commodityStorageItems as $warehouseId => $items) {
            // 记录当前仓库总的库存数
            $allMountedCount = 0;
            foreach ($items as $tempCommodityItem) {
                $allMountedCount += $tempCommodityItem->mounted_count;
            }
            foreach ($items as $commodityItem) {
                // 整理数据：
                // 查询对应储位
                $storage = DB::table('v2_warehouses_storages')
                    ->where([
                        'warehouse_id' => $commodityItem->warehouse_id,
                        'storage_area' => $commodityItem->storage_area,
                        'container_id' => $commodityItem->container_id,
                    ])->first();

                // 单次的下架上架出入库日志备注，使用相同的uuid
                $uuid = Str::uuid();
                $date = now()->format('Ymd');
                // 这里就是当前储位的库存，给库存全下了
                $remark = "产品预处理合并 - {$date} - {$uuid} - ";
                $remark .= "条码：{$oldCommodity->barCode} / SKU：{$oldCommodity->SKU} / 储位：{$commodityItem->container_id} 的库存 {$commodityItem->mounted_count}, ";
                $remark .= "数据迁移至新产品条码：{$newCommodity->barCode} / SKU：{$newCommodity->SKU} / 储位：{$commodityItem->container_id} - ";
                $delintingRemark = $remark . " - 原产品库存清零";
                $listingRemark = $remark . " - 新产品库存上架";

                // 以下备注记录到日志
                $logRemark = "产品预处理合并 - {$date} - {$uuid} - ";
                $logRemark .= "转移旧产品ID：{$oldCommodity->id} / 条码：{$oldCommodity->barCode} / SKU：{$oldCommodity->SKU} / 储位：{$commodityItem->container_id} 的库存，";
                $logRemark .= "合并至新产品ID：{$newCommodity->id} / 条码：{$newCommodity->barCode} / SKU：{$newCommodity->SKU} / 储位：{$commodityItem->container_id}";
                $delintingLogRemark = $logRemark . " - 原储位库存下架清零";
                $listingLogRemark = $logRemark . " - 新储位库存上架";
                // 记录一条下架的以及对应的上架的记录
                Helper::writeLog('commodity-merge-inventory-log', $delintingLogRemark);
                Helper::writeLog('commodity-merge-inventory-log', $listingLogRemark);

                // 开始处理下架记录
                $log = new BulkWarehouseInventoryLog();
                $log->storage_area = $commodityItem->storage_area;
                $log->container_type = $storage->container_type;
                $log->container_id = strval($storage->id); //储位的id字;
                $log->container = $commodityItem->container_id; // 储位的编号字;
                // 老的大宗id
                $log->commodity_id = $oldCommodityId;
                $log->user_id = $newCommodity->user_id;
                $log->warehouse_id = $commodityItem->warehouse_id;
                $log->before_quantity = $allMountedCount;
//                    $log->before_quantity = $commodityItem->mounted_count;
                $log->after_quantity = ($allMountedCount - $commodityItem->mounted_count);
                $log->add_quantity = 0;
                $log->deduce_quantity = $commodityItem->mounted_count;
                $log->remark = $delintingRemark;
                $log->total_quantity = strval($allMountedCount - $commodityItem->mounted_count);
                $log->before_maxcount = $storage->maxcount;
                $log->after_maxcount = $storage->maxcount;
                $log->data_type = $dataType;
                $log->event = $event;
                $log->change_method = $changeMethod;
                $log->request_id = $request_id;
                $log->meta = [];
                $log->save();

                $allMountedCount -= $commodityItem->mounted_count;

                // 记录产品在对应储位的累加数据
                // 初始化存储数据
                if (empty($inventoryQuantity[$warehouseId])) {
                    // 这里不能初始化为0，因为小包的数据处理在前，在处理大宗的时候，可能已经有出入库日志了，
                    // 所以累加不能从0开始，要看在当前仓库，是否已经有出入库日志了
                    $inventorLog = WarehouseInventoryLog::query()
                        ->where([
                            'warehouse_id' => $warehouseId,
                            'commodity_id' => $newCommodity->id,
                        ])
                        ->orderByDesc('id')
                        ->first();
                    if ($inventorLog) {
                        $inventoryQuantity[$warehouseId] = [$inventorLog->total_quantity];
                    } else {
                        $inventoryQuantity[$warehouseId] = [0];
                    }
                }
                // 获取上一次的数量
                $lastQuantityIndex = count($inventoryQuantity[$warehouseId]) - 1;
                // 现在需要存入的数量
                $nowQuantity = $inventoryQuantity[$warehouseId][$lastQuantityIndex] + intval($commodityItem->mounted_count);
                $inventoryQuantity[$warehouseId][] = $nowQuantity;

                $beforeQuantity = $inventoryQuantity[$warehouseId][$lastQuantityIndex] ?? 0;
                $afterQuantity = $inventoryQuantity[$warehouseId][$lastQuantityIndex + 1];

                // 对应的下架之后，要在进行上架，使用新产品上架，
                $log = new BulkWarehouseInventoryLog();
                $log->storage_area = $commodityItem->storage_area;
                $log->container_type = $storage->container_type;
                $log->container_id = strval($storage->id); //储位的id字;
                $log->container = $commodityItem->container_id; // 储位的编号字;
                $log->commodity_id = $newCommodity->id;
                $log->user_id = $newCommodity->user_id;
                $log->warehouse_id = $commodityItem->warehouse_id;
                // 之前数量去拿取数据对应仓库的数组的倒数第二条的数量
                $log->before_quantity = $beforeQuantity;
                // 之后数量去拿取数据对应仓库数组的最后一条的数量
                $log->after_quantity = $afterQuantity;
                $log->add_quantity = $commodityItem->mounted_count;
                $log->deduce_quantity = 0;
                $log->remark = $listingRemark;
                $log->total_quantity = strval($afterQuantity);
                $log->before_maxcount = $storage->maxcount;
                $log->after_maxcount = $storage->maxcount;
                $log->data_type = $dataType;
                $log->event = $event;
                $log->change_method = $changeMethod;
                $log->request_id = $request_id;
                $log->meta = [];
                $log->save();
            }
        }

        // 替换出入库日志老的产品id替换为新的产品id
        WarehouseInventoryLog::query()
            ->where('commodity_id', $oldCommodityId)
            ->update([
                'commodity_id' => $newCommodity->id
            ]);
    }

    private function smallWork($commodity, $newCommodity)
    {
        Helper::writeLog('commodity-merge-end-command', 'v2产品：' . $commodity->id . '；进入小包处理流程，准备批量替换表数据');
        Helper::writeLog('commodity-merge-end-command', 'v2产品：' . $commodity->id . '；开始处理出入库日志');
        $this->info('v2产品：' . $commodity->id . '；进入小包处理流程，准备批量替换表数据');
        $this->info('v2产品：' . $commodity->id . '；开始处理出入库日志');

        $commodityId = $commodity->id;

        $this->handleInveotry($commodity, $newCommodity, InventoryLog::EVENT_COMMODITY_STORAGE_CHANGE, InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY, 'commodity');

        Helper::writeLog('commodity-merge-end-command', "开始处理小包批量替换产品id，CommodityId：{$commodityId}，newCommodity：{$newCommodity->id}");
        $this->info("开始处理小包批量替换产品id，CommodityId：{$commodityId}，newCommodity：{$newCommodity->id}");

        // 解除超时限制
        DB::statement("set statement_timeout=0;");

        // 去各个业务表里面去批量替换小包产品id
        // warehouses_storage_commodities_backlogs
        $query = WarehouseStorageCommodityBacklog::query()
            ->where('commodity_id', $commodityId)
            ->withTrashed();
        $sendStr = '开始处理表：warehouses_storage_commodities_backlogs，处理前ID：' . $commodityId . '，处理后ID：' . $newCommodity->id . '，需要处理的条目数：' . $query->count();
        Helper::writeLog('commodity-merge-end-command', $sendStr);
        $query->update([
            'commodity_id' => $newCommodity->id,
        ]);

        // warehouses_commodities_areas
        // 发货区域的替换，这里要看一下，首先查询出来要修改的数据
        // 如果要修改的仓库里面已经有目标数据存在，那么删除现在准备修改的数据

        if ($commodityId != $newCommodity->id) {
            $query = WarehouseCommoditiesArea::query()
                ->where('commodity_id', $commodityId);
            $sendStr = '开始处理表：warehouses_commodities_areas，处理前ID：' . $commodityId . '，处理后ID：' . $newCommodity->id . '，需要处理的条目数：' . $query->count();
            Helper::writeLog('commodity-merge-end-command', $sendStr);
            $query->get()->each(function ($item) use ($newCommodity) {
                // 首先去查询当前仓库是否有目标数据已经存在
                $query = WarehouseCommoditiesArea::query()
                    ->where('commodity_id', $newCommodity->id)
                    ->where('warehouse_id', $item->warehouse_id)
                    ->first();
                if ($query) {
                    // 如果发货区域存在，那么需要看下是流通区还是密集区
                    if ($query->storage_area == Warehouse::AREA_RACK) {
                        // 如果是流通区，那么直接删除自身
                        $item->delete();
                    } else {
                        // 如果现有数据是密集区，那么看下自身是否是流通区
                        if ($item->storage_area == Warehouse::AREA_RACK) {
                            // 替换现有数据
                            $query->delete();
                            $item->commodity_id = $newCommodity->id;
                            $item->save();
                        } else {
                            // 自身也是密集区 那就没有替换的必要了，删除自身
                            $item->delete();
                        }
                    }
                } else {
                    // 不存在则修改
                    $item->commodity_id = $newCommodity->id;
                    $item->save();
                }
            });
        }

        // warehouse_storage_putaway_hold_logs
        $query = WarehouseStoragePutawayHoldLog::query()
            ->where('commodity_id', $commodityId);
        $sendStr = '开始处理表：warehouse_storage_putaway_hold_logs，处理前ID：' . $commodityId . '，处理后ID：' . $newCommodity->id . '，需要处理的条目数：' . $query->count();
        Helper::writeLog('commodity-merge-end-command', $sendStr);
        $query->update([
            'commodity_id' => $newCommodity->id,
        ]);

        // warehouse_handle_items
        $query = DataScopePermission::query()
            ->where('handleable_type', 'App\Commodity')
            ->where('handleable_id', $commodityId);
        $sendStr = '开始处理表：warehouse_handle_items，处理前ID：' . $commodityId . '，处理后ID：' . $newCommodity->id . '，需要处理的条目数：' . $query->count();
        Helper::writeLog('commodity-merge-end-command', $sendStr);
        $query->update([
            'handleable_id' => $newCommodity->id,
        ]);

        // warehouse_entries_stocktake_item
        $query = InboundOrderStocktakeItem::query()
            ->where('commodity_id', $commodityId);
        $sendStr = '开始处理表：warehouse_entries_stocktake_item，处理前ID：' . $commodityId . '，处理后ID：' . $newCommodity->id . '，需要处理的条目数：' . $query->count();
        Helper::writeLog('commodity-merge-end-command', $sendStr);
        $query->update([
            'commodity_id' => $newCommodity->id,
        ]);

        // v2_warehouses_storages
        $query = WarehouseStorage::query()
            ->where('commodity_id', $commodityId);
        $sendStr = '开始处理表：v2_warehouses_storages，处理前ID：' . $commodityId . '，处理后ID：' . $newCommodity->id . '，需要处理的条目数：' . $query->count();
        Helper::writeLog('commodity-merge-end-command', $sendStr);
        $query->update([
            'commodity_id' => $newCommodity->id,
        ]);

        // warehouse_storage_tasks
        $query = WarehouseStorageTask::query()
            ->where('commodity_id', $commodityId);
        $sendStr = '开始处理表：warehouse_storage_tasks，处理前ID：' . $commodityId . '，处理后ID：' . $newCommodity->id . '，需要处理的条目数：' . $query->count();
        Helper::writeLog('commodity-merge-end-command', $sendStr);
        $query->update([
            'commodity_id' => $newCommodity->id,
        ]);

        if ($commodityId != $newCommodity->id) {
            // v2_warehouse_putaway_commodity_batches
            $query = PutawayWarehouseCommodityBatch::query()
                ->where('commodity_id', $commodityId);
            $sendStr = '开始处理表：v2_warehouse_putaway_commodity_batches，处理前ID：' . $commodityId . '，处理后ID：' . $newCommodity->id . '，需要处理的条目数：' . $query->count();
            Helper::writeLog('commodity-merge-end-command', $sendStr);
            $query->get()->each(function ($item) use ($newCommodity) {
                // 首先去查询当前仓库是否有目标数据已经存在
                $query = PutawayWarehouseCommodityBatch::query()
                    ->where('commodity_id', $newCommodity->id)
                    ->where('parent_batch_id', $item->parent_batch_id);
                if ($query->exists()) {
                    $item->commodity_id = $newCommodity->id;
                    $item->save();
                    $item->delete();
                } else {
                    // 不存在则修改
                    $item->commodity_id = $newCommodity->id;
                    $item->save();
                }
            });
        }

        if ($commodityId != $newCommodity->id) {
            // v2_commodity_warehouses
            $query = CommodityWarehouse::query()
                ->where('commodity_id', $commodityId)
                ->withTrashed();
            $sendStr = '开始处理表：v2_commodity_warehouses，处理前ID：' . $commodityId . '，处理后ID：' . $newCommodity->id . '，需要处理的条目数：' . $query->count();
            Helper::writeLog('commodity-merge-end-command', $sendStr);
            $query->get()->each(function ($item) use ($newCommodity) {
                // 首先去查询当前仓库是否有目标数据已经存在
                $query = CommodityWarehouse::query()
                    ->where('commodity_id', $newCommodity->id)
                    ->where('warehouse_id', $item->warehouse_id);
                if ($query->exists()) {
                    $toModel = $query->first();
                    $toModel->total_mounted_count += $item->total_mounted_count;
                    $toModel->sorting_count += $item->sorting_count;
                    $toModel->deleted_at = null;
                    $toModel->save();
                    $item->delete();
                } else {
                    // 不存在则修改
                    $item->commodity_id = $newCommodity->id;
                    $item->save();
                }
            });
        }

        // v2_warehouses_storage_box_commodities
        $query = WarehouseStorageBoxCommodity::query()
            ->where('commodity_id', $commodityId)
            ->withTrashed();
        $sendStr = '开始处理表：v2_warehouses_storage_box_commodities，处理前ID：' . $commodityId . '，处理后ID：' . $newCommodity->id . '，需要处理的条目数：' . $query->count();
        Helper::writeLog('commodity-merge-end-command', $sendStr);
        $query->update([
            'commodity_id' => $newCommodity->id,
        ]);

        // recommend_warehouses_storage
        $query = WarehouseStocktakeRecommendStorageLog::query()
            ->where('commodity_id', $commodityId);
        $sendStr = '开始处理表：recommend_warehouses_storage，处理前ID：' . $commodityId . '，处理后ID：' . $newCommodity->id . '，需要处理的条目数：' . $query->count();
        Helper::writeLog('commodity-merge-end-command', $sendStr);
        $query->update([
            'commodity_id' => $newCommodity->id,
        ]);

        // charge_details
        $query = ChargeDetail::query()
            ->where('chargeable_type', 'App\Commodity')
            ->where('chargeable_id', $commodityId);
        $sendStr = '开始处理表：charge_details，处理前ID：' . $commodityId . '，处理后ID：' . $newCommodity->id . '，需要处理的条目数：' . $query->count();
        Helper::writeLog('commodity-merge-end-command', $sendStr);
        $query->update([
            'chargeable_id' => $newCommodity->id,
        ]);

        // v2_warehouse_entry_box_items
        $query = WarehouseEntryBoxItem::query()
            ->where('commodity_id', $commodityId);
        $sendStr = '开始处理表：v2_warehouse_entry_box_items，处理前ID：' . $commodityId . '，处理后ID：' . $newCommodity->id . '，需要处理的条目数：' . $query->count();
        Helper::writeLog('commodity-merge-end-command', $sendStr);
        $query->update([
            'commodity_id' => $newCommodity->id,
        ]);

        // audits_2024
        $query = DB::table('audits_2024')
            ->where('auditable_type', 'App\Commodity')
            ->where('auditable_id', $commodityId);
        $sendStr = '开始处理表：audits_2024，处理前ID：' . $commodityId . '，处理后ID：' . $newCommodity->id . '，需要处理的条目数：' . $query->count();
        Helper::writeLog('commodity-merge-end-command', $sendStr);
        $query->update([
            'auditable_id' => $newCommodity->id,
        ]);

        // commodity_discards
        $query = CommodityDiscard::query()
            ->where('commodity_id', $commodityId);
        $sendStr = '开始处理表：commodity_discards，处理前ID：' . $commodityId . '，处理后ID：' . $newCommodity->id . '，需要处理的条目数：' . $query->count();
        Helper::writeLog('commodity-merge-end-command', $sendStr);
        $query->update([
            'commodity_id' => $newCommodity->id,
        ]);

        // order_items
        $query = OrderItem::query()
            ->where('commodity_id', $commodityId);
        $sendStr = '开始处理表：order_items，处理前ID：' . $commodityId . '，处理后ID：' . $newCommodity->id . '，需要处理的条目数：' . $query->count();
        Helper::writeLog('commodity-merge-end-command', $sendStr);
        $query->update([
            'commodity_id' => $newCommodity->id,
        ]);

        // robot_order_job_tasks
        $query = RobotOrderJobTask::query()
            ->where('commodity_id', $commodityId);
        $sendStr = '开始处理表：robot_order_job_tasks，处理前ID：' . $commodityId . '，处理后ID：' . $newCommodity->id . '，需要处理的条目数：' . $query->count();
        Helper::writeLog('commodity-merge-end-command', $sendStr);
        $query->update([
            'commodity_id' => $newCommodity->id,
        ]);

        // robot_putaway_job_tasks
        $query = RobotPutawayJobTask::query()
            ->where('commodity_id', $commodityId);
        $sendStr = '开始处理表：robot_putaway_job_tasks，处理前ID：' . $commodityId . '，处理后ID：' . $newCommodity->id . '，需要处理的条目数：' . $query->count();
        Helper::writeLog('commodity-merge-end-command', $sendStr);
        $query->update([
            'commodity_id' => $newCommodity->id,
        ]);

        // v2_warehouses_storage_boxes
        $query = WarehouseStorageBox::query()
            ->where('tracking_no', 'commodity-' . $commodityId);
        $sendStr = '开始处理表：v2_warehouses_storage_boxes，处理前ID：' . $commodityId . '，处理后ID：' . $newCommodity->id . '，需要处理的条目数：' . $query->count();
        Helper::writeLog('commodity-merge-end-command', $sendStr);
        $query->update([
            'tracking_no' => 'commodity-' . $newCommodity->id,
        ]);

        Helper::writeLog('commodity-merge-end-command', 'v2产品：' . $commodityId . '；批量替换处理完毕');
        $this->info('v2产品：' . $commodityId . '；批量替换处理完毕');
    }

    private function bulkWork($bulkCommodity, $newBulkCommodity)
    {
        Helper::writeLog('commodity-merge-end-command', 'v2产品：' . $bulkCommodity->id . '；进入大宗处理流程，准备批量替换表数据');
        Helper::writeLog('commodity-merge-end-command', 'v2产品：' . $bulkCommodity->id . '；开始处理出入库日志');
        $this->info('v2产品：' . $bulkCommodity->id . '；进入大宗处理流程，准备批量替换表数据');
        $this->info('v2产品：' . $bulkCommodity->id . '；开始处理出入库日志');

        $bulkCommodityId = $bulkCommodity->id;

        $this->handleInveotry($bulkCommodity, $newBulkCommodity, InventoryLog::EVENT_BULK_COMMODITY_STORAGE_CHANGE, InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY, 'bulk_commodity');

        Helper::writeLog('commodity-merge-end-command', "开始处理大宗批量替换产品id，bulkCommodityId：{$bulkCommodityId}，newBulkCommodity：{$newBulkCommodity->id}");
        $this->info("开始处理大宗批量替换产品id，bulkCommodityId：{$bulkCommodityId}，newBulkCommodity：{$newBulkCommodity->id}");

        // 解除超时限制
        DB::statement("set statement_timeout=0;");

        // 去各个业务表里面去批量替换大宗产品id
        // warehouses_storage_commodities_backlogs
        $query = WarehouseStorageCommodityBacklog::query()
            ->where('commodity_id', $bulkCommodityId)
            ->withTrashed();
        $sendStr = '开始处理表：warehouses_storage_commodities_backlogs，处理前ID：' . $bulkCommodityId . '，处理后ID：' . $newBulkCommodity->id . '，需要处理的条目数：' . $query->count();
        Helper::writeLog('commodity-merge-end-command', $sendStr);
        $query->update([
            'commodity_id' => $newBulkCommodity->id,
        ]);

        // warehouses_commodities_areas
        // 发货区域的替换，这里要看一下，首先查询出来要修改的数据
        // 如果要修改的仓库里面已经有目标数据存在，那么删除现在准备修改的数据

        if ($bulkCommodityId != $newBulkCommodity->id) {
            $query = WarehouseCommoditiesArea::query()
                ->where('commodity_id', $bulkCommodityId);
            $sendStr = '开始处理表：warehouses_commodities_areas，处理前ID：' . $bulkCommodityId . '，处理后ID：' . $newBulkCommodity->id . '，需要处理的条目数：' . $query->count();
            Helper::writeLog('commodity-merge-end-command', $sendStr);
            $query->get()->each(function ($item) use ($newBulkCommodity) {
                // 首先去查询当前仓库是否有目标数据已经存在
                $query = WarehouseCommoditiesArea::query()
                    ->where('commodity_id', $newBulkCommodity->id)
                    ->where('warehouse_id', $item->warehouse_id)
                    ->first();
                if ($query) {
                    // 如果发货区域存在，那么需要看下是流通区还是密集区
                    if ($query->storage_area == Warehouse::AREA_RACK) {
                        // 如果是流通区，那么直接删除自身
                        $item->delete();
                    } else {
                        // 如果现有数据是密集区，那么看下自身是否是流通区
                        if ($item->storage_area == Warehouse::AREA_RACK) {
                            // 替换现有数据
                            $query->delete();
                            $item->commodity_id = $newBulkCommodity->id;
                            $item->save();
                        } else {
                            // 自身也是密集区 那就没有替换的必要了，删除自身
                            $item->delete();
                        }
                    }
                } else {
                    // 不存在则修改
                    $item->commodity_id = $newBulkCommodity->id;
                    $item->save();
                }
            });
        }

        // warehouse_storage_putaway_hold_logs
        $query = WarehouseStoragePutawayHoldLog::query()
            ->where('commodity_id', $bulkCommodityId);
        $sendStr = '开始处理表：warehouse_storage_putaway_hold_logs，处理前ID：' . $bulkCommodityId . '，处理后ID：' . $newBulkCommodity->id . '，需要处理的条目数：' . $query->count();
        Helper::writeLog('commodity-merge-end-command', $sendStr);
        $query->update([
            'commodity_id' => $newBulkCommodity->id,
        ]);

        // warehouse_handle_items
        $query = DataScopePermission::query()
            ->where('handleable_type', 'App\BulkCommodity')
            ->where('handleable_id', $bulkCommodityId);
        $sendStr = '开始处理表：warehouse_handle_items，处理前ID：' . $bulkCommodityId . '，处理后ID：' . $newBulkCommodity->id . '，需要处理的条目数：' . $query->count();
        Helper::writeLog('commodity-merge-end-command', $sendStr);
        $query->update([
            'handleable_id' => $newBulkCommodity->id,
        ]);

        // warehouse_entries_stocktake_item
        $query = InboundOrderStocktakeItem::query()
            ->where('commodity_id', $bulkCommodityId);
        $sendStr = '开始处理表：warehouse_entries_stocktake_item，处理前ID：' . $bulkCommodityId . '，处理后ID：' . $newBulkCommodity->id . '，需要处理的条目数：' . $query->count();
        Helper::writeLog('commodity-merge-end-command', $sendStr);
        $query->update([
            'commodity_id' => $newBulkCommodity->id,
        ]);

        // v2_warehouses_storages
        $query = BulkWarehouseStorage::query()
            ->where('commodity_id', $bulkCommodityId);
        $sendStr = '开始处理表：v2_warehouses_storages，处理前ID：' . $bulkCommodityId . '，处理后ID：' . $newBulkCommodity->id . '，需要处理的条目数：' . $query->count();
        Helper::writeLog('commodity-merge-end-command', $sendStr);
        $query->update([
            'commodity_id' => $newBulkCommodity->id,
        ]);

        // warehouse_storage_tasks
        $query = WarehouseStorageTask::query()
            ->where('commodity_id', $bulkCommodityId);
        $sendStr = '开始处理表：warehouse_storage_tasks，处理前ID：' . $bulkCommodityId . '，处理后ID：' . $newBulkCommodity->id . '，需要处理的条目数：' . $query->count();
        Helper::writeLog('commodity-merge-end-command', $sendStr);
        $query->update([
            'commodity_id' => $newBulkCommodity->id,
        ]);

        // return_plan_entry_box_items
        $query = ReturnPlanEntryBoxItem::query()
            ->where('commodity_id', $bulkCommodityId);
        $sendStr = '开始处理表：return_plan_entry_box_items，处理前ID：' . $bulkCommodityId . '，处理后ID：' . $newBulkCommodity->id . '，需要处理的条目数：' . $query->count();
        Helper::writeLog('commodity-merge-end-command', $sendStr);
        $query->update([
            'commodity_id' => $newBulkCommodity->id,
        ]);

        if ($bulkCommodityId != $newBulkCommodity->id) {
            // v2_warehouse_putaway_commodity_batches
            $query = BulkWarehousesPutCommodityBatch::query()
                ->where('commodity_id', $bulkCommodityId);
            $sendStr = '开始处理表：v2_warehouse_putaway_commodity_batches，处理前ID：' . $bulkCommodityId . '，处理后ID：' . $newBulkCommodity->id . '，需要处理的条目数：' . $query->count();
            Helper::writeLog('commodity-merge-end-command', $sendStr);
            $query->get()->each(function ($item) use ($newBulkCommodity) {
                // 首先去查询当前仓库是否有目标数据已经存在
                $query = BulkWarehousesPutCommodityBatch::query()
                    ->where('commodity_id', $newBulkCommodity->id)
                    ->where('parent_batch_id', $item->parent_batch_id);
                if ($query->exists()) {
                    $item->commodity_id = $newBulkCommodity->id;
                    $item->save();
                    $item->delete();
                } else {
                    // 不存在则修改
                    $item->commodity_id = $newBulkCommodity->id;
                    $item->save();
                }
            });
        }

        if ($bulkCommodityId != $newBulkCommodity->id) {
            // v2_commodity_warehouses
            $query = BulkCommodityWarehouse::query()
                ->where('commodity_id', $bulkCommodityId)
                ->withTrashed();
            $sendStr = '开始处理表：v2_commodity_warehouses，处理前ID：' . $bulkCommodityId . '，处理后ID：' . $newBulkCommodity->id . '，需要处理的条目数：' . $query->count();
            Helper::writeLog('commodity-merge-end-command', $sendStr);
            $query->get()->each(function ($item) use ($newBulkCommodity) {
                // 首先去查询当前仓库是否有目标数据已经存在
                $query = BulkCommodityWarehouse::query()
                    ->where('commodity_id', $newBulkCommodity->id)
                    ->where('warehouse_id', $item->warehouse_id);
                if ($query->exists()) {
                    $toModel = $query->first();
                    $toModel->total_mounted_count += $item->total_mounted_count;
                    $toModel->sorting_count += $item->sorting_count;
                    $toModel->deleted_at = null;
                    $toModel->save();
                    $item->delete();
                } else {
                    // 不存在则修改
                    $item->commodity_id = $newBulkCommodity->id;
                    $item->save();
                }
            });
        }

        // v2_warehouses_storage_box_commodities
        $query = BulkStorageBoxItem::query()
            ->where('commodity_id', $bulkCommodityId)
            ->withTrashed();
        $sendStr = '开始处理表：v2_warehouses_storage_box_commodities，处理前ID：' . $bulkCommodityId . '，处理后ID：' . $newBulkCommodity->id . '，需要处理的条目数：' . $query->count();
        Helper::writeLog('commodity-merge-end-command', $sendStr);
        $query->update([
            'commodity_id' => $newBulkCommodity->id,
        ]);

        // recommend_warehouses_storage
        $query = WarehouseStocktakeRecommendStorageLog::query()
            ->where('commodity_id', $bulkCommodityId);
        $sendStr = '开始处理表：recommend_warehouses_storage，处理前ID：' . $bulkCommodityId . '，处理后ID：' . $newBulkCommodity->id . '，需要处理的条目数：' . $query->count();
        Helper::writeLog('commodity-merge-end-command', $sendStr);
        $query->update([
            'commodity_id' => $newBulkCommodity->id,
        ]);

        // charge_details
        $query = ChargeDetail::query()
            ->where('chargeable_type', 'App\BulkCommodity')
            ->where('chargeable_id', $bulkCommodityId);
        $sendStr = '开始处理表：charge_details，处理前ID：' . $bulkCommodityId . '，处理后ID：' . $newBulkCommodity->id . '，需要处理的条目数：' . $query->count();
        Helper::writeLog('commodity-merge-end-command', $sendStr);
        $query->update([
            'chargeable_id' => $newBulkCommodity->id,
        ]);

        // v2_warehouse_entry_box_items
        $query = BulkWarehouseEntryBoxItem::query()
            ->where('commodity_id', $bulkCommodityId);
        $sendStr = '开始处理表：v2_warehouse_entry_box_items，处理前ID：' . $bulkCommodityId . '，处理后ID：' . $newBulkCommodity->id . '，需要处理的条目数：' . $query->count();
        Helper::writeLog('commodity-merge-end-command', $sendStr);
        $query->update([
            'commodity_id' => $newBulkCommodity->id,
        ]);

        // bulk_outbound_order_delivery_temp_items
        $query = BulkOutboundOrderDeliveryTempItem::query()
            ->where('commodity_id', $bulkCommodityId);
        $sendStr = '开始处理表：bulk_outbound_order_delivery_temp_items，处理前ID：' . $bulkCommodityId . '，处理后ID：' . $newBulkCommodity->id . '，需要处理的条目数：' . $query->count();
        Helper::writeLog('commodity-merge-end-command', $sendStr);
        $query->update([
            'commodity_id' => $newBulkCommodity->id,
        ]);

        // bulk_outbound_order_delivery_temp_boxes
        $query = BulkOutboundOrderDeliveryTempBox::query()
            ->where('commodity_id', $bulkCommodityId);
        $sendStr = '开始处理表：bulk_outbound_order_delivery_temp_boxes，处理前ID：' . $bulkCommodityId . '，处理后ID：' . $newBulkCommodity->id . '，需要处理的条目数：' . $query->count();
        Helper::writeLog('commodity-merge-end-command', $sendStr);
        $query->update([
            'commodity_id' => $newBulkCommodity->id,
        ]);

        // bulk_outbound_order_delivery_items
        $query = BulkOutboundOrderDeliveryItem::query()
            ->where('commodity_id', $bulkCommodityId);
        $sendStr = '开始处理表：bulk_outbound_order_delivery_items，处理前ID：' . $bulkCommodityId . '，处理后ID：' . $newBulkCommodity->id . '，需要处理的条目数：' . $query->count();
        Helper::writeLog('commodity-merge-end-command', $sendStr);
        $query->update([
            'commodity_id' => $newBulkCommodity->id,
        ]);

        // bulk_outbound_order_delivery_box_items
        $query = BulkOutboundOrderDeliveryBoxItem::query()
            ->where('commodity_id', $bulkCommodityId);
        $sendStr = '开始处理表：bulk_outbound_order_delivery_box_items，处理前ID：' . $bulkCommodityId . '，处理后ID：' . $newBulkCommodity->id . '，需要处理的条目数：' . $query->count();
        Helper::writeLog('commodity-merge-end-command', $sendStr);
        $query->update([
            'commodity_id' => $newBulkCommodity->id,
        ]);

        // bulk_commodity_discards
        $query = BulkCommodityDiscard::query()
            ->where('commodity_id', $bulkCommodityId);
        $sendStr = '开始处理表：bulk_commodity_discards，处理前ID：' . $bulkCommodityId . '，处理后ID：' . $newBulkCommodity->id . '，需要处理的条目数：' . $query->count();
        Helper::writeLog('commodity-merge-end-command', $sendStr);
        $query->update([
            'commodity_id' => $newBulkCommodity->id,
        ]);

        // audits_2024
        $query = DB::table('audits_2024')
            ->where('auditable_type', 'App\BulkCommodity')
            ->where('auditable_id', $bulkCommodityId);
        $sendStr = '开始处理表：audits_2024，处理前ID：' . $bulkCommodityId . '，处理后ID：' . $newBulkCommodity->id . '，需要处理的条目数：' . $query->count();
        Helper::writeLog('commodity-merge-end-command', $sendStr);
        $query->update([
            'auditable_id' => $newBulkCommodity->id,
        ]);

        // v2_warehouses_storage_boxes
        $query = WarehouseStorageBox::query()
            ->where('tracking_no', 'commodity-' . $bulkCommodityId);
        $sendStr = '开始处理表：v2_warehouses_storage_boxes，处理前ID：' . $bulkCommodityId . '，处理后ID：' . $newBulkCommodity->id . '，需要处理的条目数：' . $query->count();
        Helper::writeLog('commodity-merge-end-command', $sendStr);
        $query->update([
            'tracking_no' => 'commodity-' . $newBulkCommodity->id,
        ]);

        Helper::writeLog('commodity-merge-end-command', 'v2产品：' . $bulkCommodity->id . '；批量替换处理完毕');
        $this->info('v2产品：' . $bulkCommodity->id . '；批量替换处理完毕');
    }
}
