<?php

namespace App\Console\Commands;

use App\OutboundOrder;
use Illuminate\Console\Command;

// @codingStandardsIgnoreStart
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

        $oneMonthAgo = now()->subMonth()->toDateString();
        $orders = OutboundOrder::withTrashed()
            ->where('created_at', '>=', $oneMonthAgo)
            ->where('item_count', 0)
            ->whereNotIn('state', [
                OutboundOrder::STATE_DRAFT, // 因为草稿状态的订单，用户还可能继续更新商品， 此时统计是不准的
                OutboundOrder::STATE_FINISHED, // 完成的订单 不需要考虑更新商品数量了
            ])
            ->cursor();

        $orders->each(function ($order) {
            try {
                $order->item_count = $order->getItemCount();
                $this->infoAndLog("订单 {$order->id} {$order->orderId} 商品数量更新为：{$order->item_count}");
                $order->save();
            } catch (\LogicException $e) {
                $this->infoAndLog("订单 {$order->id} {$order->orderId} 更新失败：{$e->getMessage()}");
            } catch (\Throwable $e) {
                $this->infoAndLog("订单 {$order->id} {$order->orderId} 更新异常：{$e->getMessage()}");
            }
        });
    }
}
// @codingStandardsIgnoreEnd
