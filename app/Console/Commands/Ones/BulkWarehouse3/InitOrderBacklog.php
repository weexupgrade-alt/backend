<?php

namespace App\Console\Commands\Ones\BulkWarehouse3;

use App\BulkOutboundOrder;
use App\BulkWarehouseStorage;
use App\Helper;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\OutboundOrder;
use App\Services\DataType\Scopes\DataTypeScope;
use Illuminate\Console\Command;

class InitOrderBacklog extends Command
{
    protected $signature = 'ones:warehouse3:init-order-backlog';

    protected $description = '大宗储位3.0上线后，初始化订单的下架方案';

    public $chunkCount = 1000;

    public function handle()
    {
        $log = 'warehouse-3-init-order-backlog';
        Helper::writeLog($log, '开始初始化订单的下架方案');

        // 已经确认了的，但还未出库的订单，需要为其创建出库方案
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

        $this->line("总订单数量" . $orders->count());
        $invalidCount = 0;

        foreach ($orders as $order) {
            $message = '开始处理订单：' . $order->id . '-' . $order->orderId;
            $this->line($message);
            Helper::writeLog($log, $message);
            try {
                \DB::transaction(function () use (&$invalidCount, $log, $order) {
                    if ($order->stock_sufficiency !== true) {
                        Helper::writeLog($log, '订单：' . $order->id . '-' . $order->orderId . '需要先确认库存是否充足，跳过');
                        $order->tryLockStockSufficiency();
                    }
                    if ($order->refresh()->stock_sufficiency !== true) {
                        Helper::writeLog($log, '订单：' . $order->id . '-' . $order->orderId . '库存不足，跳过');
                        return;
                    }
                    if (!$this->valid($order)) {
                        $invalidCount++;
                        return;
                    }
                    foreach ($order->items as $item) {
                        // 如果已有方案，跳过
                        $exists = WarehousesStorageCommoditiesBacklog::where('source_id', $order->id)
                            ->where('commodity_id', $item->commodity->id)
                            ->where('source', WarehousesStorageCommoditiesBacklog::SOURCE_BULK_NON_TRANSPORT_ORDER)
                            ->exists();
                        if ($exists) {
                            Helper::writeLog($log, '订单：' . $order->id . '-' . $order->orderId . '-' . $item->commodity->id . '已经存在下架方案，跳过');
                            continue;
                        }
                        $order->tryLockItems();
                        break;
                    }
                });
            } catch (\Exception $e) {
                Helper::writeLog($log, '订单：' . $order->id . '-' . $order->orderId . '；处理失败：' . $e->getMessage());
                Helper::writeLog('warehouse-3-init-order-backlog-fail', "{$order->id},{$order->orderId}");
            }
        }
        $this->line("有问题的订单数量" . $invalidCount);
        $this->line("应当进入锁定的订单数量" . ($orders->count() - $invalidCount));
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
