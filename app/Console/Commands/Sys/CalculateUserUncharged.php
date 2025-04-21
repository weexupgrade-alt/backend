<?php

namespace App\Console\Commands\Sys;

use App\Helper;
use App\Jobs\Charge\CalculateUnchargedJob;
use App\OutboundOrder;
use App\Services\Global\SysLock\SimpleRoughLock;
use App\Services\Internal\Notify\Feishu;
use App\Services\Business\Notify\NotifyServer;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Redis;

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

    public const TYPE_OUTBOUND = 'outbound_uncharged';
    public const TYPE_OUTBOUND_CAD = 'outbound_uncharged_cad';
    public const CACHE_KEY = 'USER_UNCHARGED_TOTAL';
    public const CACHE_NOTIFY_KEY = 'USER_UNCHARGED_NOTIFY' ;
    public const CACHE_NOTIFY_TXT_KEY = 'USER_UNCHARGED_NOTIFY_TXT' ;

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
        if (
            SimpleRoughLock::isLockExists(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING)
        ) {
            // 执行前检查是否在扣费计划中，如果是则不执行
            return ;
        }
        Helper::writeLog('calc_uncharged', "Job started at :" . date('Y-m-d H:i:s'));
        //根据配置切换到主从DB，读自动到从库，写自动到主库
        Helper::switchReadDatabase(true);
        // 所有未扣费订单，包含原小包 和 大宗
        $orderIds = OutboundOrder::where('state', OutboundOrder::STATE_UNCHARGED)->get()->pluck('id');
        $userGroup = [];
        CalculateUnchargedJob::dispatch($orderIds, $userGroup);

        // 若有异常情况，通知飞书
        $notified = Redis::get(CalculateUserUncharged::CACHE_NOTIFY_KEY);
        $error_txt = Redis::get(CalculateUserUncharged::CACHE_NOTIFY_TXT_KEY);
        if (!empty($error_txt) && empty($notified)) {
            Redis::set(CalculateUserUncharged::CACHE_NOTIFY_KEY, 1);
            Redis::expire(CalculateUserUncharged::CACHE_NOTIFY_KEY, Carbon::parse("17:00")->addDay(1)->diffInSeconds()); /** @phpstan-ignore-line */
            Redis::del(CalculateUserUncharged::CACHE_NOTIFY_TXT_KEY);
            NotifyServer::sendError($error_txt, [Feishu::TAG_CHARGE], Feishu::LEVEL_ERROR);
        }

        Helper::writeLog('calc_uncharged', "Job finished at :" . date('Y-m-d H:i:s'));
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
}
