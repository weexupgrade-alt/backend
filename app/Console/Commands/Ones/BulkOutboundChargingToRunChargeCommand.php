<?php

namespace App\Console\Commands\Ones;

use App\BulkOutboundOrder;
use App\Exceptions\LogicException;
use App\Helper;
use Illuminate\Console\Command;

class BulkOutboundChargingToRunChargeCommand extends Command
{
    protected $signature = 'one:bulk-outBound:charging-to-run-charge {--order_ids=}';

    protected $description = '针对扣费超时，对大宗订单从等待发货或扣费中进行重新扣费';

    private string $log = "charging_to_run_charge";

    public function handle(): void
    {
        //order_ids通过参数order_ids传入订单号，多个以逗号分隔开
        //$orderIds = ["B829382312180001"];
        $orderIds = $this->option('order_ids');
        if ($orderIds) {
            /** @psalm-suppress InvalidScalarArgument */
            $orderIds = explode(",", $orderIds);
        }
        foreach ($orderIds as $orderId) {
            $order = BulkOutboundOrder::query()->where("orderId", $orderId)->first();
            if (!is_null($order)) {
                $this->revertToRunCharge($order);
            }
        }
    }

    private function revertToRunCharge(BulkOutboundOrder $order)
    {
        Helper::writeLog($this->log, '开始处理订单：' . $order->orderId);
        \DB::transaction(function () use ($order) {
            if ($order->state == BulkOutboundOrder::STATE_WAITING_FOR_SHIP) {
                // 扣费中状态
                Helper::writeLog($this->log, '开始从等待发货到扣费中：' . $order->orderId);
                $order->runEvent('run_charge');
                Helper::writeLog($this->log, '完成从等待发货到扣费中：' . $order->orderId);
                $order->refresh();
            }

            if ($order->state != BulkOutboundOrder::STATE_CHARGING) {
                Helper::writeLog($this->log, '订单非扣费中，无法处理：' . $order->orderId);
                throw new LogicException('订单非扣费中，无法处理：' . $order->orderId);
            }
            Helper::writeLog($this->log, '订单：' . $order->orderId . "，状态：" . $order->state);
            $order->runCharge();
            Helper::writeLog($this->log, '处理订单完成：' . $order->orderId);
        });
    }
}
