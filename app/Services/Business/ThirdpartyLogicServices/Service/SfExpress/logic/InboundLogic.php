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
     * @param  SfInboundOrder  $sfInboundOrder
     *
     * @return array
     * @throws Throwable
     */
    public static function getPutAwayData(SfInboundOrder $sfInboundOrder): array
    {
        // 获取 sf sku_no => 至美通commodity_id 的映射
        $commodityMap = $sfInboundOrder->getInboundOrderProductIds();
        // 获取盘点记录
        $stockTakeIds = $sfInboundOrder->inboundOrder->stockTake->pluck('id')->all();
        $stockTakeItems = InboundOrderStocktakeItem::query()
            ->whereIn('stocktake_id', $stockTakeIds)
            ->where('warehouse_id', $sfInboundOrder->inboundOrder->warehouse_id)
            ->get(['commodity_id', 'put_item_count']);

        // commodity_id => put_item_count 汇总
        $stockTakeCountMap = $stockTakeItems
            ->groupBy('commodity_id')
            ->map(fn($items) => $items->sum('put_item_count'))
            ->toArray();

        return [$commodityMap, $stockTakeCountMap];
    }
}
