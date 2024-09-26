<?php

namespace App\Console\Commands\Sys\Charge;

use App\Helper;
use App\OutboundOrder;
use App\Services\Notify\Feishu;
use Carbon\Carbon;
use Illuminate\Console\Command;
use App\Exceptions\LogicException;

/**
 * 每天早上 九点半 对指定的已经分拣了的小包订单，进行扣费出库。 也就是绕过扫描出库的环节。
 * 具体是：
 * https://portal.zipto.cn/admin/outbound-orders?perPage=50&page=1&queryUserId=82911&queryState=sorted&queryIsMultiOrder=false
 * https://portal.zipto.cn/admin/outbound-orders?perPage=50&page=1&queryUserId=82945&queryState=sorted&queryIsMultiOrder=false
 * https://portal.zipto.cn/admin/outbound-orders?perPage=50&page=1&queryUserId=82350&queryState=sorted&queryIsMultiOrder=false
 */
class AutoOutboundForUsers extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'auto-outbound-for-users';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '对指定的已经分拣了的小包订单，进行扣费出库。 也就是绕过扫描出库的环节。';


    private function infoAndLog($message)
    {
        $this->line($message);
        Helper::writeLog('auto-outbound-for-users', $message);
    }

    private $userIds = [82911, 82945, 82350];

    /**
     * Execute the console command.
     * @throws LogicException
     */
    public function handle()
    {
        $orders = OutboundOrder::whereIn("user_id", $this->userIds)
            ->where('state', 'sorted')
            ->where('warehouse_id', 1)
            ->where('item_count', 1)
            ->where('order_type', OutboundOrder::TYPE_OUTBOUND_ORDER) // 先限定小包订单，也是原先的需求
            ->cursor();

        $count = $orders->count();
        $errCount = 0;

        $this->infoAndLog("开始处理订单自动出库，共有订单：{$count}个");

        foreach ($orders as $order) {
            $this->infoAndLog("开始处理订单：{$order->id} {$order->orderId}");

            try {
                \DB::transaction(function () use ($order) {
                    $order->scan_order_at = Carbon::now();
                    $order->dimension_unit = 'cm';
                    $order->save();
                    if ($order->canRunEvent('check_finish')) {
                        $order->runEvent('check_finish');
                    }
                    $order->charge();
                });
            } catch (\Throwable $e) {
                $this->infoAndLog("订单：{$order->id} 处理失败，原因：{$e->getMessage()} {$e->getTraceAsString()}");
                $errCount++;
            }
        }

        $level = $errCount == 0 ? Feishu::LEVEL_INFO : Feishu::LEVEL_ERROR;
        Feishu::sendNotifyText("订单自动出库处理完毕，共有订单：{$count}个，失败：{$errCount}个", $level);
    }
}
