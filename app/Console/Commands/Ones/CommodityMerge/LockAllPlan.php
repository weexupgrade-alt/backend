<?php

namespace App\Console\Commands\Ones\CommodityMerge;

use App\CommodityPlan;
use App\Services\CommodityMerge\BaseData;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class LockAllPlan extends Command
{
    protected $signature = 'ones:commodity-merge:lock-all-plan';

    protected $description = '锁定所有计划， 防止在处理过程中产生新的订单';

    public function handle()
    {
        $query = CommodityPlan::query()
            ->whereIn('state', [CommodityPlan::STATE_PROCESSING, CommodityPlan::STATE_WAITING_FOR_BUSINESS_END, CommodityPlan::STATE_DRAFT])
            ->get()
            ->groupBy('to_commodity_id');

        $bar = $this->output->createProgressBar($query->count());

        $query->each(function ($items) use (&$bar) {
            $bar->advance();
            $plans = CommodityPlan::query()
                ->where('to_commodity_id', $items->first()->to_commodity_id)
                ->get();

            $exists = $plans->filter(function ($plan) {
                return $plan->state == CommodityPlan::STATE_PROCESSED || $plan->state == CommodityPlan::STATE_DELETED;
            })->first();
            // 跳过锁定
            if ($exists) {
                return;
            }

            // 剩下的直接锁定
            $items->pluck('from_commodity_id')->each(function ($commodityId) {
                $key = vsprintf(BaseData::COMMODITY_MERGE_LOCK_FOR_COMMODITY_ID, [$commodityId]);
                Cache::forever($key, now());
            });
            $this->info('锁定成功');
        });
        $this->info('开始额外锁定一些产品');
        $lockCommodityIds = [
            513909850187632640,
            91132,
            660432304413478912,
            670980584197197824,
            644804731415433216,
            644804731469959168,
            516489851302973440,
            595800115839635456,
            618271198123528192,
            662534647481241600,
            645187039138025472,
            609565876341051392,
            423411118174769152,
            623343612142424064
        ];
        foreach ($lockCommodityIds as $commodityId) {
            $key = vsprintf(BaseData::COMMODITY_MERGE_LOCK_FOR_COMMODITY_ID, [$commodityId]);
            Cache::forever($key, now());
        }
        $bar->finish();
        echo PHP_EOL;
        $this->info('锁定完毕');
    }
}
