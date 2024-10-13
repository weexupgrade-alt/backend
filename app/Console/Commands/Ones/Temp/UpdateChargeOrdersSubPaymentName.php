<?php

namespace App\Console\Commands\Ones\Temp;

use App\AccountChargeOrder;
use App\Services\Payment\PaymentService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class UpdateChargeOrdersSubPaymentName extends Command
{
    protected $signature = 'ones:update-charge-orders-sub_payment_name {--save=0}';

    protected $description = '处理历史数据的sub_payment_name和req_payment_name字段';

    public function handle()
    {
        $now = Carbon::now();
        $isSave = 1 == intval($this->option("save"));

        $realCount = AccountChargeOrder::query()->where([
            'payment' => 'joinpay',
            'pay_state' => PaymentService::PAY_STATE_PAID,
        ])->whereNull('sub_payment_name')->count();

        $this->info("需要处理数据的总条数：" . $realCount);

        if ($isSave) {
            $bar = $this->output->createProgressBar($realCount);
            DB::transaction(function () use ($bar) {
                $orderLists = AccountChargeOrder::query()->where([
                    'payment' => 'joinpay',
                    'pay_state' => PaymentService::PAY_STATE_PAID,
                ])->whereNull('sub_payment_name')->orderBy('created_at', 'desc')->get();
                foreach ($orderLists as $val) {
                    $subPaymentName = null;
                    $reqPaymentAmount = null;
                    if (isset($val->meta['rc_BankCode']) && $val->meta['rc_BankCode'] == 'WEIXIN_NATIVE') {
                        $subPaymentName = PaymentService::JOINPAY_SUB_PAYMENT_WECHAT;
                        if (isset($val->meta['r3_Amount']) && $val->meta['r3_Amount'] > 0) {
                            $reqPaymentAmount = $val->meta['r3_Amount'];
                        }
                    } elseif (isset($val->meta['rc_BankCode']) && $val->meta['rc_BankCode'] == 'ALIPAY_NATIVE') {
                        $subPaymentName = PaymentService::JOINPAY_SUB_PAYMENT_ALIPAY;
                        if (isset($val->meta['r3_Amount']) && $val->meta['r3_Amount'] > 0) {
                            $reqPaymentAmount = $val->meta['r3_Amount'];
                        }
                    } else {
                        $subPaymentName = PaymentService::JOINPAY_SUB_PAYMENT_BANK;
                        if (isset($val->meta['data']['order_amount']) && $val->meta['data']['order_amount'] > 0) {
                            $reqPaymentAmount = $val->meta['data']['order_amount'];
                        }
                    }
                    $val->req_payment_amount = $reqPaymentAmount;
                    $val->sub_payment_name = $subPaymentName;
                    $val->save();

                    echo PHP_EOL;
                    $this->info("id=" . $val->id . ',created_at=' . $val->created_at . ',charge_order_id=' . $val->charge_order_id . ' 修改成功sub_payment_name=' . $subPaymentName);
                    echo PHP_EOL;
                    if ($reqPaymentAmount) {
                        $this->info("id=" . $val->id . ',created_at=' . $val->created_at . ',charge_order_id=' . $val->charge_order_id . ' 修改成功req_payment_amount=' . $reqPaymentAmount);
                    }

                    $bar->advance();
                }
            });

            $bar->finish();
            echo PHP_EOL;
            $this->info('处理完毕');
        }
    }
}
