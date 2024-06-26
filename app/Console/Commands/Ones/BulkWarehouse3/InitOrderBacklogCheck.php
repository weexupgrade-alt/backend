<?php

namespace App\Console\Commands\Ones\BulkWarehouse3;

use App\BulkOutboundOrder;
use App\BulkWarehouseStorage;
use App\Helper;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\OrderItem;
use App\Services\DataType\Scopes\DataTypeScope;
use Illuminate\Console\Command;

/**
 * 校验已确认订单的锁定是否正常
 */
class InitOrderBacklogCheck extends Command
{
    protected $signature = 'ones:warehouse3:init-order-backlog-check';

    protected $description = '大宗储位3.0上线后，初始化订单的下架方案检查';

    public $chunkCount = 1000;

    public function handle()
    {
        $log = 'warehouse-3-init-order-backlog-check';
        Helper::writeLog($log, '开始校验订单的下架方案');

        // 已经创建了分拣批次，但还未出库的订单，需要为其创建出库方案
        // 生产环境，大约 5k 的订单，可以一次读取
        $orders = BulkOutboundOrder::whereIn('state', [
            BulkOutboundOrder::STATE_SORTING,
            BulkOutboundOrder::STATE_SORTED,
            BulkOutboundOrder::STATE_UNCHARGED,
            BulkOutboundOrder::STATE_CHARGING,
            BulkOutboundOrder::STATE_ACCOUNTING_INVENTORY,
            BulkOutboundOrder::STATE_CONFIRMING,
            BulkOutboundOrder::STATE_WAITING_FOR_SORT,
            BulkOutboundOrder::STATE_WAITING_FOR_SHIP,
            BulkOutboundOrder::STATE_WAITING_FOR_CONFIRM_SUB_BOX,
            BulkOutboundOrder::STATE_WAITING_FOR_TRACKING,
            BulkOutboundOrder::STATE_WAITING_FOR_PACKING_SLIP,
            BulkOutboundOrder::STATE_WAITING_FOR_PACKING_SLIP,
        ])->where('is_transport', false) // 只有非转运订单需要
        ->orderBy('confirm_at', 'asc')->get();

        $errCount = 0;
        foreach ($orders as $order) {
            if ($order->user_id == 80000) {
                // 测试账号，可能有脏数据，跳过
                continue;
            }
            // 异常订单，跳过
            if (!$this->valid($order)) {
                continue;
            }
            $orderErr = false;
            Helper::writeLog($log, '开始校验订单：' . $order->id . '-' . $order->orderId);
            // 1. 如果 stock_订单为缺货，那么应当没有下架方案
            if ($order->stock_sufficiency !== true) {
                $existBacklog = WarehousesStorageCommoditiesBacklog::where('source_id', $order->id)
                    ->where('source', WarehousesStorageCommoditiesBacklog::SOURCE_BULK_NON_TRANSPORT_ORDER)
                    ->exists();
                if ($existBacklog) {
                    $message = '订单：' . $order->id . '-' . $order->orderId . '为缺货，已经存在下架方案，不符合预期';
                    $orderErr = true;
                    Helper::writeLog($log, $message);
                    continue;
                }
            } else {
                // 2. 如果订单为有货，那么应当：2.1 每个 item 标记为 有货， 2.2 每个 item 的下架方案都应当存在
                foreach ($order->items as $item) {
                    if ($item->lock_status !== OrderItem::SKU_SUFFINCIENCY) {
                        $message = "订单： . $order->id . $order->orderId 的 sku: {$item->commodity->SKU} {{$item->commodity->id}} 应为有货，但实际上为：{$item->lock_status} ，不符合预期";
                        $orderErr = true;
                        Helper::writeLog($log, $message);
                    }
                    $backlogCount = WarehousesStorageCommoditiesBacklog::where('source_id', $order->id)
                        ->where('commodity_id', $item->commodity->id)
                        ->where('source', WarehousesStorageCommoditiesBacklog::SOURCE_BULK_NON_TRANSPORT_ORDER)
                        ->sum('count');
                    if ($backlogCount != $item->count) {
                        $message = "订单： . $order->id . $order->orderId 的 sku: {$item->commodity->SKU} {$item->commodity->id} 应下架数量为：{$item->count}，但实际锁定数量为：{$backlogCount} ，不符合预期";
                        $orderErr = true;
                        Helper::writeLog($log, $message);
                    }
                }
            }
            $errCount += $orderErr ? 1 : 0;
        }
        $this->line("发现 $errCount 个订单不符合预期，请查看");
    }


    public function valid($order)
    {
        $logException = "warehouse-3-init-order-backlog-exception";
        if ($order->stock_sufficiency === true) {
            foreach ($order->items as $item) {
                $container = BulkWarehouseStorage::where([
                    'warehouse_id' => $order->warehouse_id,
                    'commodity_id' => $item->commodity->id,
                    'is_transport' => false,
                ])->withoutGlobalScope(DataTypeScope::class)
                    ->get();
                if ($container->isEmpty()) {
                    $str = "订单：{$order->id},{$order->orderId}，标记为有货，但商品：{$item->commodity->id}, {$item->commodity->barCode}，并没有库存";
                    Helper::writeLog($logException, $str);
                    return false;
                }

                // 如果有货，但库存不足，也是异常
                $totalNonTrasnport = $item->commodity->warehouseNotTransportMountedCountRealTime($order->warehouse_id);
                if ($totalNonTrasnport < $item->count) {
                    $str = "订单：{$order->id},{$order->orderId}，标记为有货，但商品：{$item->commodity->id}, {$item->commodity->barCode}，库存不足，需要 {$item->count}，实际 {$totalNonTrasnport}";
                    Helper::writeLog($logException, $str);
                    return false;
                }

                // 如果商品的 sorting_count 小于 订单的count，也属于异常情况
                $sortingCount = $item->commodity->sortingCountByWarehouse($order->warehouse_id);
                if ($sortingCount < $item->count) {
                    $str = "订单：{$order->id},{$order->orderId}，标记为已分拣，但商品：{$item->commodity->id}, {$item->commodity->barCode}，分拣数量(sorting_count)不足，需要 {$item->count}，实际sorting_count: {$sortingCount}";
                    Helper::writeLog($logException, $str);
                    return false;
                }
            }
        }
        return true;
    }
}
