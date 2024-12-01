<?php

namespace App\Console\Commands\Sys;

use App\Services\Notify\Feishu;
use App\Warehouse;
use Illuminate\Console\Command;
use App\OutboundOrder;
use App\BulkOutboundOrder;
use App\Helper;
use App\Services\Notify\NotifyServer;
use Illuminate\Support\Facades\Redis;
use Carbon\Carbon;

class CalculateUserUncharged extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'sys:calculate-user_uncharged';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '每间隔一段时间计算用户待扣费状态的订单总额';

    protected $outbound_uncharged_state = [
        OutboundOrder::STATE_UNCHARGED,
    ];

    protected $bulk_outbound_uncharged_state = [
        BulkOutboundOrder::STATE_UNCHARGED,
    ];

    protected $user_group = [];

    public const TYPE_OUTBOUND = 'outbound_uncharged';
    public const TYPE_OUTBOUND_CAD = 'outbound_uncharged_cad';
    public const TYPE_BULK_OUTBOUND = 'bulk_outbound_uncharged';
    public const TYPE_BULK_OUTBOUND_CAD = 'bulk_outbound_uncharged_cad';
    public const CACHE_KEY = 'USER_UNCHARGED_TOTAL';
    public const CACHE_NOTIFY_KEY = 'USER_UNCHARGED_NOTIFY' ;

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
        //根据配置切换到主从DB，读自动到从库，写自动到主库
        Helper::switchReadDatabase(true);

        $this->info("[" . date('Y-m-d H:i:s') . "] " . "start script time : " . date('Y-m-d H:i:s'));
        $notify = false;
        $error_txt = '--------------- Outbound Order ---------------';
        $error_txt .= PHP_EOL;

        // 初始化user_group
        $user_ids = \App\User::whereNotIn('state', ['disabled'])->get()->pluck('id');
        foreach ($user_ids as $userId) {
            if (!isset($this->user_group[$userId])) {
                $this->user_group[$userId] = [
                    static::TYPE_OUTBOUND => 0,
                    static::TYPE_OUTBOUND_CAD => 0,
                    static::TYPE_BULK_OUTBOUND => 0,
                    static::TYPE_BULK_OUTBOUND_CAD => 0,
                ];
            }
        }

        // 所有未扣费订单，包含原小包 和 大宗
        $outBoundOrders = OutboundOrder::whereIn('state', $this->outbound_uncharged_state)
            ->get();
        foreach ($outBoundOrders as $order) {
            if ($order->isBulkOrder()) { // 大宗订单重新获取模型
                $order = BulkOutboundOrder::find($order->id);
            }
            $table = $order->getPriceTable();
            if (isset($table['error'])) {
                $notify = true;
                $msg =  "OrderId:" . $order->orderId . "，计算失败：" . $table['error'] . "。Id:" . $order->id;
                Helper::writeLog('calc_uncharged', $msg);
                $error_txt .= $msg . PHP_EOL;
                continue;
            }
            switch ($order->currency) {
                case Warehouse::CURRENCY_USD:
                    $this->addToUserGroup($order->user_id, static::TYPE_OUTBOUND, $table['sum']);
                    break;
                case Warehouse::CURRENCY_CAD:
                    $this->addToUserGroup($order->user_id, static::TYPE_OUTBOUND_CAD, $table['sum']);
                    break;
            }
        }

        // 已经无需统计大宗的了
