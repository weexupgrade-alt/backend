<?php

namespace App\Console\Commands\Sys\CommodityMerge;

use App\CommodityPlan;
use App\Helper;
use App\Services\Notify\Feishu;
use Illuminate\Console\Command;

class CheckPlanState extends Command
{
    protected $signature = "sys:commodity-merge:check-plan-state";

    protected $description = '检查合并计划状态，避免出现一对一，或者一对多合并出现 状态不一致的情况';

    public function handle()
    {
        $logs = [];
        $now = now()->startOfDay();
        // 查询今天已完成的计划
        CommodityPlan::query()
            ->where('updated_at', '>=', $now)
            ->where('state', CommodityPlan::STATE_PROCESSED)
            ->each(function ($plan) use (&$logs) {
                $toCommodityPlanStateArr = CommodityPlan::query()
                    ->where('to_commodity_id', $plan->to_commodity_id)
                    ->pluck('state')
                    ->unique()
                    ->toArray();
                if (count($toCommodityPlanStateArr) > 1) {
                    $logs[] = "to_commodity_id：" . $plan->to_commodity_id . '；对应的多个产品计划，除了已完成之外有其他状态：' . json_encode($toCommodityPlanStateArr);
                }
            });

        // 处理日志，以及推送
        if (count($logs) != 0) {
            $logs = array_merge(['【产品合并计划状态检查】'], $logs);
            $logStr = implode("\n", $logs);

            Helper::writeLog('commodity-merge-check', $logStr);
            Feishu::sendNotifyText($logStr, Feishu::LEVEL_ERROR);
        }

        collect($logs)->each(function ($item) {
            $this->info($item);
        });
    }
}
