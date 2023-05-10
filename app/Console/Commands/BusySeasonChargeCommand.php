<?php

namespace App\Console\Commands;

use App\BulkOutboundOrder;
use App\OutboundOrder;
use App\ReturnOrder;
use App\Services\UserPanel\UserPanelService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;

class BusySeasonChargeCommand extends Command
{
    protected $signature = 'busyseason:charge';

    protected $description = '旺季附加费补扣';

    /**
     * 补扣
     */
    public function charge($order, $amount)
    {
        $user = $order->user;

        $mode = UserPanelService::CHARGE_MODE_MUTI;

        $invoices = [[
            "name" => "CHARGING_MANUAL",
            "plan_amount" => $amount,
            "charged_at" => Carbon::now("UTC"),
            "identifier_type" => $order::class,
            "identifier" => $order->id,
            "mode" => $mode,
        ]];

        $orderId = $order->orderId;
        $remark = "{$orderId}订单，补扣旺季附加费:{$amount}";

        $this->line($remark);
        \App\Helper::writeLog('busycharge_charge_log', "为订单{$orderId}，补扣旺季附加费：{$amount}");

        // 注意：先运行脚本，观察日志，确认无误后，再取消注释下面的代码，重新运行，执行扣费
        //        try {
        //            $user->deduceBalance($order->warehouse_id, $mode, $invoices, $amount, $remark, $orderId, null, null, true);
        //        }catch (\Exception $e){
        //            \App\Helper::writeLog('busycharge_charge_fail', $orderId. ",". $amount ."," . $e->getMessage());
        //            return;
        //        }
        //        \App\Helper::writeLog('busycharge_charge_success', $orderId ."," . $amount);
    }

    private function infoAndLog($message)
    {
        $this->line($message);
        \App\Helper::writeLog('2023-busy-charge', $message);
    }

    /**
     * @return void
     * 2023 大宗订单补扣
     */
    private function bulk2023()
    {

        // 读取所有创建时间在 2023-01-18 后的批量中转大宗订单
        $bulk_orders = BulkOutboundOrder::where('bulk_outbound_orders.created_at', '>=', '2023-01-18')
            ->where('bulk_outbound_orders.created_at', '<=', '2023-02-18 19:30:00')
            ->where('bulk_outbound_orders.type', BulkOutboundOrder::TYPE_TRANSFER)
            ->where('bulk_outbound_orders.state', BulkOutboundOrder::STATE_FINISHED)
            ->get();
        foreach ($bulk_orders as $bulk_order) {
            $message = "开始处理批量中转大宗订单：{$bulk_order->orderId} , 创建时间：{$bulk_order->created_at}";

            $this->infoAndLog($message);

            $manager = $bulk_order->getChargeManager();
            $busySeasonCharge = $manager->getBusySeasonCharge();
            if (!$busySeasonCharge) {
                continue;
            }
            $json_detail = json_encode($busySeasonCharge->toArray());
            $this->infoAndLog("批量中转订单 {$bulk_order->orderId} 的旺季附加费为：{$busySeasonCharge->price()}, 明细：{$json_detail}");
            if ($busySeasonCharge->base() > 0) {
                $this->charge($bulk_order, $busySeasonCharge->price());
            }
        }
    }

    public function outbound2023()
    {
        // 2, 读取所有创建时间在 2023-01-18 后的小包订单；
        $orders = OutboundOrder::where('outbound_orders.created_at', '>=', '2023-01-18')
            ->where('outbound_orders.created_at', '<=', '2023-02-18 19:30:00')
            ->where('outbound_orders.state', OutboundOrder::STATE_FINISHED)
            ->get();
        foreach ($orders as $order) {
            $this->infoAndLog("开始处理小包订单：{$order->orderId}, 创建时间：{$order->created_at}");
            $chargeManager = $order->getChargeManager();
            $busySeasonCharge = $chargeManager->getBusySeasonCharge();
            if (!$busySeasonCharge) {
                continue;
            }
            $json_detail = json_encode($busySeasonCharge->toArray());
            $this->infoAndLog("小包订单 {$order->orderId} 的旺季附加费为：{$busySeasonCharge->price()}, 明细：{$json_detail}");
            if ($busySeasonCharge->base() > 0) {
                $this->charge($order, $busySeasonCharge->price());
            }
        }
    }

