<?php

namespace App\Console\Commands\Ones\Fixtures;

use App\Helper;
use App\ReturnOrder;
use DB;
use Illuminate\Console\Command;
use Throwable;

class ProcessAliOrdersCharge extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:process-ali-orders-charge';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '补扣ali未扣费订单';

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
     * Execute the console command.
     *
     * @return mixed
     */
    public function handle()
    {
        $orders = ReturnOrder::whereRaw(
            " price_table is null and state = 'finished' and source = 'ali' and user_id = 82528"
        )
            ->orderBy('id')
            ->get();

        foreach ($orders as $key => $order) {
            $orderItems = $order->items;

            if (count($orderItems) !== 1) {
                Helper::writeLog('command-ali-order-charge', "error 异常补扣订单：id {$order->id},orderId {$order->orderId} \n");
                $this->info("error 异常补扣订单：id {$order->id},orderId {$order->orderId} \n");
                continue;
            }

            $orderItem = array_first($orderItems);

            Helper::writeLog(
                'command-ali-order-charge',
                "补扣ali订单{$key}：id {$order->id},orderId {$order->orderId},itemId {$orderItem->id}"
            );
            $this->info("补扣ali订单{$key}：id {$order->id},orderId {$order->orderId},itemId {$orderItem->id}");

            // 拿到当时上架的日志
            $logs = DB::select(
                " select * from log_request_month_202111
                    where route = 'admin.order-items.put-away'
                        and body::text like '%mount_count%'
                        and body::text like '%actual_weight%'
                        and created_at < '2021-11-26 00:00:00'
                        and url like '%{$orderItem->id}%'
                "
            );
            if (count($logs) !== 1) {
                Helper::writeLog('command-ali-order-charge', "error : 日志异常 \n");
                $this->info("error : 日志异常 \n");
                continue;
            }

            $logs   = array_first($logs);
            $params = json_decode($logs->body, true);

            // log
            Helper::writeLog(
                'command-ali-order-charge',
                "params：actual_weight {$params['actual_weight']},actual_length {$params['actual_length']},actual_width {$params['actual_width']},actual_height {$params['actual_height']}"
            );
            $this->info("params：actual_weight {$params['actual_weight']},actual_length {$params['actual_length']},actual_width {$params['actual_width']},actual_height {$params['actual_height']}");

            // 保存当次获取到的长宽高重量
            $extendInfo                 = $order->extend_info;
            $extendInfo['actualWeight'] = $params['actual_weight'];
            $extendInfo['actualLength'] = $params['actual_length'];
            $extendInfo['actualWidth']  = $params['actual_width'];
            $extendInfo['actualHeight'] = $params['actual_height'];
            $order->extend_info         = $extendInfo;

            try {
                DB::transaction(function () use ($order) {
                    $order->savePriceTable();
                    // 计费以及扣费
                    $chargeManager = $order->getChargeManager();
                    $chargeManager->setMeta(['warehouse_id' => $order->warehouse_id,]);
                    $chargeManager->doCharge();
                });
            } catch (Throwable $e) {
                $msg = "charge error 补扣费失败： msg " . $e->getMessage() . "; file " . $e->getFile() . "; file " . "; line " . $e->getLine() . "; \n";
                $this->error($msg);
                Helper::writeLog('command-ali-order-charge', $msg);
                continue;
            }

            Helper::writeLog('command-ali-order-charge', "\n");
            $this->line("\n");
        }
    }
}
