<?php

namespace App\Console\Commands\Ones\Temp;

use App\AccountChargeOrder;
use App\Services\Payment\PaymentService;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class UpdateChargeOrdersUnpaid extends Command
{
    protected $signature = 'ones:update-charge-orders-unpaid-to-paid-failed {--save=0}';

    protected $description = '处理历史超过2小时状态为unpaid的充值记录为paid-failed';

    public function handle()
    {
        $now = Carbon::now();
        $subOneHours = $now->subHours(2);
        $isSave = 1 == intval($this->option("save"));

        $subOneHourCount = AccountChargeOrder::query()->where([
            'pay_state' => PaymentService::PAY_STATE_UNPAID,
        ])->where('created_at', '<', $subOneHours)->count();

        $realCount = AccountChargeOrder::query()->where([
            'pay_state' => PaymentService::PAY_STATE_UNPAID,
        ])->count();
        $this->info("当前account_charge_orders=unpaid的总数：" . $realCount . ',created_at<' . $subOneHours->format('Y-m-d H:i:s') . '的总数为：' . $subOneHourCount);
        if ($subOneHourCount != $realCount) {
            $this->info('创建2小时前的unpaid总记录数不等于所有unpaid支付总数！！！！');
        }

        if ($isSave) {
            $bar = $this->output->createProgressBar($subOneHourCount);
            DB::transaction(function () use ($subOneHours, $bar) {
                $orderLists = AccountChargeOrder::query()->where([
                    'pay_state' => PaymentService::PAY_STATE_UNPAID,
                ])->where('created_at', '<', $subOneHours)->orderBy('created_at', 'desc')->get();
                foreach ($orderLists as $val) {
                    $val->pay_state = PaymentService::PAY_STATE_PAID_FAILED;
                    $val->save();

                    echo PHP_EOL;
                    $this->info("id=" . $val->id . ',created_at=' . $val->created_at . ',charge_order_id=' . $val->charge_order_id . ' 修改成功pay_state=paid_failed');

                    $bar->advance();
                }
            });

            $bar->finish();
            echo PHP_EOL;
            $this->info('处理完毕');
        }
    }
}
