<?php

namespace App\Console\Commands;

use App\BulkOutboundOrder;
use App\Helper;
use Illuminate\Console\Command;

class ConfirmBulkOutboundOrder extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'confirmBulkOutboundOrder {orderid : 大宗出库订单id}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '确认大宗出库单';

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
     * @return int
     */
    public function handle()
    {
        $orderid = $this->argument('orderid');

        try {
            $order = BulkOutboundOrder::query()->find($orderid);

            if (!$order) {
                $this->error('订单不存在');
                return;
            }

            ini_set('memory_limit', '4096M');
            $order->decideAndDoConfirm();
            $this->info('确认完成');

            return;
        } catch (\Throwable $th) {
            Helper::WriteLog('zipto_sales', "[confirm-bulkoutboundorder-error] ".$th->getMessage());
            throw $th;
        }

        ini_set('memory_limit', '2048M');

    }
}
