<?php

namespace App\Console\Commands\Ones\CommodityMergePreprocess;

use App\CommodityPlan;
use App\Helper;
use App\Services\CommodityMerge\BaseData;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\DB;

class ExecAllWaitingForEndPlansSkipBusinessCheck extends Command
{
    use ConfirmableTrait;

    protected $signature = 'ones:commodityMergePreprocess:exec-all-waiting-for-end-plans-skip-busines-check {--save=0} {--skipStatistic=0}';
    protected $description = '对「等待业务完成」的计划，跳过业务检查执行计划，并记录等待完成的业务';

    public function handle()
    {
        // 生产环境时会进行确认询问
        if (! $this->confirmToProceed()) {
            return;
        }

        $save = (int)$this->option('save');
        $skipStatistic = (int)$this->option('skipStatistic');
        if (1 == $save) {
            $this->handelMsg('保存数据');
        } else {
            $this->handelMsg('不保存数据');
        }

        // 限制使用4G内存
        ini_set('memory_limit', '4G');

        // 执行前未完成的处理计划数量
        $beforeUnprocessedPlansCount = DB::table('commodity_plans')
            ->whereIn('state', [
                CommodityPlan::STATE_PROCESSING,
                CommodityPlan::STATE_WAITING_FOR_BUSINESS_END,
            ])
            ->whereNull('deleted_at')
            ->count();
        $this->handelMsg('执行前未完成的处理计划数量：' . $beforeUnprocessedPlansCount);

        if (0 == $skipStatistic) {
            // 统计未完成的业务
            $this->handelMsg('开始统计未完成的业务');
            $csvData = '用户id,产品id,SKU,条码,合并计划id,合并计划类型,合并计划状态,阻塞业务,业务id,业务状态,业务创建时间' . PHP_EOL;
            file_put_contents(storage_path('blocked-business-of-plans.csv'), $csvData);

            $chunkNum = 200;
            $totalChunks = (int)ceil($beforeUnprocessedPlansCount / $chunkNum);
            $progressBar = $this->output->createProgressBar($totalChunks);
            $progressBar->start();

            $modelList = BaseData::getModelList();
            CommodityPlan::query()
                ->whereIn('state', [
                    CommodityPlan::STATE_PROCESSING,
                    CommodityPlan::STATE_WAITING_FOR_BUSINESS_END,
                ])
                ->chunkById($chunkNum, function ($plans) use (&$progressBar, &$modelList) {
                    foreach ($plans as $plan) {
                        $this->handelMsg("开始统计计划： {$plan->id} 未完成的业务");
                        // 同步查询
                        $results = BaseData::queryData($modelList, $plan->from_commodity_id);
                        // 清除查询为空的数据
                        foreach ($results as $modelName => $result) {
                            if (count($result) == 0) {
                                unset($results[$modelName]);
                            }
                        }

                        if (!empty($results)) {
                            $index = 0;
                            foreach ($results as $modelName => $result) {
                                foreach ($result as $result1) {
                                    if ($index == 0) {
                                        $csvData = $plan->user_id . ',' . $plan->from_commodity_id . "\t," . $plan->fromCommodity->SKU . ',' . $plan->fromCommodity->barCode . "\t," . $plan->id . "\t," . $plan->plan_type . ',' . $plan->state . ',' . $result1['modelName'] . ',' . $result1['modelId'] . "\t," . $result1['state'] . ',' . $result1['createdAt'] . PHP_EOL;
                                    } else {
                                        $csvData = ',,,,,,,' . $result1['modelName'] . ',' . $result1['modelId'] . "\t," . $result1['state'] . ',' . $result1['createdAt'] . PHP_EOL;
                                    }
                                    file_put_contents(storage_path('blocked-business-of-plans.csv'), $csvData, FILE_APPEND);
                                    $index++;
                                }
                            }
                        }
                    }
                    $progressBar->advance();
                    gc_collect_cycles(); // 处理每个块后清理内存
                });
            $progressBar->finish();
            $this->handelMsg('未完成的业务统计完成');
        }

        // 执行计划
        $chunkNum = 100;
        $totalChunks = (int)ceil($beforeUnprocessedPlansCount / $chunkNum);
        $progressBar2 = $this->output->createProgressBar($totalChunks);
        $progressBar2->start();

        CommodityPlan::query()
            ->whereIn('state', [
                CommodityPlan::STATE_PROCESSING,
                CommodityPlan::STATE_WAITING_FOR_BUSINESS_END,
            ])
            ->chunkById($chunkNum, function ($plans) use (&$progressBar2, $save) {
                $groups = $plans->groupBy('to_commodity_id');
                foreach ($groups as $toCommodityId => $groupPlans) {
                    foreach ($groupPlans as $plan) {
                        // 先把计划更新为处理中状态
                        $this->handelMsg("计划： {$plan->id} 更新为 processing 状态");
                        if (1 == $save) {
                            $plan->state = CommodityPlan::STATE_PROCESSING;
                            $plan->save();
                        }
                    }
                    // 只执行分组的第一个计划
                    $this->handelMsg("执行 toCommodityId 为： {$toCommodityId} 的第一个计划： {$groupPlans[0]->id}");
                    if (1 == $save) {
                        $groupPlans[0]->refresh();
                        if (CommodityPlan::STATE_PROCESSING == $groupPlans[0]->state) {
                            $groupPlans[0]->runMerge();
                        }
                    }
                }
                $progressBar2->advance();
                gc_collect_cycles(); // 处理每个块后清理内存
            });

        // 执行后未完成的处理计划数量：
        $afterUnprocessedPlansCount = DB::table('commodity_plans')
            ->whereIn('state', [
                CommodityPlan::STATE_PROCESSING,
                CommodityPlan::STATE_WAITING_FOR_BUSINESS_END,
            ])
            ->whereNull('deleted_at')
            ->count();
        $this->handelMsg('执行后未完成的处理计划数量：' . $afterUnprocessedPlansCount);

        $progressBar2->finish();
        if (0 == $afterUnprocessedPlansCount) {
            $this->handelMsg('所有未完成的处理计划执行完成');
        } else {
            $this->handelMsg('未能执行的的未完成处理计划数量：' . $afterUnprocessedPlansCount, 'error');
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

        Helper::WriteLog('commodity-merge-pre-process-exec-all-waiting-for-end-plans-skip-busines-check', $msg);
    }
}
