<?php

namespace App\Console\Commands\Sys\SfExpress\Inbound;

use App\Helper;
use App\Jobs\SfExpress\SfInboundOrderDetailPush;
use App\Models\SfExpress\SfInboundOrder;
use App\Services\Internal\Notify\Feishu;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

// @codingStandardsIgnoreStart
class InboundClosingTimeoutCheck extends Command
{
    protected $signature = 'sys:sf:check:inbound-closing-timeout';

    protected $description = '检查 SF 入库单关单超时（14天）自动关单并推送飞书通知';

    # 超时时间（天）
    protected int $timeoutDays = 14;

    /**
     * @throws Throwable
     */
    public function handle(): void
    {
        $expiredOrders = $this->getExpiredOrders();

        if ($expiredOrders->isEmpty()) {// 无需处理
            return;
        }

        $this->processExpiredOrders($expiredOrders);
        $this->sendNotification($expiredOrders);
    }

    /**
     * 获取超时的入库单
     *
     */
    protected function getExpiredOrders()
    {
        $cutoffDate = now()->subDays($this->timeoutDays)->toDateString();

        return SfInboundOrder::query()
            ->whereNull('close_date')
            ->whereNotNull('put_away_date')
            ->where('put_away_date', '<', $cutoffDate)
            ->get();
    }

    /**
     * 处理超时的入库单（推送关单Job）
     *
     * @param $expiredOrders
     *
     * @return void
     * @throws Throwable
     */
    protected function processExpiredOrders($expiredOrders): void
    {
        DB::transaction(function () use ($expiredOrders) {
            $expiredOrders->each(function (SfInboundOrder $order) {
                // 触发顺丰关单推送
                SfInboundOrderDetailPush::dispatch(
                    $order->inboundOrder,
                    SfInboundOrder::STATE_RESERVED,
                    SfInboundOrder::STATE_ON_SHELVES,
                    Helper::getCurrentRequestUUidAndUserAndRoleName()
                )->onQueue('sf-express:customer-inbound-order-detail-push');
            });
        });
    }

    /**
     * 发送飞书通知
     *
     * @param $expiredOrders
     *
     * @return void
     */
    protected function sendNotification($expiredOrders): void
    {
        $msgLines = $expiredOrders->map(fn($order) => "入库单号：{$order->inboundOrder->orderId} 超过 {$this->timeoutDays} 天未关单，系统已自动推送关单请求"
        )->implode("\n");

        Feishu::sendNotifyText($msgLines, Feishu::LEVEL_WARN, [Feishu::TAG_ASYNC]);
    }
}
// @codingStandardsIgnoreEnd
