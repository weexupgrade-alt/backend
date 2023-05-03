<?php

namespace App\Console\Commands\Ones;

use App\OutboundOrder;
use Illuminate\Console\Command;

class DealLockOutboundOrderErrorCommand extends Command
{
    protected $signature = 'ones:deal:lock-outbound-order-error';

    protected $description = '处理部分小包订单历史数据锁库存不对问题';

    public function handle()
    {
        $log = 'deallockoutboundordererror.log';
        $order_id = "412521202163257344";
        $order = OutboundOrder::find($order_id);
        if ($order->state != OutboundOrder::STATE_SORTED) {
            $this->error("订单状态不正确");
            return ;
        }

        // 读取订单下所有 item
        $items = $order->items;
        $need_return_to_draft = false;
        foreach ($items as $item) {
            //读取库存
            $commodity = $item->commodity;
            $total = $commodity->totalCountByWarehouse($order->warehouse_id);
            $msg = $commodity->SKU . '读取到库存为：' . $total;
            $this->line($msg);
            \App\Helper::writeLog($log, $msg);

            // 读取sort_count
            $sorting_count = $commodity->sortingCountByWarehouse($order->warehouse_id);
            if ($sorting_count > $total) {
                $msg = $commodity->SKU . '库存不足';
                $this->error($msg);
                \App\Helper::writeLog($log, $msg);
                $need_return_to_draft = true;
            }
        }

        if ($need_return_to_draft) {
            foreach ($items as $item) {
                // 扣掉 sorting_count
                $commodity = $item->commodity;
                $commodity->deduceSortingCount($item->count, $order->warehouse_id);
            }

            $msg = "订单需要回到草稿状态";
            $this->error($msg);
            \App\Helper::writeLog($log, $msg);
            $order->stock_sufficiency = null;
            $order->batch_id = null;
            $order->state = OutboundOrder::STATE_DRAFT;
            $order->save();
            $this->line("订单状态修改成功");
        }
    }
}
