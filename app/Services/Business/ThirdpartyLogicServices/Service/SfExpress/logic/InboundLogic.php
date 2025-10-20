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

    /**
     * @param $skuRemainMap  // SKU 可分配数量(实际上架数量)
     * @param $commodityId   // 商品 ID
     * @param $item          // 顺丰箱子信息
     *
     * @return int
     * 获取 SKU 上架分配箱子策略
     * 1. 优先分配 SKU 剩余数量
     * 2. 剩余数量不够时，
     */
    public static function boxStrategy(&$skuRemainMap, $commodityId, $item): int
    {
        if ($commodityId && !empty($skuRemainMap[$commodityId])) {
            $remain = $skuRemainMap[$commodityId]; // 当前 SKU 剩余可分配上架数
            $boxQty = (int)$item['qty']; // 当前订单行需要的 sku 的数量

            if ($remain >= $boxQty) { // 剩余数量足够
                $quantity = $boxQty;
                $skuRemainMap[$commodityId] -= $boxQty; // 扣除分配的数量
            } elseif ($remain > 0) { // 剩余数量不够订单行需要的数量 就直接全部给这个订单行
                $quantity = $remain;
                $skuRemainMap[$commodityId] = 0;
            } else { // 已经分完
                $quantity = 0;
            }
        } else {
            $quantity = 0;
        }

        return $quantity;
    }
}
