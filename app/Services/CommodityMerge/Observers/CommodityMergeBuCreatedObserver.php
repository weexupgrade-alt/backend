<?php

namespace App\Services\CommodityMerge\Observers;

use App\BulkCommodity;
use App\BulkOutboundOrder;
use App\BulkOutboundOrderDeliveryItem;
use App\BulkWarehouseEntry;
use App\BulkWarehouseEntryBoxItem;
use App\Commodity;
use App\CommodityPlan;
use App\Exceptions\LogicException;
use App\Helper;
use App\Models\WarehouseStorageTask;
use App\OrderItem;
use App\OutboundOrder;
use App\ReturnOrder;
use App\ReturnPlanEntry;
use App\ReturnPlanEntryBoxItem;
use App\ReturnPlanEntryError;
use App\Services\CommodityMerge\BaseData;
use App\Services\CommodityMerge\MergeCommodity;
use App\Services\DataType\Scopes\DataTypeScope;
use App\WarehouseEntriesStocktake;
use App\WarehouseEntry;
use App\WarehouseEntryBoxItem;
use Illuminate\Support\Facades\Cache;

/**
 * @description 系统内所有业务在创建的时候，检查是否存在正在合并的产品
 */
class CommodityMergeBuCreatedObserver
{
    public static function isCommodityExits($commodityId)
    {
        $cacheKey = vsprintf(BaseData::COMMODITY_MERGE_LOCK_FOR_COMMODITY_ID, [$commodityId]);
        // 根据创建的产品拿取对应的产品合并锁，查看当前产品是否正在合并
        $lock = Cache::get($cacheKey);
        if ($lock) {
            /** @var Commodity|BulkCommodity|null $commodity */
            $commodity = Commodity::query()->withoutGlobalScope(DataTypeScope::class)->withTrashed()->find($commodityId);
            throw new LogicException("产品SKU：{$commodity->SKU}，正在进行合并，在此期间暂时不能进行业务操作");
        }
    }

    public function creating($model)
    {
        $className = get_class($model);
        switch ($className) {
            case BulkWarehouseEntryBoxItem::class:
            case WarehouseEntryBoxItem::class:
            case BulkOutboundOrderDeliveryItem::class:
            case WarehouseStorageTask::class:
            case ReturnPlanEntryBoxItem::class:
            case OrderItem::class:
                self::isCommodityExits($model->commodity_id);
                break;
            default:
                break;
        }
    }

    // 监听删除
    public function deleted($model)
    {
        $className = get_class($model);
        switch ($className) {
            // 被删除，去查询业务正在使用的产品
            case WarehouseEntry::class: // 小包头程
            case BulkWarehouseEntry::class: // 大宗头程
            case OutboundOrder::class: // 小包出库单
            case BulkOutboundOrder::class: // 大宗出库单
            case WarehouseStorageTask::class: // 任务
            case ReturnPlanEntry::class: // 大宗退仓订单
            case ReturnOrder::class: // 小包退件订单
            case WarehouseEntriesStocktake::class: // 清点单
            case ReturnPlanEntryError::class: // 异常货物等待处理状态
                $commodityIds = BaseData::getBuCommodityIds($className, $model->id);
                // 查看产品合并表，找到有需要合并的产品来进行最终合并
                CommodityPlan::query()
                    ->whereIn('from_commodity_id', $commodityIds)
                    ->whereIn('state', [CommodityPlan::STATE_PROCESSING, CommodityPlan::STATE_WAITING_FOR_BUSINESS_END])
                    ->get()
                    ->each(function ($item) use ($commodityIds, $className, $model) {
                        // 查看现在待处理的产品 有没有现在业务完成的。
                        $toCommodityId = $item->from_commodity_id;
                        if (in_array($toCommodityId, $commodityIds)) {
                            Helper::writeLog('commodity-merge-event-drive', json_encode([
                                'msg' => '【事件驱动产品合并计划运行-业务删除】',
                                'modelName' => $className,
                                'modelId' => $model->id,
                                'toState' => 'deleted',
                                'commodity_id' => $toCommodityId,
                            ]));
                            $mergeManager = new MergeCommodity($item->id, $item);
                            $mergeManager->merge();
                        }
                    });
                break;
            default:
                break;
        }
    }
}
