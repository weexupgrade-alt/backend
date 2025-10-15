<?php

namespace App\Console\Commands\Sys\SfExpress\Inbound;

use App\Jobs\SfExpress\SfInboundOrderDetailPush;
use App\Models\SfExpress\SfInboundOrder;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class InboundClosingTimeoutCheck extends Command
{
    protected $signature = 'sys:sf:check:inbound-closing-timeout';

    protected $description = '检查 SF 入库单关单超时（14天）自动关单并推送飞书通知';

    # 超时时间（天）
    protected int $timeoutDays = 14;

    public function handle(): void
    {
        $cutoffDate = now()->subDays($this->timeoutDays)->toDateString();// 截止日期

        // 查找未关单且上架日期早于截止日期的订单，并且已经上架过一次
        $expiredOrders = SfInboundOrder::query()
            ->whereNull('close_date')
            ->whereNotNull('put_away_date')
            ->where('put_away_date', '<', $cutoffDate)
            ->get();

        if ($expiredOrders->isEmpty()) {// 无需处理
            return;
        }

        DB::transaction(function () use ($expiredOrders) {
            $expiredOrders->each(function (SfInboundOrder $order) {
                // 触发顺丰关单推送
                SfInboundOrderDetailPush::dispatch(
                    $order->inboundOrder,
                    SfInboundOrder::STATE_RESERVED,
                    SfInboundOrder::STATE_ON_SHELVES
                )->onQueue('sf-express:customer-inbound-order-detail-push')->afterCommit();
            });
        });

        // 组装飞书提醒内容
        $msgLines = $expiredOrders->map(fn($order) =>
        "入库单号：{$order->inboundOrder->orderId} 超过 {$this->timeoutDays} 天未关单，系统已自动推送关单请求")->implode("\n");

        // 发送飞书通知
        Feishu::sendNotifyText($msgLines, Feishu::LEVEL_WARN, [Feishu::TAG_ASYNC]);
    }
}
