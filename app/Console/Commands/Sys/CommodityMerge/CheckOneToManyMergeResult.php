<?php

namespace App\Console\Commands\Sys\CommodityMerge;

use App\BulkCommodity;
use App\BulkCommodityDiscard;
use App\BulkCommodityWarehouse;
use App\BulkOutboundOrderDeliveryBoxItem;
use App\BulkOutboundOrderDeliveryItem;
use App\BulkOutboundOrderDeliveryTempBox;
use App\BulkOutboundOrderDeliveryTempItem;
use App\BulkStorageBoxItem;
use App\BulkWarehouseEntryBoxItem;
use App\BulkWarehousesPutCommodityBatch;
use App\BulkWarehouseStorage;
use App\ChargeDetail;
use App\Commodity;
use App\CommodityPlan;
use App\Helper;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\Models\WarehouseStoragePutawayHoldLog;
use App\Models\WarehouseStorageTask;
use App\RecommendWarehouseStorage;
use App\ReturnPlanEntryBoxItem;
use App\Services\Notify\Feishu;
use App\UniqueCommodity;
use App\WarehouseCommoditiesArea;
use App\WarehouseEntriesStocktakeItem;
use App\WarehouseHandleItem;
use Illuminate\Console\Command;

class CheckOneToManyMergeResult extends Command
{
    protected $signature = "sys:commodity-merge:check-one-to-many-merge-result";

    protected $description = '检查已经合并完毕的一对多结果，查看产品id的修改是否完善';

