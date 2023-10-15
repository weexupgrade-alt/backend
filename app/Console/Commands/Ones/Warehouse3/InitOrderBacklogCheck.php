<?php

namespace App\Console\Commands\Ones\Warehouse3;

use App\Exceptions\LogicException;
use App\Helper;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\Models\WarehouseStorageTask;
use App\OrderItem;
use App\OutboundOrder;
use App\Services\Notify\Feishu;
use App\Warehouse;
use Illuminate\Console\Command;

/**
 * 校验已确认订单的锁定是否正常
 */
class InitOrderBacklogCheck extends Command
{
    protected $signature = 'ones:warehouse3:init-order-backlog-check';

    protected $description = '储位3.0上线后，初始化订单的下架方案';

    public $chunkCount = 1000;

    public function handle()
    {
        $log = 'warehouse-3-init-order-backlog-check';
        Helper::writeLog($log, '开始校验订单的下架方案');

        // 已经创建了分拣批次，但还未出库的订单，需要为其创建出库方案
        // 生产环境，大约 5k 的订单，可以一次读取
        $orders = OutboundOrder::whereIn('state', [
            OutboundOrder::STATE_SORTING,
            OutboundOrder::STATE_SORTED,
            OutboundOrder::STATE_UNCHARGED,
            OutboundOrder::STATE_CHARGING,
            OutboundOrder::STATE_WAITING_FOR_SORT
        ])->orderBy('confirm_at', 'asc')->get();

        $errCount = 0;
        foreach ($orders as $order) {
            $orderErr = false;
            Helper::writeLog($log, '开始校验订单：' . $order->id . '-' . $order->orderId);
            // 1. 如果 stock_订单为缺货，那么应当没有下架方案
            if ($order->stock_sufficiency !== true) {
                $existBacklog = WarehousesStorageCommoditiesBacklog::where('source_id', $order->id)
                    ->where('source', WarehousesStorageCommoditiesBacklog::SOURCE_ORDER)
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
                        $message = "订单： . $order->id . $order->orderId 的 sku: {$item->commodity->SKU} 应为有货，但实际上为：{$item->lock_status} ，不符合预期";
                        $orderErr = true;
                        Helper::writeLog($log, $message);
                    }

                    $backlogCount = WarehousesStorageCommoditiesBacklog::where('source_id', $order->id)
                        ->where('commodity_id', $item->commodity->id)
                        ->where('source', WarehousesStorageCommoditiesBacklog::SOURCE_ORDER)
                        ->sum('count');
                    if ($backlogCount != $item->count) {
                        $message = "订单： . $order->id . $order->orderId 的 sku: {$item->commodity->SKU} 应下架数量为：{$item->count}，但实际锁定数量为：{$backlogCount} ，不符合预期";
                        $orderErr = true;
                        Helper::writeLog($log, $message);
                    }
                }
            }
            $errCount += $orderErr ? 1 : 0;
        }
        $this->line("发现 $errCount 个订单不符合预期，请查看");
    }
}
