<?php

namespace App\Console\Commands\Ones;

use App\ReturnOrder;
use Illuminate\Console\Command;

class AddPutOnAtForReturnOrdersCommand extends Command
{
    protected $signature = 'add:put-on-at-for-return-orders';

    protected $description = '给退件订单添加上架时间，一次性脚本';

    public function handle(): void
    {
        $this->info('开始添加上架时间');
        $returnOrderQuery = ReturnOrder::where('put_on_at', null)
            ->where('state', ReturnOrder::STATE_FINISHED);
        $bar = $this->output->createProgressBar($returnOrderQuery->count());
        $bar->start();

        $returnOrderQuery->chunkById(1000, function ($returnOrders) use ($bar) {
            $returnOrders->each(function ($returnOrder) {
                \App\Helper::writeLog('add-put-on-at-for-return-orders', "给退件订单 {$returnOrder->orderId} 添加上架时间为： {$returnOrder->updated_at}");
                $returnOrder->put_on_at = $returnOrder->updated_at;
                $returnOrder->save();
            });
            $bar->advance(1000);
        });
        $bar->finish();
        $this->info('添加上架时间完成');
    }
}
