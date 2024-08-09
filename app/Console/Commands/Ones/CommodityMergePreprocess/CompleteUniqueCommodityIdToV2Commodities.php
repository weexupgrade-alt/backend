<?php

namespace App\Console\Commands\Ones\CommodityMergePreprocess;

use App\BulkCommodity;
use App\CommodityPlan;
use App\Helper;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\DB;

class CompleteUniqueCommodityIdToV2Commodities extends Command
{
    use ConfirmableTrait;

    protected $signature = 'ones:commodityMergePreprocess:complete-uniqueCommodityId-to-v2Commodities';
    protected $description = '为 v2_commodities 表补全唯一商品表 id';

    public function handle()
    {
        // 生产环境时会进行确认询问
        if (! $this->confirmToProceed()) {
            return;
        }

        $totalCountSql = <<<EOF
            SELECT COUNT(*) AS totalCount
            FROM commodity_plans cp
            LEFT JOIN v2_commodities v ON cp.from_commodity_id = v.id
            WHERE v.unique_commodity_id IS NULL
            AND cp.state in ('processed', 'processing', 'waiting_for_business_end');
        EOF;
        $beforeCount = DB::selectOne($totalCountSql)->totalcount;
        $this->handelMsg('补全之前有已处理、处理中、等待业务完成状态的处理计划 unique_commodity_id 为 null 的商品数量:' . $beforeCount);

        DB::transaction(function () {
            // 删除、修改、保留类型的计划 unique_commodity_id 等于自身 id
            // 已处理、处理中、等待业务完成状态
            $this->handelMsg('删除、修改、保留类型计划来源商品的 unique_commodity_id 更新为自身 id - 开始');
            DB::statement(<<<EOF
                UPDATE v2_commodities
                SET unique_commodity_id = cp.from_commodity_id
                FROM commodity_plans cp
                WHERE v2_commodities.id = cp.from_commodity_id
                AND cp.plan_type in ('delete', 'preserve', 'modify')
                AND cp.state in ('processed', 'processing', 'waiting_for_business_end')
                AND cp.deleted_at IS NULL;
            EOF);
            $this->handelMsg('删除、修改、保留类型计划来源商品的 unique_commodity_id 更新为自身 id - 完成');

            // 单独处理合并类型
            // 已处理、处理中、等待业务完成状态
            $this->handelMsg('合并类型计划来源商品的 unique_commodity_id 更新为计划的 to_commodity_id - 开始');
            CommodityPlan::query()
                ->where('plan_type', CommodityPlan::PLAN_TYPE_MERGE)
                ->whereIn('state', [
                    CommodityPlan::STATE_PROCESSED,
                    CommodityPlan::STATE_PROCESSING,
                    CommodityPlan::STATE_WAITING_FOR_BUSINESS_END,
                ])
                ->chunk(100, function ($commodityPlans) {
                    foreach ($commodityPlans as $commodityPlan) {
                        $fromCommodity = $commodityPlan->fromCommodity;
                        $toCommodity = $commodityPlan->toCommodity;

                        // 更新来源商品的 unique_commodity_id 为目标商品 id
                        $fromCommodity->unique_commodity_id = $toCommodity->id;
                        $fromCommodity->save();
                        $this->handelMsg($fromCommodity->id . ' - unique_commodity_id - update - to - ' . $toCommodity->id);

                        // 查询一对多合并新增的大宗商品如果有，更新 unique_commodity_id 为目标商品 id
                        $bulkCommodity = BulkCommodity::query()
                            ->where('SKU', $toCommodity->SKU)
                            ->where('barCode', $toCommodity->barCode)
                            ->where('user_id', $toCommodity->user_id)
                            ->whereNull('unique_commodity_id')
                            ->first();

                        if ($bulkCommodity) {
                            $bulkCommodity->unique_commodity_id = $toCommodity->id;
                            $bulkCommodity->save();
                            $this->handelMsg('bulkCommodity - ' . $fromCommodity->id . ' - unique_commodity_id - update - to - ' . $toCommodity->id);
                        }
                    }
                });
            $this->handelMsg('合并类型计划来源商品的 unique_commodity_id 更新为计划的 to_commodity_id - 完成');
        });

        // 检查是否还存在有已完成的计划但是 unique_commodity_id 为 null 的商品
        $afterCount = DB::selectOne($totalCountSql)->totalcount;
        $this->handelMsg('补全之后有已处理、处理中、等待业务完成状态的处理计划 unique_commodity_id 为 null 的商品数量:' . $afterCount);

        if (0 == $afterCount) {
            $this->handelMsg('不存在有已处理、处理中、等待业务完成状态的处理计划 unique_commodity_id 为 null 的商品');
        } else {
            $this->handelMsg('还存在有已处理、处理中、等待业务完成状态的处理计划 unique_commodity_id 为 null 的商品：' . $afterCount, 'error');
        }
    }

    private function handelMsg(string $msg, string $type = 'info')
    {
        if ('info' == $type) {
            $this->info($msg);
        } else {
            $this->error($msg);
        }

        Helper::WriteLog('commodity-merge-pre-process-complete-uniqueCommodityId-to-v2Commodities', $msg);
    }
}
