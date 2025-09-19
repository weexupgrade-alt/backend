<?php

namespace App\Services\Business\ThirdpartyLogicServices\Service\SfExpress\logic;

use App\InventoryLog;
use App\Models\SfExpress\SfCustomerLabelOrder;
use App\OutboundOrder;
use App\Services\Business\ThirdpartyLogicServices\Service\Temu\Tools\TemuTools;
use App\WarehouseInventoryLog;

class SfInventoryLogic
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

    // TODO 这里的变动类型待定需要和顺丰确认
    public const OPT_TYPE = [
        InventoryLog::CHANGE_METHOD_WARE_HOUSE_ENTRY       => 100,                       // 小包头程上架 +
        InventoryLog::CHANGE_METHOD_BULK_WARE_HOUSE_ENTRY  => 100,                       // 大宗头程上架 +
        InventoryLog::CHANGE_METHOD_RETURN_ORDER           => 110,                       // 小包退件上架 +
        InventoryLog::CHANGE_METHOD_RETURN_PLAN_ENTRY      => 110,                       // 大宗退仓入库 +
        InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER         => 130,                       // 小包出库 - 140 根据temu的订单号判读是130还是140
        InventoryLog::CHANGE_METHOD_BULK_OUTBOUND_ORDER    => 130,                       // 大宗出库 - 140 根据temu的订单号判读是130还是140
        InventoryLog::CHANGE_METHOD_RETURN_PLAN_ERROR      => 190,                       // 大宗异常货物入库 +190
        InventoryLog::CHANGE_METHOD_SCATTERED_PUT_AWAY     => ['+' => 190, '-' => 200],  // 零星上架 + -
        InventoryLog::CHANGE_METHOD_COMMODITY_DISCARD      => 200,                       // 一件代发弃置 -
        InventoryLog::CHANGE_METHOD_BULK_COMMODITY_DISCARD => 200,                       // 大宗弃置 -
        // InventoryLog::CHANGE_METHOD_RETURN_CLAIM         => 190,                      // 小包退件认领 +（数据库里没有）
        // InventoryLog::CHANGE_METHOD_INVENTORY_CHECK      => ['+' => 120, '-' => 150], // 盘点 + -（数据库里没有）
        // InventoryLog::CHANGE_METHOD_RETURN_PLAN_DELETE   => 200,                      // 退仓计划删除 -（特殊情况直接删除储位/箱子）
        // InventoryLog::CHANGE_METHOD_TO_COMMON_COMMODITY  => ['+' => 190, '-' => 200], // 大宗转小 + -（temu总数不变）
        // InventoryLog::CHANGE_METHOD_TO_BULK_COMMODITY    => ['+' => 190, '-' => 200], // 小包转大宗 + -（temu总数不变）
        // InventoryLog::MIGRATION, // 数据库老数据，可考虑去掉
        // InventoryLog::MIGRATE,   // 数据库老数据，可考虑去掉
    ];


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
        // if (in_array($changeMethod, [InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER, InventoryLog::CHANGE_METHOD_BULK_OUTBOUND_ORDER])) {
        //     $orderId = OutboundOrder::where('orderId', TemuTools::convertOrderNumber($warehouseInventoryLog->remark))->value('id');
        //     // TODO 这里找第一条后面的退单会不会对这里有影响需要确认下
        //     $batchOrderNo = $changeMethod == InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER
        //         ? TemuQueryBatchOrderList::where('outbound_order_id', $orderId)->first()?->batch_order_no
        //         : TemuQueryCustomerLabelBatchOrderList::where('bulk_outbound_order_id', $orderId)->first()?->batch_order_no;
        //     $batchOrderNo = empty($batchOrderNo) ? '' : $batchOrderNo;
        // }

        if (in_array($changeMethod, [InventoryLog::CHANGE_METHOD_OUTBOUND_ORDER, InventoryLog::CHANGE_METHOD_BULK_OUTBOUND_ORDER])) {
            $outboundOrder = OutboundOrder::where('orderId', TemuTools::convertOrderNumber($warehouseInventoryLog->remark))->first();
            $sfCustomerLabelOrder = SfCustomerLabelOrder::where('outbound_order_id', $outboundOrder->id)->first();
            $erpOrderNo = $sfCustomerLabelOrder ? $sfCustomerLabelOrder->erp_order : '';
            $wmsOrderNo = $outboundOrder ? $outboundOrder->orderId : '';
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
