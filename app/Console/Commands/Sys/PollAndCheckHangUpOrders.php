<?php

namespace App\Console\Commands\Sys;

use App\BulkOutboundOrder;
use App\OutboundOrder;
use App\Services\Internal\Notify\Feishu;
use Carbon\Carbon;
use Illuminate\Console\Command;
use InvalidArgumentException;
use Illuminate\Contracts\Container\BindingResolutionException;

class PollAndCheckHangUpOrders extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sys:poll-and-check-hang-up-orders';


    /**
     * The console command description.
     *
     * @var string
     */
    // @codingStandardsIgnoreLine
    protected $description = '定时轮询，检查订单状态是否为进行中的状态';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }

    /**
     * 定时轮询，检查订单状态是否卡在中间
     * @return void
     * @throws InvalidArgumentException
     * @throws BindingResolutionException
     */
    public function handle()
    {
        $orders = OutboundOrder::query()
            ->whereIn('state', [
                OutboundOrder::STATE_CONFIRMING,
                OutboundOrder::STATE_CHARGING,
            ])
            ->where('updated_at', '<=', Carbon::now()->subMinutes(30))
            ->orderBy('updated_at', 'asc')
            ->limit(100)
            ->cursor();

        foreach ($orders as $order) {
            /** @var OutboundOrder $order */
            if ($order->isBulkOrder()) {
                $order = BulkOutboundOrder::find($order->id);
            }

            $event = '';
            // @codingStandardsIgnoreStart
            switch ($order->state) {
                case OutboundOrder::STATE_CONFIRMING:
                    $event = '确认';
                    break;

                case OutboundOrder::STATE_CHARGING:
                    $event = '扣费';
                    break;
            }

            $msg = '出库单 [' . $order->orderId . '] 超过 30 分钟仍未完成“' . $event . '”，可能存在异常，请检查。';
            // @codingStandardsIgnoreEnd

            Feishu::sendNotifyText($msg, Feishu::LEVEL_WARN);
        }
    }
}