//        $error_txt .= '-------------- BulkOutboundOrder --------------';
//        $error_txt .= PHP_EOL;
//        // 大宗 订单
//        $bulkOutBoundOrders = BulkOutboundOrder::whereIn('state', $this->bulk_outbound_uncharged_state)->get();
//        foreach ($bulkOutBoundOrders as $bulkOrder) {
//            $table = $bulkOrder->getPriceTable();
//            if (isset($table['error'])) {
//                $notify = true;
//                $msg =  "OrderId:" . $bulkOrder->orderId . "，计算失败：" . $table['error'] . "。Id:" . $bulkOrder->id;
//                Helper::writeLog('calc_uncharged', $msg);
//                $error_txt .= $msg . PHP_EOL;
//                continue;
//            }
//            switch ($bulkOrder->currency) {
//                case Warehouse::CURRENCY_USD:
//                    $this->addToUserGroup($bulkOrder->user_id, static::TYPE_BULK_OUTBOUND, $table['sum']);
//                    break;
//                case Warehouse::CURRENCY_CAD:
//                    $this->addToUserGroup($bulkOrder->user_id, static::TYPE_BULK_OUTBOUND_CAD, $table['sum']);
//                    break;
//            }
//        }

        $notified = Redis::get(static::CACHE_NOTIFY_KEY);
        if ($notify && empty($notified)) {
            Redis::set(static::CACHE_NOTIFY_KEY, 1);
            Redis::expire(static::CACHE_NOTIFY_KEY, Carbon::parse("17:00")->addDay(1)->diffInSeconds());
            NotifyServer::sendError($error_txt, [Feishu::TAG_CHARGE], Feishu::LEVEL_ERROR);
        }

        foreach ($this->user_group as $userId => $group) {
            Redis::set(join('|', [static::CACHE_KEY,static::TYPE_OUTBOUND,$userId]), $group[static::TYPE_OUTBOUND]);
            Redis::set(join('|', [static::CACHE_KEY,static::TYPE_OUTBOUND_CAD,$userId]), $group[static::TYPE_OUTBOUND_CAD]);
            Redis::set(join('|', [static::CACHE_KEY,static::TYPE_BULK_OUTBOUND,$userId]), $group[static::TYPE_BULK_OUTBOUND]);
            Redis::set(join('|', [static::CACHE_KEY,static::TYPE_BULK_OUTBOUND_CAD,$userId]), $group[static::TYPE_BULK_OUTBOUND_CAD]);
        }
    }

    public function addToUserGroup($userId, $type, $amount)
    {
        if (!isset($this->user_group[$userId])) {
            $this->user_group[$userId] = [
                static::TYPE_OUTBOUND => 0,
                static::TYPE_OUTBOUND_CAD => 0,
                static::TYPE_BULK_OUTBOUND => 0,
                static::TYPE_BULK_OUTBOUND_CAD => 0,
            ];
        }
        $amount = round($amount, 2);
        if ($amount > 0) {
            $this->user_group[$userId][$type] = round($this->user_group[$userId][$type] + $amount, 2);
        }
    }

    /**
     * 获取小包美元未扣费订单缓存
     * @param $userId
     * @return float
     */
    public static function getUserOutBoundUncharged($userId)
    {
        $total = floatval(Redis::get(join('|', [static::CACHE_KEY,static::TYPE_OUTBOUND,$userId])));
        if (empty($total)) {
            $total = 0;
        }
        return $total;
    }

    /**
     * 获取小包加币未扣费订单缓存
     * @param $userId
     * @return float
     */
    public static function getUserOutBoundCADUncharged($userId)
    {
        $total = floatval(Redis::get(join('|', [static::CACHE_KEY,static::TYPE_OUTBOUND_CAD,$userId])));
        if (empty($total)) {
            $total = 0;
        }
        return $total;
    }

    /**
     * 获取大宗美元未扣费订单缓存
     * @param $userId
     * @return float
     * @deprecated 需要先和前端确认，是否已经不再引用了
     */
    public static function getUserBulkOutBoundUncharged($userId)
    {
        $total = floatval(Redis::get(join('|', [static::CACHE_KEY,static::TYPE_BULK_OUTBOUND,$userId])));
        if (empty($total)) {
            $total = 0;
        }
        return $total;
    }

    /**
     * 获取大宗加元未扣费订单缓存
     * @param $userId
     * @return float
     * @deprecated 与前端确认
     */
    public static function getUserBulkOutBoundCADUncharged($userId)
    {
        $total = floatval(Redis::get(join('|', [static::CACHE_KEY,static::TYPE_BULK_OUTBOUND_CAD,$userId])));
        if (empty($total)) {
            $total = 0;
        }
        return $total;
    }
}
