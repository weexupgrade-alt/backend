<?php

namespace App\Console\Commands\Ones\CommodityMerge;

use App\CommodityPlan;
use App\Exceptions\LogicException;
use App\Helper;
use App\Services\CommodityMerge\BaseData;
use App\Services\CommodityMerge\CheckBuCommodityStatus;
use App\Services\CommodityMerge\Observers\CommodityMergeBuCreatedObserver;
use App\Services\Notify\Feishu;
use App\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class BatchHandleCommodityPlan extends Command
{
    protected $signature = 'ones:commodity-merge:batch-handle-commodity-plan';

    protected $description = '批量执行选中合并计划';

    public function handle()
    {
        // 获取所有没有禁用的用户
        $users = User::query()
            ->where('state', '!=', 'disabled')
            ->get();

        $query = CommodityPlan::query()
            ->whereIn('plan_type', [CommodityPlan::PLAN_TYPE_MERGE, CommodityPlan::PLAN_TYPE_DELETE, CommodityPlan::PLAN_TYPE_MODIFY])
            ->whereIn('state', [CommodityPlan::STATE_PROCESSING, CommodityPlan::STATE_WAITING_FOR_BUSINESS_END])
            ->whereIn('user_id', $users->pluck('id')->toArray())
//            ->whereIn('id', $planIds)
            ->get()
            ->groupBy('to_commodity_id');

        $bar = $this->output->createProgressBar($query->count());

        $query->each(function ($plans) use (&$bar) {
            $bar->advance();

            $plan = $plans->first();
            $this->info('开始执行：' . $plan->id . '；SKU：' . $plan->from_SKU);

            $allCommodityPlan = CommodityPlan::query()
                ->where('to_commodity_id', $plan->to_commodity_id)
                ->get();
            $nowCommodityPlan = $plan;

            // 如果又已完成情况，则不进行合并
            $processed = $allCommodityPlan->filter(function ($item) {
                return $item->state == CommodityPlan::STATE_PROCESSED;
            })->count();
            if ($processed >= 1) {
                $sendStr = $allCommodityPlan->first()->id . ' 合并已经完成，确又推入了队列，已经阻止继续合并，请查明原因';
                Feishu::sendNotifyText($sendStr, Feishu::LEVEL_WARN, [Feishu::TAG_STORAGE]);
                Helper::writeLog('commodity-run-merge', $sendStr);
                throw new LogicException('已经有完成的合并计划了，请检查后再次尝试');
            }

            $allCommodityPlan->each(function ($item) {
                $item->state = CommodityPlan::STATE_PROCESSING;

                // 确认时，把来源商品的 unique_commodity_id 更新为处理计划的 to_commodity_id
                $fromCommodity = $item->fromCommodity;
                $fromCommodity->unique_commodity_id = $item->to_commodity_id;
                $fromCommodity->save();
                $item->save();
            });

            DB::transaction(function () use ($allCommodityPlan, $nowCommodityPlan) {
                $isExit = 0;
                $allCommodityPlan->each(function ($item) use (&$isExit) {
                    $item->refresh();
                    if ($item->state == CommodityPlan::STATE_PROCESSED) {
                        $isExit = 1;
                    }
                });
                // 如果有已完成的， 那么就停止进行继续合并
                if ($isExit === 1) {
                    return;
                }

                $allCheck = true;
                // 合并计划可能是多个为一组，如果要进行合并那么要查出来所有的组来进行产品的业务检测
                $allCommodityPlan->each(function ($item) use (&$allCheck) {
                    $item->refresh();
                    if ($item->state != CommodityPlan::STATE_PROCESSING) {
                        $item->state = CommodityPlan::STATE_PROCESSING;
                        $item->save();
                    }

                    // 检测产品占用情况
                    $checkManager = new CheckBuCommodityStatus($item->from_commodity_id);
                    // 如果有业务占据返回 true
                    if ($checkManager->checkAll()) {
                        $item->state = CommodityPlan::STATE_WAITING_FOR_BUSINESS_END;
                        $item->save();
                        $allCheck = false;
                    }
                });

                if (!$allCheck) {
                    // 有业务占据, 等待业务结束
//                        $nowCommodityPlan->refresh();
//                        if ($nowCommodityPlan->state != CommodityPlan::STATE_WAITING_FOR_BUSINESS_END) {
//                            $nowCommodityPlan->state = CommodityPlan::STATE_WAITING_FOR_BUSINESS_END;
//                            $nowCommodityPlan->save();
//                        }
                    return;
                }

                // 拿取其中一个方案开始合并
                $allCommodityPlan->first()->runMerge();
            });
        });

        $bar->finish();
        echo PHP_EOL;
        $this->info('执行完成');
    }
}
