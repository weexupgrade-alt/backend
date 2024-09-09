<?php

namespace App\Services\Temu\Logic;

use App\BulkOutboundOrder;
use App\Commodity;
use App\CommodityWarehouse;
use App\InventoryLog;
use App\Models\Temu\TemuQueryBatchOrderList;
use App\Models\Temu\TemuQueryBulkBatchOrderList;
use App\OutboundOrder;
use App\Services\Temu\Tools\TemuTools;
use App\WarehouseInventoryLog;
use Illuminate\Support\Collection;

class InventoryLogic
{
    // + 操作
    // 100: 入库上架
    // 110: 退货上架
    // 120: 盘盈
    // 180: 残转正
    // 190: 其它库存增加
    // 201: temu 平台取消库存减增加

    // - 操作
    // 130: 平台出库
    // 140: 非平台出库
    // 150: 盘亏
    // 160: 退供出库
    // 170: 正转残
    // 200: 其它库存减少

    public const OPT_TYPE = [
        InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY => 100,                            //  小包头程上架 +
        inventoryLog::CHANGE_METHOD_BULK_WARE_HOUSE_ENTRY => 100,                       //  大宗头程上架 +
        InventoryLog::CHANGE_METHOD_RETURN_ORDER => 110,                                //  小包退件上架 +
        InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY => 110,                           //  大宗退仓入库 +
        InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER => 130,                              //  小包出库 -   140       根据temu的订单号判读是 130 还是 140
        InventoryLog::CHANGE_METHOD_BULK_OUTBOUND_ORDER => 130,                         //  大宗出库 -   140       根据temu的订单号判读是 130 还是 140
        InventoryLog::CHANGE_METHOD_RETURN_PLAN_ERROR => 190,                           //  大宗异常货物入库 + 190
        InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY => ['+' => 190, '-' => 200],     //  零星上架 + -
        InventoryLog::CHANGE_METHOD_COMMODITY_DISCARD => 200,                           //  一件代发弃置 -
        InventoryLog::CHANGE_METHOD_BULK_COMMODITY_DISCARD => 200,                      //  大宗弃置 -
        //InventoryLog::CHANGE_METHOD_RETURN_CLAIM => 190,                              //  小包退件认领 +          这个操作数据库里没有
        //InventoryLog::CHANGE_METHOD_INVENTORY_CHECK => ['+' => 120, '-' => 150],      //  盘点 + -               这个操作数据库里没有
        //InventoryLog::CHANGE_METHOD_RETURN_PLAN_DELETE => 200,                        //  退仓计划删除 -          最早这个是用来把一些退仓上架的时候清点错的计划删除的一个操作 后来衍生出来的用法就是直接来清除大宗库存.现在有了零星上下架 使用频率降低了很多 但是仍有一些特殊情况的时候会用这个功能 因为这个功能是直接在储位层面进行操作 可以直接删除储位/箱子
        //InventoryLog::CHANGE_METHOD_TO_COMMON_COMMODITY => ['+' => 190, '-' => 200],  //  大宗转小 + -            对temu用户来说在temu那边的总数不变
        //InventoryLog::CHANGE_METHOD_TO_BULK_COMMODITY => ['+' => 190, '-' => 200],    //  小包转大宗 + -          对temu用户来说在temu那边的总数不变
        //InventoryLog::MIGRATION, // 数据库老数据，可考虑去掉
        //InventoryLog::MIGRATE, // 数据库老数据，可考虑去掉
    ];


