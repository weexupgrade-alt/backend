<?php

namespace App\Console\Commands\Sys\CommodityMerge;

use App\Commodity;
use App\CommodityPlan;
use App\Services\DataType\Scopes\DataTypeScope;
use App\Services\Notify\Feishu;
use App\UniqueCommodity;
use Illuminate\Console\Command;

class CheckMergeResult2 extends Command
{
    protected $signature = "sys:commodity-merge:check-merge-result2 {--sendFeishu=0}";

    protected $description = '检查产品合并结果，保证结果的可用性';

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

        // 检查结果
        $result = [
            '** 【产品预合并最终结果可用性检测2】 **'
        ];

        $this->info('开始执行唯一产品相关检查');
        $typeResult = $this->typeCheck($commodity, $commodityPlan, $uniqueCommodity);
        $result = array_merge($result, $typeResult);
        $this->info('唯一产品相关检查执行完毕');

        if (count($result) > 1) {
            // 出现错误了
            $errMsg = implode(PHP_EOL, $result);

            if ($this->isFeishu == 1) {
                Feishu::sendNotifyText($errMsg, Feishu::LEVEL_ERROR);
            } else {
                print_r($result);
            }
        }
    }

    /**
     * 查询唯一产品表对应的合并计划结果是否有效
     * @return array
     */
    public function typeCheck($commodity, $commodityPlan, $uniqueCommodity)
    {
        $errorLog = [];
//        $commodityPlanForState = $commodityPlan->groupBy('state');
        $commodityPlanForType = $commodityPlan->groupBy('plan_type');
        $commodityPlanForToId = $commodityPlan->groupBy('to_commodity_id');
        $commodityForId = $commodity->groupBy('id');
        $commodityForSKU = $commodity->groupBy('SKU');

        $this->info('第一步');
        //   4. 修改：已处理的修改计划，v2_commodities 中存在的产品，不能同时与产品计划中的 from_SKU 和 from_barCode相同
        $commodityPlanForType[CommodityPlan::PLAN_TYPE_MODIFY]
            ->groupBy('state')[CommodityPlan::STATE_PROCESSED]
            ->each(function ($item) use (&$errorLog, $commodityForId) {
                if (is_null($item->from_SKU) || is_null($item->from_barCode) || !$item->from_SKU || !$item->from_barCode) {
                    return;
                }
                // 去查找 v2_commodities 表中存在的产品
                $com = $commodityForId[$item->from_commodity_id]->first();
                if (!$com) {
                    $errorLog[] = vsprintf("合并计划表：%s, 没有找到对应v2产品表", [
                        $item->id
                    ]);
                    return;
                }
                if ($com->SKU === $item->from_SKU && $com->barCode === $item->from_barCode) {
                    $errorLog[] = vsprintf("合并计划表：%s, 对应v2产品表的产品SKU 和 barCode 和修改之前一样", [
                        $item->id
                    ]);
                }
            });

        $this->info('第二步');
        // 从唯一产品表回查合并计划：保留
        //  2. 保留：唯一产品表中保留的数据，必定可以在合并计划的to_commodity_id中找到，并且仅有一个，合并计划的 from_commodity_id 必定可以找到 v2_产品表中的数据
        $uniqueCommodity->each(function ($unique) use (&$errorLog, $commodityPlanForToId, $commodityForId) {
            // 去查询对应合并计划
            if (empty($commodityPlanForToId[$unique->id])) {
                return;
            }
            $plan = $commodityPlanForToId[$unique->id]
                ->filter(function ($p) {
                    return $p->plan_type == CommodityPlan::PLAN_TYPE_PRESERVE && $p->state == CommodityPlan::STATE_PROCESSED;
                });
            if ($plan->count() > 1) {
                $errorLog[] = vsprintf("唯一产品：%s，在合并计划表中存在多个保留数据", [$unique->id]);
                return;
            }
            if ($plan->count() <= 0) {
                // 此唯一产品不是保留计划产生的，不用检查
                return;
            }
            // 走到这里说明当前唯一产品是保留产生的
            $com = $commodityForId[$plan->first()->from_commodity_id]->first();
            if (!$com) {
                $errorLog[] = vsprintf("唯一产品：%s，合并计划：%s，在合并计划表中查询不到from_commodity_id 对应的v2产品", [$unique->id, $plan->first()->id]);
            }
        });

        $this->info('第三步');
        // 合并， 一对一
        // 1. 一对一合并的两个合并计划对应的 from_commodity_id 对应的产品 SKU 和 barCode 应该一致，其余所有属性都应该相同
        // 2. 一对一合并之后，对应的SKU 应该在大宗小包中各存在一个
        $uniqueCommodity->each(function ($unique) use (&$errorLog, $commodityPlanForToId, $commodityForId, $commodityForSKU) {
            if (empty($commodityPlanForToId[$unique->id])) {
                return;
            }
            // 去查询对应合并计划
            $plan = $commodityPlanForToId[$unique->id]
                ->filter(function ($p) {
                    return $p->plan_type == CommodityPlan::PLAN_TYPE_MERGE && $p->state == CommodityPlan::STATE_PROCESSED;
                });
            if ($plan->count() == 0) {
                return;
            }
            if ($plan->count() == 1) {
                $errorLog[] = vsprintf("唯一产品表：%s，合并计划类型为合并，但是 to_commodity_id 在合并表中小于二条", [$unique->id]);
                return;
            }
            if ($plan->count() != 2) {
                // 可能是一对多合并，跳过
                return;
            }
            // 到这里还不一定是一对一合并，可能是两个大宗产品在合并看一眼对应的两个产品
            $mergeCommodities = collect();
            $plan->pluck('from_commodity_id')->unique()->each(function ($id) use (&$mergeCommodities, $commodityForId) {
                $mergeCommodities->push($commodityForId[$id]->first());
            });

            if ($mergeCommodities->pluck('data_type')->unique()->count() == 1) {
                // data_type 相同说明是两个大宗进行了合并
                return;
            }
            // 从这里去验证一下两个产品属性是否相同，
            $mergeCommoditiesGet = array_values($mergeCommodities->toArray());
            $merge1 = $mergeCommoditiesGet[0];
            $merge2 = $mergeCommoditiesGet[1];
            if (!CheckMergeResult::checkCommoditySame(collect($merge1), collect($merge2))) {
                if (is_null($unique->deleted_at)) {
                    $errorLog[] = vsprintf("唯一产品：%s，一对一合并，通过合并修改计划，在v2产品表能查询出来的两个产品数据属性不同", [$unique->id]);
                    return;
                }
            }
            if (!CheckMergeResult::checkCommoditySame(collect($merge2), $unique)) {
                $skipIds = [
                    663673145064034304, 663673038679707648, 663674896961900544
                ];
                if (!in_array($unique->id, $skipIds)) {
                    if (is_null($unique->deleted_at)) {
                        $errorLog[] = vsprintf("唯一产品：%s，一对一合并，通过合并修改计划，在v2产品表能查询出来的产品数据和唯一产品属性不同", [$unique->id]);
                    }
                }
            }

            // 到这里，就是一对一合并了， 先看一眼，唯一产品表的SKU 在 V2 产品表里面是否只存在两个产品，去除删除的产品
            $skuCommodity = $commodityForSKU[$unique->SKU]->filter(function ($c) {
                return is_null($c->deleted_at);
            });
            if ($skuCommodity->count() != 2) {
                $errorLog[] = vsprintf("唯一产品：%s，一对一合并，对应SKU：%s，在v2产品表能查询出来多个未删除的产品数据", [$unique->id, $unique->SKU]);
                return;
            }
            $skuCommodities = array_values($skuCommodity->toArray());
            $sku1 = $skuCommodities[0];
            $sku2 = $skuCommodities[1];
            if (!CheckMergeResult::checkCommoditySame(collect($sku2), collect($sku1))) {
                if (is_null($unique->deleted_at)) {
                    $errorLog[] = vsprintf("唯一产品：%s，一对一合并，对应SKU：%s，在v2产品表能查询出来的两个产品数据属性不同", [$unique->id, $unique->SKU]);
                    return;
                }
            }
            if (!CheckMergeResult::checkCommoditySame(collect($sku2), $unique)) {
                $skipSku = [
                    "DOCKCASEMBP15-CO-10",
                    "DOCKCASEMBP15-BR-10",
                    "DOCKCASEMBP15-R-10"
                ];
                if (!in_array($unique->SKU, $skipSku)) {
                    if (is_null($unique->deleted_at)) {
                        $errorLog[] = vsprintf("唯一产品：%s，一对一合并，对应SKU：%s，在v2产品表能查询出来的产品数据和唯一产品属性不同", [$unique->id, $unique->SKU]);
                    }
                }
            }
        });

        $this->info('第四步');
        // 一对多
        $uniqueCommodity->each(function ($unique) use (&$errorLog, $commodityPlanForToId, $commodityForId, $commodityForSKU) {
            if (empty($commodityPlanForToId[$unique->id])) {
                return;
            }
            $plans = $commodityPlanForToId[$unique->id]
                ->filter(function ($plan) {
                    return $plan->plan_type == CommodityPlan::PLAN_TYPE_MERGE && $plan->state == CommodityPlan::STATE_PROCESSED;
                });
            if ($plans->count() < 2) {
                // 不属于一对多，跳过
                return;
            }
            // 两个的话 有可能是一对一合并，排除一下
            if ($plans->count() == 2) {
                // 查询出来对应的两个产品
                $commoditiesDataType = collect();
                $plans->pluck('from_commodity_id')->unique()->each(function ($id) use (&$commoditiesDataType, $commodityForId) {
                    $commoditiesDataType->push($commodityForId[$id]->first());
                });
                $commoditiesDataType = $commoditiesDataType->pluck('data_type')
                    ->unique()
                    ->toArray();
                $commoditiesDataType = array_values($commoditiesDataType);

                /** @psalm-suppress TypeDoesNotContainType  */
                if (count($commoditiesDataType) == 2 || $commoditiesDataType[0] == 'commodity') {
                    // 有两个 data_type 或者 data_type 为 commodity 说明是一对一合并
                    return;
                }
            }

            // 接下来的就是一对多合并了
            // 4. 一对多合并之后，对应的SKU 应该在大宗小包中仅各存在一个
            $commoditiesCount = $commodityForSKU[$unique->SKU]
                ->filter(function ($c) {
                    return is_null($c->deleted_at);
                });
            if ($commoditiesCount->count() != 2) {
//                $errorLog[] = vsprintf("唯一产品：%s，对应SKU：%s，走的是一对多合并计划，但是在v2产品表能查询出来不是两个未删除的产品数据", [$unique->id, $unique->SKU]);
                return;
            }
            // 走到这里必定两个，查看这两个产品属性是否一致
            $commodities = array_values($commoditiesCount->toArray());
            $c1 = $commodities[0];
            $c2 = $commodities[1];
            if (!CheckMergeResult::checkCommoditySame(collect($c1), collect($c2))) {
                $errorLog[] = vsprintf("唯一产品：%s，对应SKU：%s，走的是一对多合并计划，通过SKU在v2产品表能查询出来的两个产品数据属性不同", [$unique->id, $unique->SKU]);
                return;
            }

            // 3. 由于小包是互换ID，所以小包 from_commodity_id  在 v2_commodities 中依然存在
            $commodityAll = collect();
            $plans->pluck('from_commodity_id')->unique()->each(function ($id) use (&$commodityAll, $commodityForId) {
                $commodityAll->push($commodityForId[$id]->first());
            });

            $smallCommodity = $commodityAll->filter(function ($c) {
                return $c->data_type == 'commodity' && is_null($c->deleted_at);
            })->first();
//            if (!$smallCommodity) {
//                $errorLog[] = vsprintf("唯一产品：%s，对应SKU：%s，走的是一对多合并计划，从产品合并计划内没有在v2产品表中找到小包对应的产品数据", [$unique->id, $unique->SKU]);
//            }

            // 1. 一对多合并后，大宗产品进行了合并，所以产品计划表中 from_commodity_id 对应的 产品表中的数据应该被软删了
            $bulkCommodity = $commodityAll->filter(function ($c) {
                return $c->data_type == 'bulk_commodity' && is_null($c->deleted_at);
            })->first();
            if ($bulkCommodity) {
                $errorLog[] = vsprintf("v2产品表大宗产品：%s，走的是一对多合并计划，应该被删除，现在却是正常状态", [$bulkCommodity->id]);
            }
        });

        return $errorLog;
    }
}
