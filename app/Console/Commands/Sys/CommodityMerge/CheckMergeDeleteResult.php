<?php

namespace App\Console\Commands\Sys\CommodityMerge;

use App\BulkCommodity;
use App\Commodity;
use App\CommodityPlan;
use App\Services\CommodityMerge\CheckBuCommodityStatus;
use App\Services\DataType\Scopes\DataTypeScope;
use App\Services\Notify\Feishu;
use App\UniqueCommodity;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CheckMergeDeleteResult extends Command
{
    protected $signature = "sys:commodity-merge:check-merge-delete-result {--sendFeishu=0}";

    protected $description = '检查产品合并结果，检查删除结果的可用性';

    public $isFeishu = 0;

    public function handle()
    {
        $this->isFeishu = $this->option('sendFeishu');

        // 首先给所有需要验证的数据拿出来
        // 产品表
        $commodity = Commodity::query()
            ->withoutGlobalScope(DataTypeScope::class)
            ->withTrashed()
            ->setEagerLoads([]) // 什么都不加载，节约性能
            ->get();
        $this->info('commodity 表数据查找完毕');
        // 合并计划表
        $commodityPlan = CommodityPlan::query()
            ->withTrashed()
            ->setEagerLoads([]) // 什么都不加载，节约性能
            ->get();
        $this->info('commodityPlan 表数据查找完毕');
        // 唯一产品表
        $uniqueCommodity = UniqueCommodity::query()
            ->withTrashed()
            ->setEagerLoads([]) // 什么都不加载，节约性能
            ->get();
        $this->info('uniqueCommodity 表数据查找完毕');

        $this->info('开始执行删除计划相关检查');
        // 检查结果
        $result = [
            '** 【产品预合并删除计划结果可用性检测】 **'
        ];

        $commodityPlanForToIdMap = $commodityPlan->groupBy('to_commodity_id');
        $commodityForId = $commodity->groupBy('id');

        $this->info('开始进行基础检查');
        // 直接开始来检测
        // 首先拿到所有已经被删除的产品ID
        $commodityIds = [];
        $uniqueCommodity->each(function ($unique) use (&$commodityIds, &$result, $commodityPlanForToIdMap, $commodityForId) {
            /** @var Commodity|BulkCommodity|UniqueCommodity|null|mixed $unique */
            if (empty($commodityPlanForToIdMap[$unique->id])) {
                return;
            }
            // 去查询计划表
            $plan = $commodityPlanForToIdMap[$unique->id]
                ->filter(function ($cp) {
                    return $cp->plan_type == CommodityPlan::PLAN_TYPE_DELETE && $cp->state == CommodityPlan::STATE_PROCESSED;
                })->first();
//            // 不是删除计划 直接跳过
            if (!$plan) {
                return;
            }

            // 拿取对应 v2产品
            $deleteCommodity = $commodityForId[$plan->from_commodity_id]->first();
            if (!$deleteCommodity) {
                $result[] = vsprintf("产品计划表：%s，走的删除计划，from_commodity_id 找不到对应v2产品", [$plan->id]);
                return;
            }
            // 现在 唯一产品 和 v2 产品 应该是被删除状态
            /** @var Commodity|BulkCommodity|UniqueCommodity|null|mixed $unique */
            /** @psalm-suppress UndefinedMagicPropertyFetch */
            if (is_null($deleteCommodity->deleted_at) || is_null($unique->deleted_at)) {
                $result[] = vsprintf("唯一产品表：%s，v2产品表：%s，走的删除计划，但是有一方现在状态是未删除", [$plan->id, $deleteCommodity->id]);
                return;
            }

            // 删除产品的id 给记录下了
            $commodityIds[] = $deleteCommodity->id;
        });

        $this->info('开始库存检查');
        // 查看这些删除的产品 是否有库存
        $storageCommodities = DB::table('v2_warehouses_storage_box_commodities')
            ->whereIn('commodity_id', $commodityIds)
            ->where('mounted_count', '>', 0)
            ->whereNull('deleted_at')
            ->get();
        $storageCommodities->each(function ($sc) use (&$result) {
            $result[] = vsprintf("仓库：%s，储位箱子物品表：%s，产品ID：%s，已删除产品依然存在库存", [
                $sc->warehouse_id,
                $sc->id,
                $sc->commodity_id,
            ]);
        });

        $this->info('开始进行业务检查');
        // 查看这些被删除的产品是否还有业务占用
        foreach ($commodityIds as $deleteId) {
            $check = new CheckBuCommodityStatus($deleteId);
            // 不走飞书推送
            $check->setNotFeishu();
            if ($check->checkAll()) {
                // 有未完成业务存在, 记录一下
                $result[] = vsprintf("v2产品：%s，走的删除计划，但是有未完成的业务", [$deleteId]);
                $result = array_merge($result, $check->log);
            }
        }

        if (count($result) > 1) {
            $errMsg = implode(PHP_EOL, $result);

            if ($this->isFeishu == 1) {
                Feishu::sendNotifyText($errMsg);
            } else {
                print_r($result);
            }
        }
    }
}
