<?php

namespace App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\logic;

use App\InboundOrderStocktakeItem;
use App\Models\SfExpress\SfInboundOrder;
use Throwable;

class InboundLogic
{
    /**
     * @desc 根据入库单详情的 sku_no 获取对应上架数据
     *
     * @param SfInboundOrder $sfInboundOrder
     * @param int|null $stockTakeId // 指定盘点批次id
     *
     * @return array
     * @throws Throwable
     */
    public static function getPutAwayData(SfInboundOrder $sfInboundOrder, int $stockTakeId = null): array
    {
        // 获取 sf sku_no => 至美通commodity_id 的映射
        $commodityMap = $sfInboundOrder->getInboundOrderProductIds();
        // 获取盘点记录
        $stockTakeItems = InboundOrderStocktakeItem::query();
        if ($stockTakeId) {// 批次盘点查询
            $stockTakeItems->where('stocktake_id', $stockTakeId);
        } else {// 明细查询所有
            $stockTakeIds = $sfInboundOrder->inboundOrder->stockTake->pluck('id')->all();
            $stockTakeItems->whereIn('stocktake_id', $stockTakeIds);
        }
        $stockTakeItems = $stockTakeItems->where('warehouse_id', $sfInboundOrder->inboundOrder->warehouse_id)
            ->get(['commodity_id', 'put_item_count', 'unqualified_count', 'count']);

        // commodity_id => put_item_count 汇总
        $stockTakeCountMap = $stockTakeItems
            ->groupBy('commodity_id')
            ->map(fn($items) => $items->sum('put_item_count'))
            ->toArray();
        // unqualified_count => put_item_count 不合格产品 汇总
        $unqualifiedCountMap = $stockTakeItems
            ->groupBy('commodity_id')
            ->map(fn($items) => $items->sum('unqualified_count'))
            ->toArray();
        // 所有产品数量
        $totalCount = array_sum($stockTakeCountMap) + array_sum($unqualifiedCountMap);

        return [$commodityMap, $stockTakeCountMap, $totalCount, $unqualifiedCountMap];
    }
}
