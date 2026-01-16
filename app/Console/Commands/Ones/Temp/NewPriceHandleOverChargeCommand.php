<?php

namespace App\Console\Commands\Ones\Temp;

use App\Helper;
use App\OutboundOrder;
use App\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;

// @codingStandardsIgnoreStart
class NewPriceHandleOverChargeCommand extends Command
{
    protected $signature = 'ones:temp:new-price-handle-over-charge {--type=check} {--save=0}';

    protected $description = '新价格表自提订单处理费多收处理';

    public function handle()
    {
        $type = $this->option('type');
        if ($type == 'check') {
            //排查出异常数据并且保存到csv文件里
            $this->check();
        } elseif ($type == 'run-handle-to-user-pay') {
            //从 csv文件里按金额返款给用户
            $this->handleToUserPay();
        }
    }

    public function check()
    {
        $results = DB::table('charge_details as cd')
            ->select('chargeable_id', 'amount')
            ->leftJoin('outbound_orders as o', 'o.id', '=', 'cd.chargeable_id')
            ->whereBetween('cd.paid_at', ['2026-01-15 19:00:00', '2026-01-16 11:00:00'])
            ->where('cd.chargeable_type', 'App\OutboundOrder')
            ->where('cd.name', '处理费')
            ->where(function ($query) {
                $query->where('o.order_type', 'customer_label')
                    ->orWhere('o.order_type', 'bill_to_third');
            })
            ->get();
        if ($results->isEmpty()) {
            $this->info('没有异常数据');
        }

        $orderHandlerOvers = [];
        foreach ($results as $orderData) {
            $order = OutboundOrder::query()->where('id', $orderData->chargeable_id)->first();
            if (!$order) {
                $this->error('id:' . $orderData->chargeable_id . '订单不存在');
                continue;
            }
            //只处理平台自提
            if (!in_array($order->order_type, [OutboundOrder::TYPE_CUSTOMER_LABEL, OutboundOrder::TYPE_BILL_TO_THIRD])) {
                continue;
            }
            $manager = $order->getChargeManager();
            $handleResult = $manager->getHandleCharge();
            $handleAmount = $handleResult->price();
            //金额一致，则跳过
            if ($handleAmount == $orderData->amount) {
                $this->info('id:' . $order->id . '，实际处理费：' . $orderData->amount . ',当前计算的处理费：' . $handleAmount . ',金额一致，跳过');
                continue;
            }

            //已收金额 小于或等于当前算出金额，则跳过
            if (($orderData->amount - $handleAmount) < 0) {
                $this->error('id:' . $order->id . '，实际处理费：' . $orderData->amount . ',当前计算的处理费：' . $handleAmount . ',当前金额小于实际费用，请排查!');
                continue;
            }
            //存在有异常的订单,
            $orderHandlerOvers[] = [
                'id' => $order->id,
                'order_id' => $order->orderId,
                'amount' => $orderData->amount,
                'handler_amount' => $handleAmount,
                'over_amount' => $orderData->amount - $handleAmount,
                'user_id' => $order->user_id,
                'created_at' => $order->created_at,
                'updated_at' => $order->updated_at,
            ];
        }
        if (!empty($orderHandlerOvers)) {
            //存储到 csv 文件里
            $fileName = 'new-price-handle-over-charge_order.csv';
            $filePath = storage_path($fileName);
            if (file_exists($filePath)) {
                unlink($filePath);
            }
            $file = fopen($filePath, 'w');
            foreach ($orderHandlerOvers as $row) {
                fputcsv($file, array_values($row));
            }
            fclose($file);
        }
    }


    private function handleToUserPay()
    {
        $save = (int)$this->option('save');
        $csvFile = 'new-price-handle-over-charge_order_15.csv';
        $filePath = storage_path($csvFile);
        if (!file_exists($filePath)) {
            $this->error($filePath . '文件不存在');
        }
        $file = fopen($filePath, 'r');
        while (($row = fgetcsv($file)) !== false) {
            if (empty($row)) {
                continue;
            }
            $tmpData = [
                'id' => $row[0],
                'order_id' => $row['1'],
                //'amount' => $row[1],
                //'handler_amount' => $row[2],
                'over_amount' => $row[4], //多收金额
                'user_id' => $row[5],
                'created_at' => $row[6],
                'updated_at' => $row[7],
            ];
            $user = User::query()->where('id', $tmpData['user_id'])->first();
            if ($user) {
                if ($save == 1) {
                    $this->addBalance($user, $tmpData);
                } else {
                    $this->info('order_id:' . $tmpData['order_id'] . ',user_id' . $tmpData['user_id'] . '处理费金额异常，多收金额：$' . $tmpData['over_amount']);
                }
            }
        }
    }

    private function addBalance($user, $data)
    {
        try {
            $amount = $data['over_amount'];
            $orderId = $data['order_id'];
            $id = $data['id'];
            //已返款订单，不再处理
            $processedKey = Helper::REDIS_KEY_PREFIX . 'order:temp:new-price-handle-over-charge:' . $id . ':is_processed';
            if (!Redis::exists($processedKey)) {
                $remark = '【' . $orderId . '】返还多收取的操作费$' . $amount;
                $user->addBalance($amount, $remark, "USD", false, $id);
                $this->info('order_id:' . $orderId . ',user_id' . $data['user_id'] . '处理费金额异常，已返款金额：$' . $amount . '完成');
                //缓存1天
                Redis::setex($processedKey, 86400, 1);
            } else {
                $this->info('order_id:' . $orderId . ',user_id' . $data['user_id'] . '已处理，跳过');
            }
        } catch (\Exception $e) {
            throw new \Exception($e->getMessage());
        }
    }
}
// @codingStandardsIgnoreEnd