    private function return2023()
    {
        // 3, 读取所有创建时间在 2023-01-18 后的退件订单
        $returnOrders = ReturnOrder::where('return_orders.created_at', '>=', '2023-01-18')
            ->where('return_orders.created_at', '<=', '2023-02-18 19:30:00')
            ->where('return_orders.state', ReturnOrder::STATE_FINISHED)
            ->get();
        foreach ($returnOrders as $returnOrder) {
            $this->infoAndLog("开始处理退件订单：{$returnOrder->orderId}, 创建时间：{$returnOrder->created_at}");
            $chargeManager = $returnOrder->getChargeManager();
            $busySeasonCharge = $chargeManager->getBusySeasonCharge();
            if (!$busySeasonCharge) {
                continue;
            }
            $json_detail = json_encode($busySeasonCharge->toArray());
            $this->infoAndLog("退件订单 {$returnOrder->orderId} 的旺季附加费为：{$busySeasonCharge->price()}, 明细：{$json_detail}");
            if ($busySeasonCharge->base() > 0) {
                $this->charge($returnOrder, $busySeasonCharge->price());
            }
        }
    }

    private function bulk2022()
    {
        // 4，按2022年的补扣标准补扣，大宗订单，fedex: 2023-01-10 之后的订单，ups: 2022-12-31 之后的订单
        $bulk_orders = BulkOutboundOrder::whereBetween('bulk_outbound_orders.created_at', [
            '2022-12-31 00:00:00', '2023-01-17 23:59:59'
        ])
            ->where('bulk_outbound_orders.type', BulkOutboundOrder::TYPE_TRANSFER)
            ->where('bulk_outbound_orders.state', BulkOutboundOrder::STATE_FINISHED)
            ->whereHas('deliveries', function ($query) {
                $query->whereRaw("((bulk_outbound_order_deliveries.shipping_channel_key = 'fedex' AND bulk_outbound_order_deliveries.created_at >= '2023-01-10 00:00:00') OR (bulk_outbound_order_deliveries.shipping_channel_key = 'ups' AND bulk_outbound_order_deliveries.created_at >= '2022-12-31 00:00:00'))");
            })
            ->get();

        foreach ($bulk_orders as $bulk_order) {
            $this->infoAndLog("开始处理2022年批量中转大宗订单：{$bulk_order->orderId} , 创建时间：{$bulk_order->created_at}");
            $charge = 0;
            $manager = $bulk_order->getChargeManager();
            $overLongPrice = $manager->getOverLongPrice();
            $overWeightPrice = $manager->getOverWeightPrice();
            $overLargePrice = $manager->getOverLargePrice();

            // 遍历每个 box，判断是否超长超重
            $longWeightBox = array_merge($overLongPrice->getSubItem(), $overWeightPrice->getSubItem());
            foreach ($longWeightBox as $sub) {
                if ($sub->price() > 0) {
                    $charge += 7.5;
                }
            }
            // 判断每个箱子是否超大件
            foreach ($overLargePrice->getSubItem() as $sub) {
                if ($sub->price() > 0) {
                    $charge += 80;
                }
            }
            $this->infoAndLog("2022年批量中转大宗订单：{$bulk_order->orderId} 的旺季附加费用为：{$charge}");
            $this->charge($bulk_order, $charge);
        }
    }