    /**
     * 转换temu需要的数据格式
     * @psalm-suppress InvalidArgument
     * @param Collection $inStock
     * @param array $wareHousesMap
     * @param Collection $onOrder
     * @return array
     */
    public static function getInventoryInfo(Collection $inStock, array $wareHousesMap, Collection $onOrder): array
    {
        // 数据流式操作不可以有查库操作，提高代码可读性
        return $inStock
            ->flatMap(function (Commodity $item) use ($wareHousesMap, $onOrder) {
                return $item->warehouses /** @phpstan-ignore-line */
                ->map(function (CommodityWarehouse $subItem) use ($item, $wareHousesMap, $onOrder) {
                    // 一个用户可能存在多个在途单 -> 同一个库 同一个商品 做累加 计算在途商品
                    $onOrderQty = $onOrder->where('warehouse_id', $subItem->warehouse_id)->pluck('items')->collapse()->where('commodity_id', $subItem->commodity_id)->sum('count');
                    return [
                        'cwSkuCode' => $item->SKU,
                        'cwWarehouseCode' => $wareHousesMap[$subItem->warehouse_id]['code'],  // 仓库名和仓库code 保持一致
                        'cwWarehouseName' => $wareHousesMap[$subItem->warehouse_id]['code'],
                        'cwWarehouseRegionCode' => $wareHousesMap[$subItem->warehouse_id]['country'],
                        'inStockQty' => $subItem->total_mounted_count,
                        'onOrderQty' => $onOrderQty,
                        'usableQty' => $subItem->total_mounted_count - $subItem->sorting_count,  // 可用库存等于 总数 - 锁定
                    ];
                });
            })
            ->groupBy('cwSkuCode')                                                        //   先按照 sku 做分组  一个sku可能对应大宗和小包两个不同的商品
            ->map(function (Collection $item) {
                return $item
                    ->groupBy('cwWarehouseCode')                                          //   再按照 仓库做分组
                    ->map(function (Collection $item) {
                        return $item->reduce(function ($carry, $item) {
                            //   累加 同一个仓库 && 同一个sku(可能包含大宗小包) 的商品
                            if (!$carry) {
                                return $item;
                            }
                            $carry['inStockQty'] += $item['inStockQty'];
                            $carry['onOrderQty'] += $item['onOrderQty'];
                            $carry['usableQty'] += $item['usableQty'];
                            return $carry;
                        });
                    })
                    ->values();
            })
            ->toArray();
    }


    /**
     * @desc 获取批次号和操作类型
     * @param WarehouseInventoryLog $warehouseInventoryLog
     * @param int $changeQty
     * @return array
     */
    public static function getBatchOrderInfo(WarehouseInventoryLog $warehouseInventoryLog, int $changeQty): array
    {
        $changeMethod = $warehouseInventoryLog->change_method;
        // 处理出库单号
        $batchOrderNo = '';
        if (in_array($changeMethod, [InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER, InventoryLog::CHANGE_METHOD_BULK_OUTBOUND_ORDER])) {
            $orderId = $changeMethod == InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER
                ? OutboundOrder::where('orderId', TemuTools::convertOrderNumber($warehouseInventoryLog->remark))->value('id')
                : BulkOutboundOrder::where('orderId', TemuTools::convertOrderNumber($warehouseInventoryLog->remark))->value('id');
            // TODO 这里找第一条后面的退单会不会对这里有影响需要确认下
            $batchOrderNo = $changeMethod == InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER
                ? TemuQueryBatchOrderList::where('outbound_order_id', $orderId)->first()?->batch_order_no
                : TemuQueryBulkBatchOrderList::where('bulk_outbound_order_id', $orderId)->first()?->batch_order_no;
            $batchOrderNo = empty($batchOrderNo) ? '' : $batchOrderNo;
        }
        // 零星上架 零星下架 有加减操作
        if (in_array($changeMethod, [InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY])) {
            $optType = $changeQty > 0 ? self::OPT_TYPE[$changeMethod]['+'] : self::OPT_TYPE[$changeMethod]['-'];
        } elseif (
            in_array(
                $changeMethod,
                [InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER, InventoryLog::CHANGE_METHOD_BULK_OUTBOUND_ORDER]
            )
        ) {
            $optType = $batchOrderNo ? 130 : 140;
        } else {
            // 确定的操作类型直接取映射值
            $optType = self::OPT_TYPE[$changeMethod];
        }
        return [$batchOrderNo, $optType];
    }
}
