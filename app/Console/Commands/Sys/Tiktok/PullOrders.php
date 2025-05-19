<?php

namespace App\Console\Commands\Sys\Tiktok;

use App\Models\Tiktok\TkPullOrderUserConfig;
use App\Services\Business\ThirdpartyLogicServices\Service\TikTok\Http\TikTokHttp;
use App\Services\Business\ThirdpartyLogicServices\Service\TikTok\Logic\PullOrdersLogic;
use App\Services\Business\ThirdpartyLogicServices\Service\TikTok\Tools\TikTokTools;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class PullOrders extends Command
{
    use TikTokHttp;

    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'tiktok:pull-orders';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = '定时拉取tiktok订单';     // 每个小时扫一下用户配置的时间，拉取订单
    private int $wholeHourTime;                     // 当前脚本执行整点时间

    /**
     * Create a new command instance.
     *
     * @return void
     */
    public function __construct()
    {
        parent::__construct();
        // 计算当前整点时间
        $this->wholeHourTime = TikTokTools::getWholeHourTime();
    }


    /**
     * 拉取tk订单
     *
     * @return void
     * @throws Throwable
     */
    public function handle(): void
    {
        $configs = TkPullOrderUserConfig::where('enable', true)->get();
        // 每个配置等于一个店铺
        $configs->each(function (TkPullOrderUserConfig $config) {
            /** @psalm-suppress UndefinedMagicPropertyFetch */
            $shopInfo = $config->thirdPartyShopInfo;
            if (empty($shopInfo->tk_warehouse_map) || $shopInfo->thirdPartyShopCommodityMap->isEmpty()) {
                // 如果没有配置仓库映射或者没有配置商品映射则不拉取订单
                return;
            }

            $pullTimeInfo = $config->first_pull ? $config->computeFirstPullTime($this->wholeHourTime) : $config->computePullTime($this->wholeHourTime);
            if ($config->first_pull || $this->wholeHourTime >= $config->next_pull_time_start) {
                // 每次拉取不管成功失败或者是没有订单都创建批次信息
                $lastPullLog = $config->tkTkPullOrderLog()->orderByDesc('id')->first();
                // 创建拉取日志
                $tkTkPullOrderLog = $config->tkTkPullOrderLog()->create([
                    'user_id'         => $config->user_id,
                    'batch_no'        => $lastPullLog ? $lastPullLog->batch_no + 1 : 1, /** @phpstan-ignore-line */
                    'pull_time_start' => $pullTimeInfo['pull_time_start'],
                    'pull_time_end'   => $pullTimeInfo['pull_time_end'],
                    'pull_status'     => 'SUCCESS',
                ]);
                try {
                    DB::beginTransaction();
                    PullOrdersLogic::pullOrders($config, $pullTimeInfo, $tkTkPullOrderLog);
                    // 如果拉取成功则更新本次拉取时间范围以及下次拉取被触发时间
                    $config->update($pullTimeInfo + ['first_pull' => false]);
                    DB::commit();
                } catch (Throwable $e) {
                    DB::rollBack();
                    $tkTkPullOrderLog->update(['pull_status' => 'FAIL', 'pull_error_message' => $e->getMessage() . '调用堆栈:' . $e->getTraceAsString()]);
                }
            }
        });
    }
}
