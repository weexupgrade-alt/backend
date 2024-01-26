<?php

namespace App\Console\Commands\Ones;

use App\Helper;
use App\OutboundOrder;
use Illuminate\Console\Command;

class CalcOutboundOrderItemCountCommand extends Command
{
    protected $signature = 'calc:outbound-order-item-count';

    protected $description = '计算所有小包订单的商品数量';
    private function infoAndLog($message)
    {
        $this->line($message);
        \App\Helper::writeLog('calc_outbound_order_item_count', $message);
    }
    public function handle(): void
    {
        // 遍历小包订单表，统计商品数量
        $this->infoAndLog('开始统计小包订单商品数量');
        $count = OutboundOrder::withTrashed()->count();
        $this->infoAndLog('小包订单总数：' . $count);
        $current = 0;
        $start = microtime(true);

        \DB::table('outbound_orders')->select('id')
            ->chunkById(50000, function ($orders) use ($count, &$current) {
                $current += count($orders);
                $orderIds = $orders->pluck('id');
                $orderItems = \App\OrderItem::whereIn('orderable_id', $orderIds)
                    ->where('orderable_type', OutboundOrder::class)
                    ->selectRaw('orderable_id, sum(count) as item_count')
                    ->groupBy('orderable_id')
                    ->get();
                $orderItemCountMap = [];
                foreach ($orderItems as $item) {
                    $orderItemCountMap[$item->orderable_id] = $item->item_count; /** @phpstan-ignore-line */
                }
                // 参考： https://stackoverflow.com/questions/18797608/update-multiple-rows-in-same-query-using-postgresql 批量更新
                $sql = 'update outbound_orders as m set item_count = c.item_count from (values ';
                $values = [];
                foreach ($orderItemCountMap as $orderId => $itemCount) {
                    $values[] = "({$orderId}, {$itemCount})";
                    Helper::writeLog('calc_outbound_order_item_count_data', "{$orderId}, {$itemCount}");
                }
                $sql .= implode(',', $values);
                $sql .= ') as c(id, item_count) where c.id = m.id';
                \DB::update($sql);
                $this->infoAndLog("进度： {$current}/{$count}");
            });
        $this->infoAndLog('小包订单商品数量统计完成');
        $this->infoAndLog('耗时：' . (microtime(true) - $start));
    }
}
