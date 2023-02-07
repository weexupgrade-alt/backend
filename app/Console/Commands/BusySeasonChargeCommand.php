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
    public function charge($order, $amount){
        $user = $order->user;

        $mode = UserPanelService::CHARGE_MODE_MUTI;

        $planAmount = -$amount;
        $invoices = [[
            "name" => "CHARGING_MANUAL",
            "plan_amount" => $planAmount,
            "charged_at" => Carbon::now("UTC"),
            "identifier_type" => "USER_CHARGING",
            "identifier" => $user->id,
            "mode" => $mode,
        ]];
        $orderId = $order->orderId;
        $remark = "{$orderId}订单，补扣旺季附加费:{$amount}";

        $this->line($remark);
        \App\Helper::writeLog('busycharge_charge_log', "为订单{$orderId}，补扣旺季附加费：{$amount}");

//        try {
//            $user->deduceBalance(0, $mode, $invoices, $planAmount, $remark, $orderId, null, null, true);
//        }catch (\Exception $e){
//            \App\Helper::writeLog('busycharge_charge_fail', $orderId. "," . $e->getMessage());
//            throw new LogicException("旺季附加费：{$e->getMessage()}");
//            return;
//        }
//        \App\Helper::writeLog('busycharge_charge_success', $orderId);
    }

    public function handle()
    {
        // 1, 读取所有创建时间在 2023-01-18 后的批量中转大宗订单
        $bulk_orders = BulkOutboundOrder::where('created_at', '>=', '2023-01-18')
            ->where('type', BulkOutboundOrder::TYPE_TRANSFER)
            ->where('status', BulkOutboundOrder::STATE_FINISHED)
            ->get();
        foreach ($bulk_orders as $bulk_order) {
            $manager = $bulk_order->getChargeManager();
            $busySeasonCharge = $manager->getBusySeasonCharge();
            if ($busySeasonCharge->base() > 0) {
                $this->charge($bulk_order, $busySeasonCharge->price());
            }
        }

        // 2, 读取所有创建时间在 2023-01-18 后的小包订单；
        $orders = OutboundOrder::where('created_at', '>=', '2023-01-18')
            ->where('status', OutboundOrder::STATE_FINISHED)
            ->get();
        foreach ($orders as $order){
            $chargeManager = $order->getChargeManager();
            $busySeasonCharge = $chargeManager->getBusySeasonCharge();
            if ($busySeasonCharge->base() > 0) {
                $this->charge($order, $busySeasonCharge->price());
            }
        }

        // 3, 读取所有创建时间在 2023-01-18 后的退件订单
        $returnOrders = ReturnOrder::where('created_at', '>=', '2023-01-18')
            ->where('status', ReturnOrder::STATE_FINISHED)
            ->get();
        foreach ($returnOrders as $returnOrder){
            $chargeManager = $returnOrder->getChargeManager();
            $busySeasonCharge = $chargeManager->getBusySeasonCharge();
            if ($busySeasonCharge->base() > 0) {
                $this->charge($order, $busySeasonCharge->price());
            }
        }

        // 4，读取 2022-12月31日 到 2023-01-18 的 ups 大宗订单，按2022年的补扣标准补扣

        // 5，读取 2022-12月31日 到 2023-01-18 的 ups 小包订单，按2022年的补扣标准补扣

        // 6，读取 2022-12月31日 到 2023-01-18 的 ups 退仓，按2022年的补扣标准补扣


        // 7，读取 2023-01-10日 到 2023-01-18 的 fedex 大宗订单，按2022年的补扣标准补扣

        // 8，读取 2022-01-10 到 2023-01-18 的 fedex 小包订单，按2022年的补扣标准补扣

        // 9，读取 2022-01-10 到 2023-01-18 的 fedex 退仓，按2022年的补扣标准补扣

    }
}
