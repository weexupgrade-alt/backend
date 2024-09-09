<?php

namespace App\Console\Commands\Ones\CommodityMergePreprocess;

use App\CommodityPlan;
use App\Helper;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\DB;

class ConfirmDraftDeletePlans extends Command
{
    use ConfirmableTrait;

    protected $signature = 'ones:commodityMergePreprocess:confirm-draft-plans {--save=0}';
    protected $description = '确认草稿状态的处理计划';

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

        // 确认前草稿状态的处理计划总数
        $beforeDraftDeletePlansCount = DB::table('commodity_plans')
            ->where('state', CommodityPlan::STATE_DRAFT)
            ->count();
        $this->handelMsg('确认前草稿状态的处理计划数量：' . $beforeDraftDeletePlansCount);

        $chunkNum = 200;
        $totalChunks = (int)ceil($beforeDraftDeletePlansCount / $chunkNum);
        $progressBar = $this->output->createProgressBar($totalChunks);
        $progressBar->start();

        // 统计启用客户草稿状态的处理计划
        CommodityPlan::query()
            ->where('state', CommodityPlan::STATE_DRAFT)
            ->chunkById($chunkNum, function ($plans) use ($progressBar, $save) {
                foreach ($plans as $plan) {
                    $this->handelMsg('确认计划：' . $plan->id);
                    if (1 == $save) {
                        $plan->confirm();
                    }
                }
                $progressBar->advance();
            });

        // 确认后草稿状态的处理计划总数
        $afterDraftDeletePlansCount = DB::table('commodity_plans')
            ->where('state', CommodityPlan::STATE_DRAFT)
            ->count();
        $this->handelMsg('确认后草稿状态的处理计划数量：' . $afterDraftDeletePlansCount);

        $progressBar->finish();
        if (0 == $afterDraftDeletePlansCount) {
            $this->handelMsg('所有草稿状态的处理计划确认完成');
        } else {
            $this->handelMsg('未能确认的草稿状态的处理计划数量：' . $afterDraftDeletePlansCount, 'error');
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

        Helper::WriteLog('commodity-merge-pre-process-confirm-draft-plans', $msg);
    }
}
