<?php

namespace App\Console\Commands\Manuals\Inventory;

use App\Helper;
use App\OutboundOrder;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;

class ReLockStockOutboundOrder extends Command
{
    use ConfirmableTrait;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'manuals:inventory:relock-stock-outbound-order {orderid : 小包订单id}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '小包订单「等待分拣」并「缺货」的订单，重新锁库';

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

        // 生产环境时会进行确认询问
        if (! $this->confirmToProceed()) {
            return;
        }

        $orderid = $this->argument('orderid');

        try {
            $order = OutboundOrder::query()->find($orderid);

            if (!$order) {
                $this->warn('订单：' . $orderid . '-不存在');
                Helper::writeLog('relock_stock_outbound_order', '订单：' . $orderid . '-不存在');
                return;
            }

            if (OutboundOrder::STATE_WAITING_FOR_SORT != $order->state) {
                $this->warn('订单：' . $orderid . '-状态为-' . $order->state . '-不支持锁库');
                Helper::writeLog('relock_stock_outbound_order', '订单：' . $orderid . '-状态为-' . $order->state . '-不支持锁库');
                return;
            }

            if ($order->stock_sufficiency) {
                $this->warn('订单：' . $orderid . '-不缺货-不支持锁库');
                Helper::writeLog('relock_stock_outbound_order', '订单：' . $orderid . '-不缺货-不支持锁库');
                return;
            }

            $lockedResult = $order->tryLockStockSufficiency();

            if (true === $order->isStockSufficiency()) {
                $this->info(\json_encode($lockedResult));
                Helper::WriteLog('relock_stock_outbound_order', '订单：' . $orderid . '-锁库结果：' . \json_encode($lockedResult));
                $this->info('订单：' . $orderid . '-锁库成功');
                Helper::WriteLog('relock_stock_outbound_order', '订单：' . $orderid . '-锁库成功');
                return;
            }

            $this->warn('订单：' . $orderid . '-锁库失败，库存不足');
            Helper::WriteLog('relock_stock_outbound_order', '订单：' . $orderid . '-锁库失败，库存不足');
        } catch (\Throwable $th) {
            Helper::WriteLog('relock_stock_outbound_order', '订单：' . $orderid . '重新锁库失败-' . $th->getMessage());
            throw $th;
        }
    }
}
