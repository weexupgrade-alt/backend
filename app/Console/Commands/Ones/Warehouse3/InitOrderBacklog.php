<?php

namespace App\Console\Commands\Ones\Warehouse3;

use App\Exceptions\LogicException;
use App\Helper;
use App\Models\WarehousesStorageCommoditiesBacklog;
use App\OrderItem;
use App\OutboundOrder;
use App\Warehouse;
use App\WarehousesStorage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

/**
 * note: 此脚本一定要放在最后跑，需要初始化好 储位/批次/发货区域 数据后
 */
class InitOrderBacklog extends Command
{
    protected $signature = 'ones:warehouse3:init-order-backlog';

    protected $description = '储位3.0上线后，初始化订单的下架方案';

    public $chunkCount = 1000;

    public function handle()
    {
        $log = 'warehouse-3-init-order-backlog';
        Helper::writeLog($log, '开始初始化订单的下架方案');

        // 已经确认了的，但还未出库的订单，需要为其创建出库方案
        // 生产环境，大约 5k 的订单，可以一次读取
        $orders = OutboundOrder::whereIn('state', [
            OutboundOrder::STATE_SORTING,
            OutboundOrder::STATE_SORTED,
            OutboundOrder::STATE_UNCHARGED,
            OutboundOrder::STATE_CHARGING,
            OutboundOrder::STATE_WAITING_FOR_SORT
        ])->orderBy('confirm_at', 'asc')->get();

        $this->line("总订单数量" . $orders->count());
        $invalidCount = 0;

        foreach ($orders as $order) {
            $message = '开始处理订单：' . $order->id . '-' . $order->orderId;
            $this->line($message);
            Helper::writeLog($log, $message);
            try {
                \DB::transaction(function () use (&$invalidCount, $log, $order) {
                    if (!$this->valid($order)) {
                        $invalidCount++;
                        return ;
                    }
                    foreach ($order->items as $item) {
                        // 如果已有方案，跳过
                        $exists = WarehousesStorageCommoditiesBacklog::where('source_id', $order->id)
                            ->where('commodity_id', $item->commodity->id)
                            ->where('source', WarehousesStorageCommoditiesBacklog::SOURCE_ORDER)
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
                $container = WarehousesStorage::where([
                    'warehouse_id' => $order->warehouse_id,
                    'commodity_id' => $item->commodity->id,
                ])->first();
                if (empty($container)) {
                    $str = "订单：{$order->id},{$order->orderId}，标记为有货，但商品：{$item->commodity->id}, {$item->commodity->barCode}，并没有库存";
                    Helper::writeLog($logException, $str);
                    return false;
                }

                // 如果库存不足，如果有货，但库存不足，也是异常
                if ($container->getTotalMountedCountAttribute() < $item->count) {
                    $str = "订单：{$order->id},{$order->orderId}，标记为有货，但商品：{$item->commodity->id}, {$item->commodity->barCode}，库存不足，需要 {$item->count}，实际 {$container->getTotalMountedCountAttribute()}";
                    Helper::writeLog($logException, $str);
                    return false;
                }

                // 如果状态为 已分拣，但 sorting_count 小于 count，也属于异常情况
                $sortingCount = $item->commodity->sortingCountByWarehouse($order->warehouse_id);
                if ($order->state == OutboundOrder::STATE_SORTED && $sortingCount < $item->count) {
                    $str = "订单：{$order->id},{$order->orderId}，标记为已分拣，但商品：{$item->commodity->id}, {$item->commodity->barCode}，分拣数量(sorting_count)不足，需要 {$item->count}，实际sorting_count: {$sortingCount}";
                    Helper::writeLog($logException, $str);
                    return false;
                }
            }
        }
        return true;
    }
}
