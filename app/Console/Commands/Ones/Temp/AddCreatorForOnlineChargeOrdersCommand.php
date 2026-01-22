<?php

namespace App\Console\Commands\Ones\Temp;

use App\ChargeOrder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

//@codingStandardsIgnoreStart
class AddCreatorForOnlineChargeOrdersCommand extends Command
{
    protected $signature = 'ones:temp:add-creator-for-online-charge-orders';

    protected $description = '为在线充值订单增加创建者';

    public function handle()
    {
        $updated = false;
        DB::transaction(function () use (&$updated) {
            $ordersCount = $this->getOrdersCount();
            if ($ordersCount > 0) {
                $updated = true;
                $this->info("共有 {$ordersCount} 条在线充值订单需要更新创建者");
                ChargeOrder::query()
                    ->where('charge_type', 'online')
                    ->whereNull('creator_id')
                    ->get()
                    ->each(function ($order) {
                        $order->creator_id = $order->user_id;
                        $order->creator_type = \App\User::class;
                        $order->save();
                        $this->info("{$order->charge_order_id}  创建者已更新");
                    });
            } else {
                $this->info("无需更新在线充值订单创建者");
            }
        });
        if($updated){
            $this->info("已全部更新，开始校验");
            $ordersCount = $this->getOrdersCount();
            if ($ordersCount == 0) {
                $this->info("所有在线充值订单创建者更新完成");
            } else {
                $this->error("还有 {$ordersCount} 条在线充值订单创建者未更新，请检查原因并重新执行");
            }
        }
    }

    public function getOrdersCount(): int
    {
        return ChargeOrder::query()->where('charge_type', 'online')
            ->whereNull('creator_id')
            ->count();
    }
}
