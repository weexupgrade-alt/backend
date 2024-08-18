<?php

namespace App\Console\Commands\Ones\CommodityMergePreprocess;

use App\Commodity;
use App\CommodityPlan;
use App\Helper;
use App\Services\DataType\Scopes\DataTypeScope;
use App\UniqueCommodity;
use Illuminate\Console\Command;
use Illuminate\Console\ConfirmableTrait;
use Illuminate\Support\Facades\DB;

class InitDiffUserSameSKUCommodities extends Command
{
    use ConfirmableTrait;

    protected $signature = 'ones:commodityMergePreprocess:init-diff-user-same-sku-commodities {--save=0}';
    protected $description = '初始化不同用户 SKU 重复的产品预处理数据';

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

        //限制使用4G内存
        ini_set('memory_limit', '4G');

        $commodities = DB::table('v2_commodities')
            ->whereRaw(<<<EOF
                (
                    "SKU" IN (
                        SELECT "SKU"
                        FROM "v2_commodities" vc1
                        WHERE vc1.deleted_at IS NULL
                        GROUP BY "SKU"
                        HAVING COUNT(DISTINCT vc1.user_id) > 1
                    )
                )
            EOF)
            // ->whereNotNull('unique_commodity_id')
            ->whereNull('deleted_at')
            ->orderByRaw('"SKU" desc, created_at asc, user_id desc')
            ->get();

        $commoditiesGroupSku = $commodities->groupBy('SKU');
        $this->handelMsg('需要处理的 SKU 数量：' . count($commoditiesGroupSku));

        $totalChunks = (int)ceil($commoditiesGroupSku->count() / 100);
        $progressBar = $this->output->createProgressBar($totalChunks);

        $notPreservePlans = [
            'delete' => [],
            'merge' => [],
            'modify' => [],
        ];
        $commoditiesGroupSku->chunk(100)->each(function ($skus) use ($save, $progressBar, &$notPreservePlans) {
            $subProgressBar = $this->output->createProgressBar(count($skus));
            $subProgressBar->start();
            foreach ($skus as $skuKey => $sku) {
                DB::transaction(function () use ($save, $skuKey, &$notPreservePlans) {
                    $this->handelMsg('开始处理 SKU ：' . $skuKey);
                    $duplCommodities = Commodity::query()
                        ->withoutGlobalScope(DataTypeScope::class)
                        ->with([
                            'commodityPlan',
                            'commodityPlan.toCommodity',
                        ])
                        ->where('SKU', $skuKey)
                        ->orderBy('created_at', 'asc')
                        ->get();

                    $commoditiesGroupedByUser = $duplCommodities->groupBy('user_id');
                    $createPlan = true;
                    foreach ($commoditiesGroupedByUser as $group) {
                        if ($group->count() > 1) {
                            $createPlan = false;
                            break;
                        }
                    }

                    $this->handelMsg('产品数量：' . $duplCommodities->count());

                    // 需要创建保留计划的的产品
                    $commodityToCreatePlan = null;

                    /** @var Commodity $duplCommodity */
                    foreach ($duplCommodities as $key => $duplCommodity) {
                        $this->handelMsg('开始处理产品：' . $duplCommodity->id . ' - 创建时间 - ' . $duplCommodity->created_at . ' - 用户id - ' . $duplCommodity->user_id);
                        $commodityPlan = $duplCommodity->commodityPlan;
                        // 有保留计划
                        if ($commodityPlan && CommodityPlan::PLAN_TYPE_PRESERVE == $commodityPlan->plan_type) {
                            // 不是最早创建的产品，直接硬删保留计划及唯一产品
                            if (0 != $key) {
                                $this->handelMsg('产品：' . $duplCommodity->id . ' - 计划 - ' . $commodityPlan->id . ' - 非最早创建的商品 - 直接硬删');
                                if (1 == $save) {
                                    $duplCommodity->unique_commodity_id = null;
                                    $duplCommodity->save();
                                    $commodityPlan->toCommodity->forceDelete();
                                    $commodityPlan->forceDelete();
                                }
                            } else {
                                if ($createPlan) {
                                    $this->handelMsg('产品：' . $duplCommodity->id . ' - 计划 - ' . $commodityPlan->id . ' - 最早创建的商品 - 每个用户只有一个 - 不做处理');
                                }
                            }
                        } elseif ($commodityPlan && CommodityPlan::PLAN_TYPE_PRESERVE != $commodityPlan->plan_type) {
                            // 非保留类型的计划，记录下来
                            $notPreservePlans[$commodityPlan->plan_type][$skuKey][] = $commodityPlan->id;
                            $this->handelMsg('产品：' . $duplCommodity->id . ' - 计划 - ' . $commodityPlan->id . ' - 为非保留计划 ' . $commodityPlan->plan_type . ' - 不做处理');
                        } else {
                            // 没有保留计划，最早创建的商品，一个用户只有一个，创建保留计划
                            if (0 == $key && $createPlan) {
                                // 判断这个 SKU 是否存在一个用户有多个的情况，没有就创建保留计划
                                $this->handelMsg('产品：' . $duplCommodity->id . ' - 最早创建的商品 - 没有保留计划 - 创建保留计划');
                                // 判断 SKU、barCode 在唯一表是否已存在
                                if (
                                    UniqueCommodity::query()
                                        ->where('SKU', $duplCommodity->SKU)
                                        ->exists()
                                    && UniqueCommodity::query()
                                    ->where('barCode', $duplCommodity->barCode)
                                    ->exists()
                                ) {
                                    $this->handelMsg('产品：' . $duplCommodity->id . ' - SKU、barCode 已存在不能创建保留计划插入到唯一表');
                                    continue;
                                }

                                $commodityToCreatePlan = $duplCommodity;
                            } else {
                                $this->handelMsg('产品：' . $duplCommodity->id . '非最早创建的商品 - 没有计划 - 不做处理');
                            }
                        }
                    }

                    // 创建保留计划
                    if (1 == $save && $createPlan && $commodityToCreatePlan) {
                        $uniqueCommodity = UniqueCommodity::create($commodityToCreatePlan->toArray());
                        // 保留这里应该插入原商品的 id
                        $uniqueCommodity->id = $commodityToCreatePlan->id;
                        $uniqueCommodity->save();

                        CommodityPlan::create([
                            'plan_type'         => CommodityPlan::PLAN_TYPE_PRESERVE,
                            'state'             => CommodityPlan::STATE_PROCESSED,
                            'user_id'           => $commodityToCreatePlan->user_id,
                            'from_commodity_id' => $commodityToCreatePlan->id,
                            'to_commodity_id'   => $uniqueCommodity->id,
                            'from_SKU'          => $commodityToCreatePlan->SKU,
                            'from_barCode'      => $commodityToCreatePlan->barCode,
                        ]);

                        // 把来源商品的 unique_commodity_id 更新为处理计划的 to_commodity_id
                        $commodityToCreatePlan->unique_commodity_id = $uniqueCommodity->id;
                        $commodityToCreatePlan->save();
                    }
                });
                $subProgressBar->advance();
                $this->handelMsg('SKU ：' . $skuKey . ' - 处理完成');
            }
            $progressBar->advance();
        });
        $progressBar->finish();
        $this->handelMsg('非保留类型的处理计划:' . json_encode($notPreservePlans));
        $this->handelMsg('处理完成');
    }

    private function handelMsg(string $msg, string $type = 'info')
    {
        if ('info' == $type) {
            $this->info($msg);
        } else {
            $this->error($msg);
        }

        Helper::WriteLog('commodity-merge-pre-process-init-diff-user-same-sku-commodities', $msg);
    }
}
