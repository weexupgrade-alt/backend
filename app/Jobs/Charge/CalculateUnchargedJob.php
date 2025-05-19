<?php

namespace App\Jobs\Charge;

use App\BulkOutboundOrder;
use App\Console\Commands\Sys\CalculateUserUncharged;
use App\Helper;
use App\OutboundOrder;
use App\Warehouse;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Redis;

class CalculateUnchargedJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    private $orders;
    private $userGroup;
    private $jobId;

    /**
     * Create a new job instance.
     *
     * @param Collection $orders
     * @param array $userGroup
     * @return void
     */
    public function __construct($orders, $userGroup, $jobId)
    {
        $this->orders = $orders;
        $this->userGroup = $userGroup;
        $this->jobId = $jobId;
    }

    /**
     * Execute the job.
     */
    public function handle()
    {
        //根据配置切换到主从DB，读自动到从库，写自动到主库
        Helper::switchReadDatabase(true);
        $orders = $this->orders;
        $userGroup = $this->userGroup;
        $jobId = $this->jobId;

        // 订单都计算完成，设置REDIS值
        if ($orders->isEmpty()) {
            foreach ($userGroup as $userId => $group) {
                Redis::set(join('|', [CalculateUserUncharged::CACHE_KEY,CalculateUserUncharged::TYPE_OUTBOUND,$userId]), $group[CalculateUserUncharged::TYPE_OUTBOUND]);
                Redis::set(join('|', [CalculateUserUncharged::CACHE_KEY,CalculateUserUncharged::TYPE_OUTBOUND_CAD,$userId]), $group[CalculateUserUncharged::TYPE_OUTBOUND_CAD]);
            }
            // 解除执行锁
            Redis::del(CalculateUserUncharged::CACHE_RUNNING_LOCK);
            Helper::writeLog('calc_uncharged', "Job " . $jobId . " finished at :" . date('Y-m-d H:i:s'));
            return;
        }
        $orderId = $orders->pop();
        $order = OutboundOrder::find($orderId);
        if ($order && $order->isBulkOrder()) { // 大宗订单重新获取模型
            $order = BulkOutboundOrder::find($order->id);
        }
        if ($order && $order->currentState() == OutboundOrder::STATE_UNCHARGED) {
            $userId = $order->user_id;
            $table = $order->getPriceTable();
            if (isset($table['error'])) {
                // 计算价格有误
                $msg = "OrderId: {$order->orderId}，计算失败：{$table['error']}。Id: {$order->id}";
                Helper::writeLog('calc_uncharged', $msg);
                $error_txt = Redis::get(CalculateUserUncharged::CACHE_NOTIFY_TXT_KEY) ?? ''; /** @phpstan-ignore-line */
                $error_txt .= $msg . PHP_EOL;
                Redis::set(CalculateUserUncharged::CACHE_NOTIFY_TXT_KEY, $error_txt) ;
            } else {
                // 累加未计费
                $amount = round($table['sum'], 2);
                Helper::writeLog('calc_uncharged', "Job " . $jobId . " Left:" . $orders->count() . ", OrderId: {$order->orderId}，未扣费:{$amount}{$order->currency}");
                if (!isset($userGroup[$userId])) {
                    $userGroup[$userId] = [
                        CalculateUserUncharged::TYPE_OUTBOUND => 0,
                        CalculateUserUncharged::TYPE_OUTBOUND_CAD => 0,
                    ];
                }
                $type = $order->currency == Warehouse::CURRENCY_USD ? CalculateUserUncharged::TYPE_OUTBOUND : CalculateUserUncharged::TYPE_OUTBOUND_CAD;
                $userGroup[$userId][$type] = round($userGroup[$userId][$type] + $amount, 2);
            }
        }
        // 继续分发计算未扣费订单
        CalculateUnchargedJob::dispatch($orders, $userGroup, $jobId);
    }
}
