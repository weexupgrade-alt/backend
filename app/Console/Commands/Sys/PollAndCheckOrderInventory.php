<?php

namespace App\Console\Commands\Sys;

use App\BulkOutboundOrder;
use App\Exceptions\InventoryException;
use App\Exceptions\LogicException;
use App\Exceptions\TransferException;
use App\Helper;
use App\LockableOrder;
use App\OutboundOrder;
use App\Services\Business\Notify\NotifyServer;
use App\Services\Global\SysLock\LockDefine;
use App\Services\Internal\Notify\Feishu;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;

class PollAndCheckOrderInventory extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sys:poll-and-check-order-inventory';


    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '定时轮询，对确认后的订单，进行锁定库存or缺货操作';

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
    }


    private function deal($order)
    {
        $now = Carbon::now();
        $_error = null;
        try {
            Cache::lock(LockDefine::invOrderChecking($order->id), 50)->get(function () use ($order) {
                Helper::writeLog('inventory', 'PollAndCheckOrderInventory order=' . $order->id);
                Helper::WriteLog('inventory', __CLASS__ . ' cache_key: ' . LockDefine::invOrderChecking($order->id) . '-startedAt:' . \microtime());
                \DB::transaction(function () use ($order) {
                    $order->runEvent('accounting_inventory');
                });
                Helper::WriteLog('inventory', __CLASS__ . ' cache_key: ' . LockDefine::invOrderChecking($order->id) . '-endedAt:' . \microtime());
            });
        } catch (\Exception $e) {
            Helper::writeLog('inventory', 'PollAndCheckOrderInventory ERROR:' . Helper::exceptionSimpleMsg($e));

            // 核算库存有异常，则订单回滚为草稿，避免订单卡在 accounting_inventory 状态
            if ($order->refresh()->state == LockableOrder::STATE_ACCOUNTING_INVENTORY) {
                $order->runEvent('cancel_confirm');
            }

            //如果是DB上锁或Cache上锁失败，或提示性错误，就跳过；否则就发飞书通知
            if (!$e instanceof QueryException && !$e instanceof LogicException && !$e instanceof InventoryException && !$e instanceof TransferException) {
                NotifyServer::sendError($e, [
                    Feishu::TAG_STORAGE
                ]);
            }

            $_error = $e;
        }

        $order->refresh();

        //如果超过确认后5分钟还不能锁定库存的，要发飞书
        if (is_null($order->stock_sufficiency) && $now > Carbon::parse($order->confirm_at)->addSeconds(300)) {
            $msg = '订单 [' . $order->orderId . '] 超过5分钟仍未能完成“核算库存”。';
            if ($_error) {
                $msg .= '最后错误信息为：' . Helper::exceptionSimpleMsg($_error);
            }
            NotifyServer::sendError($msg, [
                Feishu::TAG_STORAGE
            ]);
        }
    }


    /**
     * Execute the console command.
     * @throws
     * @return mixed
     */
    public function handle()
    {
        $orders = OutboundOrder::where('state', LockableOrder::STATE_ACCOUNTING_INVENTORY)
            ->where('confirm_at', '<=', Carbon::now()->subMinutes(5))
            ->orderBy('confirm_at', 'asc')
            ->limit(100)
            ->cursor();
        foreach ($orders as $order) {
            if ($order->isBulkOrder()) {
                $order = BulkOutboundOrder::find($order->id);
            }
            $this->deal($order);
        }
    }
}