    public function handle()
    {
        $now = now()->startOfDay();
        $log = [];
        // 只查询当天完成的合并计划
        CommodityPlan::query()
            ->select(['to_commodity_id'])
            ->where('updated_at', '>', $now)
            ->where('state', CommodityPlan::STATE_PROCESSED)
            ->groupBy('to_commodity_id')
            ->havingRaw('COUNT(*) > 2')
            ->pluck('to_commodity_id')
            ->each(function ($toCommodityId) use (&$log) {
                // 这些查询出来的数据 就是一度多合并的数据
                // 查询唯一产品表
                /** @var UniqueCommodity|Commodity|BulkCommodity|null $uniqueCommodity */
                $uniqueCommodity = UniqueCommodity::query()->find($toCommodityId);
                if (is_null($uniqueCommodity)) {
                    $log[] = 'to_commodity_id：' . $toCommodityId . ' 在唯一产品表中未查找到对应产品';
                    return;
                }

                // 继续进行检测
                /** @psalm-suppress UndefinedMagicPropertyFetch */
                $bulkCommodity = BulkCommodity::query()
                    /** @psalm-suppress UndefinedMagicPropertyFetch */
                    ->where('SKU', $uniqueCommodity->SKU)
                    ->get();
                if (count($bulkCommodity) > 1) {
                    /** @psalm-suppress UndefinedMagicPropertyFetch */
                    $log[] = '大宗产品：SKU：' . $uniqueCommodity->SKU . ' 在大宗产品表中存在: ' . count($bulkCommodity) . ' 个产品';
                    return;
                }
                $newBulkCommodity = $bulkCommodity[0];

                // 查询被删除掉的大宗产品
                /** @psalm-suppress UndefinedMagicPropertyFetch */
                $oldBulkCommodityIds = BulkCommodity::query()
                    /** @psalm-suppress UndefinedMagicPropertyFetch */
                    ->where('SKU', $uniqueCommodity->SKU)
                    ->where('id', '!=', $newBulkCommodity->id)
                    ->where('unique_commodity_id', $toCommodityId)
                    ->withTrashed()
                    ->pluck('id')
                    ->toArray();

                // 去不同的表里面去查询是否还存在旧的产品id
                $query = WarehousesStorageCommoditiesBacklog::query()
                    ->whereIn('commodity_id', $oldBulkCommodityIds)
                    ->withTrashed()
                    ->exists();
                if ($query) {
                    // 如果存在，则进行报错推送
                    $log[] = "模型：WarehousesStorageCommoditiesBacklog，依然存在旧产品ID，" . json_encode($oldBulkCommodityIds) . "，请查找原因并进行修复";
                }

                $query = WarehouseCommoditiesArea::query()
                    ->whereIn('commodity_id', $oldBulkCommodityIds)
                    ->exists();
                if ($query) {
                    // 如果存在，则进行报错推送
                    $log[] = "模型：WarehouseCommoditiesArea，依然存在旧产品ID，" . json_encode($oldBulkCommodityIds) . "，请查找原因并进行修复";
                }

                $query = WarehouseStoragePutawayHoldLog::query()
                    ->whereIn('commodity_id', $oldBulkCommodityIds)
                    ->exists();
                if ($query) {
                    // 如果存在，则进行报错推送
                    $log[] = "模型：WarehouseStoragePutawayHoldLog，依然存在旧产品ID，" . json_encode($oldBulkCommodityIds) . "，请查找原因并进行修复";
                }

                $query = WarehouseHandleItem::query()
                    ->where('handleable_type', 'App\BulkCommodity')
                    ->whereIn('handleable_id', $oldBulkCommodityIds)
                    ->exists();
                if ($query) {
                    // 如果存在，则进行报错推送
                    $log[] = "模型：WarehouseHandleItem，依然存在旧产品ID，" . json_encode($oldBulkCommodityIds) . "，请查找原因并进行修复";
                }

                $query = WarehouseEntriesStocktakeItem::query()
                    ->whereIn('commodity_id', $oldBulkCommodityIds)
                    ->exists();
                if ($query) {
                    // 如果存在，则进行报错推送
                    $log[] = "模型：WarehouseEntriesStocktakeItem，依然存在旧产品ID，" . json_encode($oldBulkCommodityIds) . "，请查找原因并进行修复";
                }

                $query = BulkWarehouseStorage::query()
                    ->whereIn('commodity_id', $oldBulkCommodityIds)
                    ->exists();
                if ($query) {
                    // 如果存在，则进行报错推送
                    $log[] = "模型：BulkWarehouseStorage，依然存在旧产品ID，" . json_encode($oldBulkCommodityIds) . "，请查找原因并进行修复";
                }

                $query = WarehouseStorageTask::query()
                    ->whereIn('commodity_id', $oldBulkCommodityIds)
                    ->exists();
                if ($query) {
                    // 如果存在，则进行报错推送
                    $log[] = "模型：WarehouseStorageTask，依然存在旧产品ID，" . json_encode($oldBulkCommodityIds) . "，请查找原因并进行修复";
                }

                $query = ReturnPlanEntryBoxItem::query()
                    ->whereIn('commodity_id', $oldBulkCommodityIds)
                    ->exists();
                if ($query) {
                    // 如果存在，则进行报错推送
                    $log[] = "模型：ReturnPlanEntryBoxItem，依然存在旧产品ID，" . json_encode($oldBulkCommodityIds) . "，请查找原因并进行修复";
                }

                $query = BulkWarehousesPutCommodityBatch::query()
                    ->whereIn('commodity_id', $oldBulkCommodityIds)
                    ->exists();
                if ($query) {
                    // 如果存在，则进行报错推送
                    $log[] = "模型：BulkWarehousesPutCommodityBatch，依然存在旧产品ID，" . json_encode($oldBulkCommodityIds) . "，请查找原因并进行修复";
                }

                $query = BulkCommodityWarehouse::query()
                    ->whereIn('commodity_id', $oldBulkCommodityIds)
                    ->exists();
                if ($query) {
                    // 如果存在，则进行报错推送
                    $log[] = "模型：BulkCommodityWarehouse，依然存在旧产品ID，" . json_encode($oldBulkCommodityIds) . "，请查找原因并进行修复";
                }

                $query = BulkStorageBoxItem::query()
                    ->whereIn('commodity_id', $oldBulkCommodityIds)
                    ->withTrashed()
                    ->exists();
                if ($query) {
                    // 如果存在，则进行报错推送
                    $log[] = "模型：BulkStorageBoxItem，依然存在旧产品ID，" . json_encode($oldBulkCommodityIds) . "，请查找原因并进行修复";
                }

                $query = RecommendWarehouseStorage::query()
                    ->whereIn('commodity_id', $oldBulkCommodityIds)
                    ->exists();
                if ($query) {
                    // 如果存在，则进行报错推送
                    $log[] = "模型：RecommendWarehouseStorage，依然存在旧产品ID，" . json_encode($oldBulkCommodityIds) . "，请查找原因并进行修复";
                }

                $query = ChargeDetail::query()
                    ->where('chargeable_type', 'App\BulkCommodity')
                    ->whereIn('chargeable_id', $oldBulkCommodityIds)
                    ->exists();
                if ($query) {
                    // 如果存在，则进行报错推送
                    $log[] = "模型：ChargeDetail，依然存在旧产品ID，" . json_encode($oldBulkCommodityIds) . "，请查找原因并进行修复";
                }

                $query = BulkWarehouseEntryBoxItem::query()
                    ->whereIn('commodity_id', $oldBulkCommodityIds)
                    ->exists();
                if ($query) {
                    // 如果存在，则进行报错推送
                    $log[] = "模型：BulkWarehouseEntryBoxItem，依然存在旧产品ID，" . json_encode($oldBulkCommodityIds) . "，请查找原因并进行修复";
                }

                $query = BulkOutboundOrderDeliveryTempItem::query()
                    ->whereIn('commodity_id', $oldBulkCommodityIds)
                    ->exists();
                if ($query) {
                    // 如果存在，则进行报错推送
                    $log[] = "模型：BulkOutboundOrderDeliveryTempItem，依然存在旧产品ID，" . json_encode($oldBulkCommodityIds) . "，请查找原因并进行修复";
                }

                $query = BulkOutboundOrderDeliveryTempBox::query()
                    ->whereIn('commodity_id', $oldBulkCommodityIds)
                    ->exists();
                if ($query) {
                    // 如果存在，则进行报错推送
                    $log[] = "模型：BulkOutboundOrderDeliveryTempBox，依然存在旧产品ID，" . json_encode($oldBulkCommodityIds) . "，请查找原因并进行修复";
                }

                $query = BulkOutboundOrderDeliveryItem::query()
                    ->whereIn('commodity_id', $oldBulkCommodityIds)
                    ->exists();
                if ($query) {
                    // 如果存在，则进行报错推送
                    $log[] = "模型：BulkOutboundOrderDeliveryItem，依然存在旧产品ID，" . json_encode($oldBulkCommodityIds) . "，请查找原因并进行修复";
                }

                $query = BulkOutboundOrderDeliveryBoxItem::query()
                    ->whereIn('commodity_id', $oldBulkCommodityIds)
                    ->exists();
                if ($query) {
                    // 如果存在，则进行报错推送
                    $log[] = "模型：BulkOutboundOrderDeliveryBoxItem，依然存在旧产品ID，" . json_encode($oldBulkCommodityIds) . "，请查找原因并进行修复";
                }

                $query = BulkCommodityDiscard::query()
                    ->whereIn('commodity_id', $oldBulkCommodityIds)
                    ->exists();
                if ($query) {
                    // 如果存在，则进行报错推送
                    $log[] = "模型：BulkCommodityDiscard，依然存在旧产品ID，" . json_encode($oldBulkCommodityIds) . "，请查找原因并进行修复";
                }
            });

        // 处理日志，以及推送
        if (count($log) != 0) {
            $log = array_merge(['【产品合并计划一对多替换ID检查】'], $log);
            $logStr = implode("\n", $log);

            Helper::writeLog('commodity-merge-check', $logStr);
            Feishu::sendNotifyText($logStr, Feishu::LEVEL_ERROR);
        }

        collect($log)->each(function ($item) {
            $this->info($item);
        });
    }
}
