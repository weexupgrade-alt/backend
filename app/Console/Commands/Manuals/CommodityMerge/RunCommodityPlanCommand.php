<?php

namespace App\Console\Commands\Manuals\CommodityMerge;

use App\CommodityPlan;
use App\Services\CommodityMerge\MergeCommodity;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class RunCommodityPlanCommand extends Command
{
    protected $signature = "manuals:commodity-merge:run-commodity-plan {--commodityPlan=}";

    protected $description = '指定某个合并计划开始进行合并';

    public function handle()
    {
        $planId = $this->option('commodityPlan');
        // 合并计划不存在则报错
        $commodityPlan = CommodityPlan::query()->findOrFail($planId);
        $mergeManager = new MergeCommodity($planId, $commodityPlan);
        $mergeManager->merge();
    }
}
