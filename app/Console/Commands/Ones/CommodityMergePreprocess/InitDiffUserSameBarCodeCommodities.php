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

class InitDiffUserSameBarCodeCommodities extends Command
{
    use ConfirmableTrait;

    protected $signature = 'ones:commodityMergePreprocess:init-diff-user-same-barCOde-commodities {--save=0}';
    protected $description = '初始化不同用户 barCode 重复的产品预处理数据';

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
                    "barCode" IN (
                        SELECT "barCode"
                        FROM "v2_commodities" vc2
                        WHERE vc2.deleted_at IS NULL
                        GROUP BY "barCode"
                        HAVING COUNT(DISTINCT vc2.user_id) > 1
                    )
                )
            EOF)
            // ->whereNotNull('unique_commodity_id')
            ->whereNull('deleted_at')
            ->orderByRaw('"barCode" desc, created_at asc, user_id desc')
            ->get();

        $commoditiesGroupBarcode = $commodities->groupBy('barCode');

        $totalChunks = (int)ceil($commoditiesGroupBarcode->count() / 100);
        $progressBar = $this->output->createProgressBar($totalChunks);

        $notPreservePlans = [];
        $commoditiesGroupBarcode->chunk(100)->each(function ($barCodes) use ($save, $progressBar, &$notPreservePlans) {
            $subProgressBar = $this->output->createProgressBar(count($barCodes));
            $subProgressBar->start();
            foreach ($barCodes as $barCodeKey => $barCode) {
                DB::transaction(function () use ($save, $barCodeKey, &$notPreservePlans) {
                    $this->handelMsg('开始处理 barCode ：' . $barCodeKey);
                    $duplCommodities = Commodity::query()
                        ->withoutGlobalScope(DataTypeScope::class)
                        ->with([
                            'commodityPlan',
                            'commodityPlan.toCommodity',
                        ])
                        ->where('barCode', $barCodeKey)
                        ->orderBy('created_at', 'asc')
                        ->get();

                    $this->handelMsg('产品数量：' . $duplCommodities->count());
                    /** @var Commodity $duplCommodity */
                    foreach ($duplCommodities as $key => $duplCommodity) {
                        $duplCommodityUserId = $duplCommodity->user_id;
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
                                $this->handelMsg('产品：' . $duplCommodity->id . ' - 计划 - ' . $commodityPlan->id . ' - 最早创建的商品 - 不做处理');
                            }
                        } elseif ($commodityPlan && CommodityPlan::PLAN_TYPE_PRESERVE != $commodityPlan->plan_type) {
                            // 非保留类型的计划，记录下来
                            $notPreservePlans[$barCodeKey][] = $commodityPlan->id;
                            $this->handelMsg('产品：' . $duplCommodity->id . ' - 计划 - ' . $commodityPlan->id . ' - 为非保留计划 ' . $commodityPlan->plan_type . ' - 不做处理');
                        } else {
                            // 没有保留计划，最早创建的商品，创建保留计划
                            if (0 == $key) {
                                $this->handelMsg('产品：' . $duplCommodity->id . ' - 最早创建的商品 - 没有保留计划 - 创建保留计划');
                                if (1 == $save) {
                                    $uniqueCommodity = UniqueCommodity::create($duplCommodity->toArray());
                                    // 保留这里应该插入原商品的 id
                                    $uniqueCommodity->id = $duplCommodity->id;
                                    $uniqueCommodity->save();

                                    CommodityPlan::create([
                                        'plan_type'         => CommodityPlan::PLAN_TYPE_PRESERVE,
                                        'state'             => CommodityPlan::STATE_PROCESSED,
                                        'user_id'           => $duplCommodityUserId,
                                        'from_commodity_id' => $duplCommodity->id,
                                        'to_commodity_id'   => $uniqueCommodity->id,
                                        'from_SKU'          => $duplCommodity->SKU,
                                        'from_barCode'      => $duplCommodity->barCode,
                                    ]);

                                    // 把来源商品的 unique_commodity_id 更新为处理计划的 to_commodity_id
                                    $duplCommodity->unique_commodity_id = $uniqueCommodity->id;
                                    $duplCommodity->save();
                                }
                            } else {
                                $this->handelMsg('产品：' . $duplCommodity->id . '非早创建的商品 - 没有计划 - 不做处理');
                            }
                        }
                    }
                });
                $subProgressBar->advance();
                $this->handelMsg('barCode ：' . $barCodeKey . ' - 处理完成');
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

        Helper::WriteLog('commodity-merge-pre-process-init-diff-user-same-barCode-commodities', $msg);
    }
}
