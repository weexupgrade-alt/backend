<?php

namespace App\Console\Commands\Ones\OutboundOrders;

use App\BulkOutboundOrder;
use App\Helper;
use Illuminate\Console\Command;

class UpdateStateForSortedOutboundOders extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ones:update-state-for-sorted-outbound-orders {--confirm=}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '更新平台自提订单状态为已拣货';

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
     * @return void
     */
    public function handle()
    {

        $allCount = 0;

        $orderQuery = BulkOutboundOrder::query()
            ->whereIn('order_type', [BulkOutboundOrder::TYPE_BILL_TO_THIRD, BulkOutboundOrder::TYPE_CUSTOMER_LABEL])
            ->where('state', BulkOutboundOrder::STATE_WAITING_FOR_SHIP);

        $allCount = $orderQuery->count();

        $this->info("总数 {$allCount}");
        Helper::writeLog("update-state-for-sorted-outbound-orders", "总数 {$allCount}");

        if ($this->option('confirm', false) !== 'yes') {
            if (!$this->confirm("是否开始更新？")) {
                return;
            }
        }

        $progressBar = $this->output->createProgressBar($allCount);
        $progressBar->start();

        foreach ($orderQuery->cursor() as $order) {
            \DB::transaction(function () use ($order) {
                if ($order->refresh()->state == BulkOutboundOrder::STATE_WAITING_FOR_SHIP) {
                    $order->state = BulkOutboundOrder::STATE_SORTED;
                    $order->save();
                    Helper::writeLog("update-state-for-sorted-outbound-orders", "更新状态为已拣货: {$order->orderId}");
                }
            });
            $progressBar->advance();
        }

        $progressBar->finish();

        $this->info("已更新总数");
    }
}
