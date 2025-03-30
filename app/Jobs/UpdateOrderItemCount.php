<?php

namespace App\Jobs;

use App\OutboundOrder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class UpdateOrderItemCount implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /**
     * 订单ID
     *
     * @var int
     */
    protected $orderId;

    /**
     * 任务尝试次数
     *
     * @var int
     */
    public $tries = 3;

    /**
     * 任务可以运行的秒数
     *
     * @var int
     */
    public $timeout = 60;

    /**
     * @param int $orderId
     * @return void
     */
    public function __construct(int $orderId)
    {
        $this->orderId = $orderId;
        // 设置延迟5分钟执行
        $this->delay(now()->addMinutes(5));
    }

    /**
     * 执行任务
     *
     * @return void
     */
    public function handle()
    {
        $order = OutboundOrder::find($this->orderId);
        if (!$order) {
            return;
        }

        // 更新订单商品数量
        $order->item_count = $order->getItemCount();
        $order->save();
    }

    /**
     * 获取任务的唯一ID
     */
    public function uniqueId()
    {
        return $this->orderId;
    }

    /**
     * 任务的唯一锁过期时间（秒）
     * 设置为5分钟，确保在这段时间内不会重复执行
     *
     * @return int
     */
    public function uniqueFor()
    {
        return 300; // 5分钟
    }
}