    private function outbound2022()
    {
        // 5，按2022年的补扣标准补扣，小包订单， fedex: 2023-01-10 之后的订单，ups: 2022-12-31 之后的订单
        $orders = OutboundOrder::where('outbound_orders.created_at', '<=', '2023-01-17 23:59:59')
            ->where('outbound_orders.state', OutboundOrder::STATE_FINISHED)
            ->whereRaw("
                (
                    (
                        outbound_orders.shipping_channel_key = 'FedEx_GRD'
                        AND outbound_orders.created_at >= '2023-01-10 00:00:00'
                    )
                    OR (
                        outbound_orders.shipping_channel_key = 'UPS_GRD'
                        AND outbound_orders.created_at >= '2022-12-31 00:00:00'
                    )
                )
            ")
            ->get();
        foreach ($orders as $order) {
            $this->infoAndLog("开始处理2022年小包订单：{$order->orderId} , 创建时间：{$order->created_at}, 渠道：{$order->shipping_channel_key}");
            $chargeManager = $order->getChargeManager();
            $overLongPrice = $chargeManager->getOverLongPrice();
            $overWeightPrice = $chargeManager->getOverWeightPrice();
            $overLargePrice = $chargeManager->getOverLargePrice();
            if ($overLongPrice->price() > 0 || $overWeightPrice->price() > 0) {
                $this->infoAndLog("2022年小包订单：{$order->orderId} 的旺季附加费用为：7.5");
                $this->charge($order, 7.5);
            } elseif ($overLargePrice->price() > 0) {
                $this->infoAndLog("2022年小包订单：{$order->orderId} 的旺季附加费用为：80");
                $this->charge($order, 80);
            }
        }
    }

    private function return2022()
    {
        // 6，读取 2022-12月31日 到 2023-01-18 的 ups 退件订单，按2022年的补扣标准补扣
        $returnOrders = ReturnOrder::where('return_orders.created_at', '<=', '2023-01-17 23:59:59')
            ->where('return_orders.state', ReturnOrder::STATE_FINISHED)
            ->whereRaw("
                (
                    (
                        return_orders.shipping_channel_key = 'FedEx_GRD'
                        AND return_orders.created_at >= '2023-01-10 00:00:00'
                    )
                    OR (
                        return_orders.shipping_channel_key = 'UPS_GRD'
                        AND return_orders.created_at >= '2022-12-31 00:00:00'
                    )
                )
            ")
            ->get();
        foreach ($returnOrders as $returnOrder) {
            $this->line("开始处理2022年退件订单：{$returnOrder->orderId} , 创建时间：{$returnOrder->created_at}, 渠道：{$returnOrder->shipping_channel_key}");
            $chargeManager = $returnOrder->getChargeManager();
            $overLongPrice = $chargeManager->getOverLongPrice();
            $overWeightPrice = $chargeManager->getOverWeightPrice();
            $overLargePrice = $chargeManager->getOverLargePrice();
            if ($overLongPrice->price() > 0 || $overWeightPrice->price() > 0) {
                $this->infoAndLog("2022年小包订单：{$returnOrder->orderId} 的旺季附加费用为：7.5");
                $this->charge($returnOrder, 7.5);
            } elseif ($overLargePrice->price() > 0) {
                $this->infoAndLog("2022年小包订单：{$returnOrder->orderId} 的旺季附加费用为：80");
                $this->charge($returnOrder, 80);
            }
        }
    }

    public function handle()
    {

        // 1, 2023 大宗订单补扣
        try {
            $this->bulk2023();
            $this->infoAndLog('2023 大宗订单补扣完成');
        } catch (\Exception $e) {
            $this->infoAndLog('2023 大宗订单补扣失败' . $e->getMessage());
        }
        sleep(20);


        // 2, 2023 小包订单
        try {
            $this->outbound2023();
            $this->infoAndLog('2023 小包订单补扣完成');
        } catch (\Exception $e) {
            $this->infoAndLog('2023 小包订单补扣失败' . $e->getMessage());
        }
        sleep(20);

        // 3, 2023 退件订单
        try {
            $this->return2023();
            $this->infoAndLog('2023 退件订单补扣完成');
        } catch (\Exception $e) {
            $this->infoAndLog('2023 退件订单补扣失败' . $e->getMessage());
        }
        sleep(20);


        // 4, 2022 大宗订单补扣
        try {
            $this->bulk2022();
            $this->infoAndLog('2022 大宗订单补扣完成');
        } catch (\Exception $e) {
            $this->infoAndLog('2022 大宗订单补扣失败' . $e->getMessage());
        }
        sleep(20);


        // 5, 2022 小包订单
        try {
            $this->outbound2022();
            $this->infoAndLog('2022 小包订单补扣完成');
        } catch (\Exception $e) {
            $this->infoAndLog('2022 小包订单补扣失败' . $e->getMessage());
        }
        sleep(20);

        // 6, 2022 退件订单
        try {
            $this->return2022();
            $this->infoAndLog('2022 退件订单补扣完成');
        } catch (\Exception $e) {
            $this->infoAndLog('2022 退件订单补扣失败' . $e->getMessage());
        }
        sleep(20);
    }
}
