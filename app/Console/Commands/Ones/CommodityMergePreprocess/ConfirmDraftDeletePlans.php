<?php

namespace App\Console\Commands\Ones\CommodityMergePreprocess;

use App\CommodityPlan;
use App\Helper;
use App\Services\CommodityMerge\CheckBuCommodityStatus;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\DB;

class ConfirmDraftDeletePlans extends Command
{
    use ConfirmableTrait;

    protected $signature = 'ones:commodityMergePreprocess:confirm-draft-delete-plans {--save=0}';
    protected $description = '确认草稿状态的删除计划';

    public function handle()
    {
        // 生产环境时会进行确认询问
        if (! $this->confirmToProceed()) {
            return;
        }

        $save = (int)$this->option('save');
        if (1 == $save) {
            $this->handelMsg('保存数据');
        } else {
            $this->handelMsg('不保存数据');
        }

        // 限制使用4G内存
        ini_set('memory_limit', '4G');

        // 确认前草稿状态的删除计划总数
        $beforeDraftDeletePlansCount = DB::table('commodity_plans')
            ->where('state', CommodityPlan::STATE_DRAFT)
            ->where('plan_type', CommodityPlan::PLAN_TYPE_DELETE)
            ->count();
        $this->handelMsg('确认前草稿状态的删除计划数量：' . $beforeDraftDeletePlansCount);

        $chunkNum = 200;
        $totalChunks = (int)ceil($beforeDraftDeletePlansCount / $chunkNum);
        $progressBar = $this->output->createProgressBar($totalChunks);
        $progressBar->start();

        // 统计启用客户草稿状态的处理计划
        CommodityPlan::query()
            ->where('state', CommodityPlan::STATE_DRAFT)
            ->where('plan_type', CommodityPlan::PLAN_TYPE_DELETE)
            ->chunkById($chunkNum, function ($plans) use ($progressBar, $save) {
                foreach ($plans as $plan) {
                    $this->handelMsg('确认计划：' . $plan->id);
                    if (1 == $save) {
                        DB::transaction(function () use ($plan) {
                            $this->confirmPlan($plan);
                        });
                    }
                }
                $progressBar->advance();
            });

        // 确认后草稿状态的删除计划总数
        $afterDraftDeletePlansCount = DB::table('commodity_plans')
            ->where('state', CommodityPlan::STATE_DRAFT)
            ->where('plan_type', CommodityPlan::PLAN_TYPE_DELETE)
            ->count();
        $this->handelMsg('确认后草稿状态的删除计划数量：' . $afterDraftDeletePlansCount);

        $progressBar->finish();
        if (0 == $afterDraftDeletePlansCount) {
            $this->handelMsg('所有草稿状态的删除计划确认完成');
        } else {
            $this->handelMsg('未能确认的草稿状态的删除计划数量：' . $afterDraftDeletePlansCount, 'error');
        }
    }

    private function handelMsg(string $msg, string $type = 'info', $output = true)
    {
        if ($output) {
            if ('info' == $type) {
                $this->info($msg);
            } else {
                $this->error($msg);
            }
        }

        Helper::WriteLog('commodity-merge-pre-process-confirm-draft-delete-plans', $msg);
    }

    private function confirmPlan(CommodityPlan $plan)
    {
        if (CommodityPlan::STATE_DRAFT == $plan->state) {
            // 确认计划
            $plan->state = CommodityPlan::STATE_PROCESSING;
            // 确认时，把来源商品的 unique_commodity_id 更新为处理计划的 to_commodity_id
            $fromCommodity = $plan->fromCommodity;
            $fromCommodity->unique_commodity_id = $plan->to_commodity_id;
            $fromCommodity->save();
            $plan->save();
        }

        if (CommodityPlan::STATE_PROCESSING == $plan->state) {
            // 检测产品占用情况
            $checkManager = new CheckBuCommodityStatus($plan->from_commodity_id);
            // 如果有业务占据，把计划更新为「等待业务完成状态」
            if ($checkManager->checkAll()) {
                $plan->state = CommodityPlan::STATE_WAITING_FOR_BUSINESS_END;
                $plan->save();
            } else {
                // 没有业务占据则执行计划
                $plan->runMerge();
            }
        }
    }
}
