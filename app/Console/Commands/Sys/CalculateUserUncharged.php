<?php

namespace App\Console\Commands\Sys;

use App\Helper;
use App\Jobs\Charge\CalculateUnchargedJob;
use App\OutboundOrder;
use App\Services\Global\SysLock\SimpleRoughLock;
use App\Services\Internal\Notify\Feishu;
use App\Services\Business\Notify\NotifyServer;
use App\User;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Str;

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
    // @codingStandardsIgnoreLine
    protected $description = '每间隔一段时间计算用户待扣费状态的订单总额';

    public const TYPE_OUTBOUND = 'outbound_uncharged';
    public const TYPE_OUTBOUND_CAD = 'outbound_uncharged_cad';
    public const CACHE_KEY = Helper::REDIS_KEY_PREFIX . 'USER_UNCHARGED_TOTAL';
    public const CACHE_NOTIFY_KEY = Helper::REDIS_KEY_PREFIX . 'USER_UNCHARGED_NOTIFY' ;
    public const CACHE_NOTIFY_TXT_KEY = Helper::REDIS_KEY_PREFIX . 'USER_UNCHARGED_NOTIFY_TXT' ;
    public const CACHE_RUNNING_LOCK = Helper::REDIS_KEY_PREFIX . 'USER_UNCHARGED_RUNNING_LOCK' ;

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
            SimpleRoughLock::isLockExists(SimpleRoughLock::TYPE_CHARGE_SCHEDULES_SMALL_MAKING) ||
            Redis::get(self::CACHE_RUNNING_LOCK)
        ) {
            // 执行前检查是否在[扣费计划中]或是[上一次的还未执行完]，如果是则不执行
            return ;
        }
        // 若有异常情况，通知飞书，通常在扣费完的第一个整点推送
        $notified = Redis::get(CalculateUserUncharged::CACHE_NOTIFY_KEY);
        $error_txt = Redis::get(CalculateUserUncharged::CACHE_NOTIFY_TXT_KEY);
        if (!empty($error_txt) && empty($notified)) {
            Redis::set(CalculateUserUncharged::CACHE_NOTIFY_KEY, 1);
            Redis::expire(CalculateUserUncharged::CACHE_NOTIFY_KEY, Carbon::parse("17:00")->addDay(1)->diffInSeconds()); /** @phpstan-ignore-line */
            Helper::writeLog('calc_uncharged', $error_txt);
            NotifyServer::sendError($error_txt, [Feishu::TAG_CHARGE], Feishu::LEVEL_ERROR);
        }
        // 删除缓存的TXT，避免重复或已扣费的订单号被推送出来
        Redis::del(CalculateUserUncharged::CACHE_NOTIFY_TXT_KEY);
        $jobId = Str::uuid();
        Helper::writeLog('calc_uncharged', "Job " . $jobId . " started at :" . date('Y-m-d H:i:s'));
        //根据配置切换到主从DB，读自动到从库，写自动到主库
        Helper::switchReadDatabase(true);
        // 所有未扣费订单，包含原小包 和 大宗
        $orderIds = OutboundOrder::where('state', OutboundOrder::STATE_UNCHARGED)->get()->pluck('id');
        Helper::writeLog('calc_uncharged', "Job " . $jobId . " Total:" . $orderIds->count());
        $userGroup = [];
        // 初始化用户未扣费订单余额，若用户已经没有未扣费订单，这里会把之前的缓存清零
        $user_ids = User::whereNotIn('state', ['disabled'])->get()->pluck('id');
        foreach ($user_ids as $userId) {
            if (!isset($userGroup[$userId])) {
                $userGroup[$userId] = [
                    static::TYPE_OUTBOUND => 0,
                    static::TYPE_OUTBOUND_CAD => 0,
                ];
            }
        }
        // 设置运行锁，若未扣费账单太多，一天内不重复执行
        Redis::set(self::CACHE_RUNNING_LOCK, 1);
        Redis::expire(CalculateUserUncharged::CACHE_RUNNING_LOCK, 86400);
        // 分发计算 job
        CalculateUnchargedJob::dispatch($orderIds, $userGroup, $jobId);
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
