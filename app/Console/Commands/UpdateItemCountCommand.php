<?php

namespace App\Console\Commands;

use App\OutboundOrder;
use Illuminate\Console\Command;

class UpdateItemCountCommand extends Command
{
    protected $signature = 'update:item-count';

    protected $description = '定时更新订单商品数量';

    private function infoAndLog($message)
    {
        $this->line($message);
        \App\Helper::writeLog('inventory', $message);
    }

    public function handle(): void
    {
        $this->infoAndLog('开始更新订单商品数量');
        $orders = OutboundOrder::withTrashed()->where('created_at', '>=', '2025-05-10')
            ->where('item_count', 0)
            ->cursor();
        $orders->each(function ($order) {
            $order->item_count = $order->getItemCount();
            $this->infoAndLog("订单 {$order->id} {$order->orderId} 商品数量更新为：{$order->item_count}");
            $order->save();
        });
    }
}
