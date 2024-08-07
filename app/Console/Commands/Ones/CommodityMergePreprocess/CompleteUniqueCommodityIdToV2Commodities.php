<?php

namespace App\Console\Commands\Ones\CommodityMergePreprocess;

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
            WHERE v.unique_commodity_id IS NULL;
        EOF;
        $beforeCount = DB::selectOne($totalCountSql)->totalcount;
        $this->handelMsg('补全之前有已完成处理计划 unique_commodity_id 为 null 的商品数量:' . $beforeCount);

        DB::transaction(function () {
            // Step 1: 批量补齐为创建了计划的商品补齐 unique_commodity_id
            DB::statement(<<<EOF
                UPDATE v2_commodities
                SET unique_commodity_id = cp.to_commodity_id
                FROM commodity_plans cp
                WHERE v2_commodities.id = cp.from_commodity_id
                AND cp.state = 'processed'
                AND cp.deleted_at IS NULL;
            EOF);
            $this->handelMsg('补全成功');

            // Step 2: 查询「merge/合并」类型的已完成的计划，按照 from_SKU 筛选 unique_commodity_id 为 null 的商品，将其 unique_commodity_id 补齐为计划的 to_commodity_id
            DB::statement(<<<EOF
                -- 查询符合条件的 commodity_plans 记录
                WITH processed_plans AS (
                    SELECT cp.to_commodity_id, cp."from_SKU"
                    FROM commodity_plans cp
                    WHERE cp.plan_type = 'merge'
                    AND cp.state = 'processed'
                    AND cp.deleted_at IS NULL
                )
                -- 更新 v2_commodities 表中 unique_commodity_id 为 null 的记录
                UPDATE v2_commodities v
                SET unique_commodity_id = pp.to_commodity_id
                FROM processed_plans pp
                WHERE v.unique_commodity_id IS NULL
                AND v."SKU" = pp."from_SKU";
            EOF);
        });

        // Step 2: 检查是否还存在有已完成的计划但是 unique_commodity_id 为 null 的商品
        $afterCount = DB::selectOne($totalCountSql)->totalcount;
        $this->handelMsg('补全之后有已完成处理计划 unique_commodity_id 为 null 的商品数量:' . $afterCount);

        if (0 == $afterCount) {
            $this->handelMsg('不存在有已完成处理计划 unique_commodity_id 为 null 的商品');
        } else {
            $this->handelMsg('还存在有已完成处理计划 unique_commodity_id 为 null 的商品：' . $afterCount, 'error');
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
