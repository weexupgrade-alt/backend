<?php

namespace App\Console\Commands\Manuals\CommodityMerge;

use App\CommodityPlan;
use App\Services\CommodityMerge\BaseData;
use App\Services\CommodityMerge\MergeCommodity;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class RunCommodityPlanCommand extends Command
{
    protected $signature = "manuals:commodity-merge:run-commodity-plan {--commodityPlan=}";

    protected $description = '指定某个合并计划开始进行合并';

    public function handle()
    {
        $planId = $this->option('commodityPlan');
        // 合并计划不存在则报错
        /** @var CommodityPlan|null $commodityPlan */
        $commodityPlan = CommodityPlan::query()->findOrFail($planId);
        // 清除关联的锁，重新运行
        $this->info('清除关联的锁，重新运行合并');
        $allCommodityPlan = CommodityPlan::query()
            ->where('to_commodity_id', $commodityPlan->to_commodity_id)
            ->get();
        $allCommodityPlan->pluck('from_commodity_id')->each(function ($commodityId) {
            $key = vsprintf(BaseData::COMMODITY_MERGE_LOCK_FOR_COMMODITY_ID, [$commodityId]);
            Cache::forget($key);
        });

        $mergeManager = new MergeCommodity($planId, $commodityPlan);
        $mergeManager->merge();
    }
}
