<?php

namespace App\Console\Commands\Ones\CommodityMergePreprocess;

use App\CommodityPlan;
use App\Helper;
use App\Services\CommodityMerge\CheckBuCommodityStatus;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\DB;

/**
 * @deprecated
 * 此脚本废弃不能运行，需要运行类似的功能，重新写脚本，原因如下
 * 此脚本中一部分的写死的表名已经进行了改名，
 * 直接替换会乱了此脚本要表达的意思，
 * 所以此脚本中写死的表明不进行替换
 */
class DeleteCommoditiesWhichUserIsDisabled extends Command
{
    use ConfirmableTrait;

    protected $signature = 'ones:commodityMergePreprocess:delete-commodities-which-user-is-disabled {--save=0}';
    protected $description = '删除已禁用用户的产品，所有禁用客户的所有产品，不管之前是否走过保留计划，一律视为未预处理产品，走「删除计划」';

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

        //限制使用6G内存
        ini_set('memory_limit', '6G');

        // 已禁用用户总数
        $disabledUsersCount = DB::table('users')
            ->where('state', 'disabled')
            ->count();
        $this->handelMsg('需要处理的客户数量：' . $disabledUsersCount);

        $chunkNum = 200;
        $totalChunks = (int)ceil($disabledUsersCount / $chunkNum);
        $progressBar = $this->output->createProgressBar($totalChunks);
        $progressBar->start();

        // 统计异常客户
        $errorUsers = [];
        DB::table('users')->where('state', 'disabled')
            ->chunkById($chunkNum, function ($users) use ($progressBar, $save, &$errorUsers) {
                foreach ($users as $user) {
                    $userId = $user->id;
                    $this->handelMsg("{$userId} 客户开始处理");

                    // 查询客户删除类型的产品处理计划数是否和产品总数相等
                    $commoditiesCount = DB::table('v2_commodities')
                        ->where('user_id', $userId)
                        ->count();
                    $this->handelMsg("{$userId} 产品数量：{$commoditiesCount}");

                    $deleteCommodityPlansCount = DB::table('commodity_plans')
                        ->where('plan_type', CommodityPlan::PLAN_TYPE_DELETE)
                        ->where('user_id', $userId)
                        ->count();
                    $this->handelMsg("{$userId} 删除计划数量：{$deleteCommodityPlansCount}");

                    // 所有产品已创建删除计划
                    if ($commoditiesCount == $deleteCommodityPlansCount) {
                        $this->handelMsg("{$userId} 产品数量：{$commoditiesCount}，删除计划数量：{$deleteCommodityPlansCount} 相等，无需创建处理计划");
                        $needCreatePlan = false;
                    } else {
                        $needCreatePlan = true;
                    }

                    DB::transaction(function () use ($userId, $save, $needCreatePlan) {
                        if ($needCreatePlan) {
                            // 清空该客户的唯一产品表
                            $this->handelMsg("{$userId} 清空该客户的唯一产品表");
                            if (1 == $save) {
                                DB::statement(<<<EOF
                                    DELETE FROM unique_commodities WHERE user_id = {$userId};
                                EOF);
                            }

                            // 清空该客户 v2 产品表的 unique_commodity_id 字段
                            $this->handelMsg("{$userId} 清空该客户 v2 产品表的 unique_commodity_id 字段");
                            if (1 == $save) {
                                DB::statement(<<<EOF
                                    UPDATE v2_commodities SET unique_commodity_id = NULL
                                    WHERE user_id = {$userId}
                                EOF);
                            }

                            // 清空该客户的产品处理计划表
                            $this->handelMsg("{$userId} 清空该客户的产品处理计划表");
                            if (1 == $save) {
                                DB::statement(<<<EOF
                                    DELETE FROM commodity_plans WHERE user_id = {$userId};
                                EOF);
                            }

                            // 给该客户的所有产品创建删除类型，状态为 draft 的产品处理计划
                            $this->handelMsg("{$userId} 给该客户的所有产品创建删除类型的产品处理计划");
                            if (1 == $save) {
                                DB::statement(<<<EOF
                                    INSERT INTO commodity_plans (user_id, from_commodity_id, to_commodity_id, plan_type, state, "from_SKU", "from_barCode", created_at, updated_at)
                                    SELECT
                                        vc.user_id,
                                        vc.id AS from_commodity_id,
                                        vc.id AS to_commodity_id,
                                        'delete' AS plan_type,
                                        'draft' AS state,
                                        vc."SKU" AS "from_SKU",
                                        vc."barCode" AS "from_barCode",
                                        NOW() AS created_at,
                                        NOW() AS updated_at
                                    FROM
                                        v2_commodities vc
                                    WHERE
                                        vc.user_id = {$userId}
                                EOF);
                            }
                        }

                        // 对该客户的所有处理计划进行确认操作
                        $this->handelMsg("{$userId} 对该客户的所有处理计划进行确认操作");
                        CommodityPlan::query()
                            ->where('user_id', $userId)
                            ->whereIn('state', [
                                CommodityPlan::STATE_DRAFT,
                                CommodityPlan::STATE_PROCESSING,
                            ])
                            ->chunkById(100, function ($commodityPlans) use ($userId, $save) {
                                foreach ($commodityPlans as $commodityPlan) {
                                    $this->handelMsg("{$userId} 确认产品处理计划：{$commodityPlan->id}，产品 id：{$commodityPlan->from_commodity_id}", 'info', false);
                                    if (1 == $save) {
                                        $this->confirmPlan($commodityPlan);
                                    }
                                }
                            });
                    });

                    // 校验客户删除类型的产品处理计划数是否和产品总数相等
                    $commoditiesCount = DB::table('v2_commodities')
                        ->where('user_id', $userId)
                        ->count();
                    $this->handelMsg("处理后 {$userId} 产品数量：{$commoditiesCount}");

                    $deleteCommodityPlansCount = DB::table('commodity_plans')
                        ->where('plan_type', CommodityPlan::PLAN_TYPE_DELETE)
                        ->where('user_id', $userId)
                        ->count();
                    $this->handelMsg("处理后 {$userId} 删除计划数量：{$deleteCommodityPlansCount}");

                    // 所有产品已创建删除计划
                    if ($commoditiesCount == $deleteCommodityPlansCount) {
                        $this->handelMsg("处理后 {$userId} 产品数量：{$commoditiesCount}，删除计划数量：{$deleteCommodityPlansCount} 相等");
                    } else {
                        $errorUsers[$userId] = [
                            'commoditiesCount' => $commoditiesCount,
                            'deleteCommodityPlansCount' => $deleteCommodityPlansCount,
                        ];
                        $this->handelMsg("处理后 {$userId} 产品数量：{$commoditiesCount}，删除计划数量：{$deleteCommodityPlansCount} 不相等", 'error');
                    }
                    $this->handelMsg("{$userId} 客户处理完成");
                }
                $progressBar->advance();
                gc_collect_cycles(); // 处理每个块后清理内存
            });

        $progressBar->finish();
        $this->handelMsg('errorUsers:' . json_encode($errorUsers));
        $this->handelMsg('所有客户处理完成');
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

        Helper::WriteLog('commodity-merge-pre-process-delete-commodities-which-user-is-disabled', $msg);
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
