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

class PreserveCommoditiesWhichUniqueCommodityIdIsNull extends Command
{
    use ConfirmableTrait;

    protected $signature = 'ones:commodityMergePreprocess:preserve-commodities-which-unique-commodity-id-is-null {--save=0}';
    protected $description = '保留最终 v2 产品表 unique_commodity_id 为 null 的，SKU、barCode 不重复的产品';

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

        $excludeIds = [
            '513909850187632640',
            '91132',
            '660432304413478912',
            '670980584197197824',
            '644804731415433216',
            '644804731469959168',
            '662534647481241600',
            '516489851302973440',
            '609565876341051392',
            '645187039138025472',
            '623343612142424064',
            '595800115839635456',
            '618271198123528192',
            '423411118174769152'
        ];

        // unique_commodity_id 为 null 的产品
        $beforeV2CommoditiesCount = DB::table('v2_commodities')
            ->whereNull('unique_commodity_id')
            ->whereNull('deleted_at')
            ->whereNotIn('id', $excludeIds)
            ->count();
        $this->handelMsg('需要处理的产品数量：' . $beforeV2CommoditiesCount);

        $chunkNum = 100;
        $totalChunks = (int)ceil($beforeV2CommoditiesCount / $chunkNum);
        $progressBar = $this->output->createProgressBar($totalChunks);
        $progressBar->start();

        Commodity::query()
            ->withoutGlobalScope(DataTypeScope::class)
            ->whereNull('unique_commodity_id')
            ->whereNull('deleted_at')
            ->whereNotIn('id', $excludeIds)
            ->chunkById($chunkNum, function ($commodities) use ($progressBar, $save) {
                foreach ($commodities as $commodity) {
                    $this->handelMsg("为 {$commodity->id} 创建保留计划");
                    if (1 == $save) {
                        DB::transaction(function () use ($commodity) {
                            $uniqueCommodity = UniqueCommodity::create($commodity->toArray());
                            // 保留这里应该插入原商品的 id
                            $uniqueCommodity->id = $commodity->id;
                            $uniqueCommodity->save();

                            CommodityPlan::create([
                                'plan_type'         => CommodityPlan::PLAN_TYPE_PRESERVE,
                                'state'             => CommodityPlan::STATE_PROCESSED,
                                'user_id'           => $commodity->user_id,
                                'from_commodity_id' => $commodity->id,
                                'to_commodity_id'   => $uniqueCommodity->id,
                                'from_SKU'          => $commodity->SKU,
                                'from_barCode'      => $commodity->barCode,
                            ]);

                            // 把来源商品的 unique_commodity_id 更新为处理计划的 to_commodity_id
                            $commodity->unique_commodity_id = $uniqueCommodity->id;
                            $commodity->save();
                        });
                    }
                }
                $progressBar->advance();
                gc_collect_cycles(); // 处理每个块后清理内存
            });

        $progressBar->finish();

        // unique_commodity_id 为 null 的产品
        $afterV2CommoditiesCount = DB::table('v2_commodities')
            ->whereNull('unique_commodity_id')
            ->whereNull('deleted_at')
            ->whereNotIn('id', $excludeIds)
            ->count();

        $this->handelMsg('处理后还需要处理的产品数量：' . $afterV2CommoditiesCount);
        if ($afterV2CommoditiesCount > 0) {
            $this->handelMsg('处理后还需要处理的产品数量：' . $beforeV2CommoditiesCount, 'error');
        } else {
            $this->handelMsg('所有符合条件的产品已创建保留计划');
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

        Helper::WriteLog('commodity-merge-pre-process-preserve-commodities-which-unique-commodity-id-is-null', $msg);
    }
}
