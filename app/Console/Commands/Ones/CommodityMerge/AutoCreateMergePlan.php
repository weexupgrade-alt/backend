<?php

namespace App\Console\Commands\Ones\CommodityMerge;

use App\BulkCommodity;
use App\Commodity;
use App\CommodityPlan;
use App\PendingCommodity;
use App\Services\DataType\Scopes\DataTypeScope;
use App\UniqueCommodity;
use App\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class AutoCreateMergePlan extends Command
{
    protected $signature = 'ones:commodity-merge:auto-create-merge-plan';

    protected $description = '创建产品合并冲突id中间数据';

    public $log = [];
    public $errLog = [];

    public function handle()
    {
        DB::transaction(function () {
            $skipTempUser = [
                '82297',
                '82337',
                '82363',
                '83341',
                '82229',
                '83071',
                '82096',
                '81764',
                '83206',
                '80050',
                '80029',
                '82362',
                '81197',
                '82485',
                '83118',
                '82224',
                '82490',
                '83119',
                '80000',
                '82480',
                '81891',
                '83033',
                '83093',
                '83340',
                '81511',
                '83120',
                '82607',
                '83277',
                '83165',
                '82986',
                '83067',
                '83358',
                '83028',
                '83124',
                '82814',
                '82955',
                '81960',
                '82808',
                '83162',
                '82428',
                '80003',
                '82111',
                '82761',
                '81850',
                '82584',
            ];
            $this->info('开始查询所有没有禁用的用户数据');
            // 获取所有没有禁用的用户
            $users = User::query()
                ->where('state', '!=', 'disabled')
                ->get();

            $this->info('用户数据查询完毕');

            // 跳过的用户id
            $skipUserList = [];
            // 无法进行合并的SKU
            $oneSku = [];
            // 创建的合并计划
            $plans = [];

            $bar = $this->output->createProgressBar($users->count());

            $users->each(function ($user, $index) use (&$skipUserList, $bar, &$oneSku, &$plans) {
                $bar->advance();

                // 循环用户开始处理
                $query = PendingCommodity::query()
                    ->withoutGlobalScope(DataTypeScope::class)
                    ->whereRaw('
                (
                    (user_id, "SKU") IN (
                        SELECT user_id, "SKU"
                        FROM v2_commodities
                        WHERE deleted_at IS NULL
                        GROUP BY user_id, "SKU"
                        HAVING COUNT(*) > 1
                    )
                    OR  "SKU" IN (
                        SELECT "SKU"
                        FROM "v2_commodities" vc1
                        WHERE vc1.deleted_at IS NULL
                        GROUP BY "SKU"
                        HAVING COUNT(DISTINCT vc1.user_id) > 1
                    )
                    OR  "barCode" IN (
                        SELECT "barCode"
                        FROM "v2_commodities" vc2
                        WHERE vc2.deleted_at IS NULL
                        GROUP BY "barCode"
                        HAVING COUNT(DISTINCT vc2.user_id) > 1
                    )
                )
            ')
                    ->whereNull('unique_commodity_id')
                    ->whereDoesntHave('commodityPlan')
                    ->where('user_id', $user->id)
                    ->orderBy('created_at')
                    ->get();

                if ($query->count() == 0) {
                    $skipUserList[] = $user->id;
                    return;
                }

                $this->setLog('开始处理用户：' . $user->id);
                // 到这一步是有数据的， 那么看下是否有可合并的产品
                $forSkus = $query->groupBy('SKU');
                $forSkus->each(function ($items) use ($user, &$oneSku, &$plans) {
                    if ($user->id == '81197' && $items->first()->SKU == 'T05') {
                        $this->setErrLog('用户：' . $user->id . '；对应SKU：' . $items->first()->SKU . '；手动跳过');
                        return;
                    }
                    if ($user->id == '82490' && $items->first()->SKU == 'OT43A1KAGC') {
                        $this->setErrLog('用户：' . $user->id . '；对应SKU：' . $items->first()->SKU . '；手动跳过');
                        return;
                    }
                    if ($user->id == '83117' && $items->first()->SKU == 'lanse') {
                        $this->setErrLog('用户：' . $user->id . '；对应SKU：' . $items->first()->SKU . '；手动跳过');
                        return;
                    }

                    if ($items->count() == 1) {
                        $this->setLog('用户：' . $user->id . '；对应SKU：' . $items->first()->SKU . '；只有一个无法合并');
                        $oneSku[] = [
                            'userId' => $user->id,
                            'sku' => $items->first()->SKU
                        ];
                        return;
                    }
                    // 这里要在进行一个判断，如果这个列表里面包含多个小包产品的话，那么就要进行报错了
                    if (
                        $items->filter(function ($item) {
                            return $item->data_type == 'commodity';
                        })->count() >= 2
                    ) {
                        $this->setErrLog("用户：" . $user->id . '；对应SKU：' . $items->first()->SKU . '；存在多个SKU相同的小包产品，无法合并');
                        return;
                    }
                    // 到这里就是一个SKU对应的多个产品，到此开始正式创建合并计划
                    // 看下多个SKU里面是否有小包产品
                    $toCommodity = $items->filter(function ($item) {
                       return $item->data_type == 'commodity';
                    })->first();
                    if (!$toCommodity) {
                        // 如果小包产品不存在，那么以创建时间最早的大宗产品作为目标产品
                        $toCommodity = $items->firstWhere('data_type', 'bulk_commodity');
                    }
                    // 拿到目标产品后，准备进行合并
                    $plan = $this->storeMergePlan($items, $toCommodity, $user->id);
                    $planId = $plan->id;
                    $plans[] = $planId;
                });
            });
            $bar->finish();
            echo PHP_EOL;
            // 存储一下几个数据结构
            file_put_contents(storage_path('auto_create_merge_plan_log.log'), json_encode($this->log));
            file_put_contents(storage_path('auto_create_merge_plan_error_log.log'), json_encode($this->errLog));
            file_put_contents(storage_path('auto_create_merge_plan_ids.log'), json_encode($plans));
            file_put_contents(storage_path('auto_create_merge_plan_one_sku.log'), json_encode($oneSku));
            file_put_contents(storage_path('auto_create_merge_plan_skip_user_ids.log'), json_encode($skipUserList));

        });
    }

    public function storeMergePlan($fromCommodities, $toCommodity, $userId)
    {
        $uniqueCommodity = UniqueCommodity::create($toCommodity->toArray());
        $platformSKUs = [];
        $platformBarCodes = [];

        // 按大宗、小包统计来源产品
        $commodities = [];
        $bulkCommodities = [];

        // 统计来源商品和目标商品尺寸、重量
        $weights = []; // 重量
        $lengths = []; // 长
        $widths  = []; // 宽
        $heights = []; // 高

        $plan = null;
        foreach ($fromCommodities as $fromCommodity) {
            // 统计来源商品类型及库存
            if ('bulk_commodity' == $fromCommodity->data_type) {
                $bulkCommodity = BulkCommodity::query()->find($fromCommodity->id);
                $bulkCommodities[$fromCommodity->id] = [
                    'barCode' => $fromCommodity->barCode,
                    'total_mounted_count' => $bulkCommodity->warehouses()->sum('total_mounted_count'),
                ];
            } else {
                $commodity = Commodity::query()->find($fromCommodity->id);
                $commodities[$fromCommodity->id] = [
                    'barCode' => $fromCommodity->barCode,
                    'total_mounted_count' => $commodity->warehouses()->sum('total_mounted_count'),
                ];
            }

            $plan = CommodityPlan::create([
                'plan_type'         => CommodityPlan::PLAN_TYPE_MERGE,
                'user_id'           => $userId,
                'from_commodity_id' => $fromCommodity->id,
                'to_commodity_id'   => $uniqueCommodity->id,
                'from_SKU'   => $fromCommodity->SKU,
                'from_barCode'   => $fromCommodity->barCode,
            ]);
            $platformSKUs[] = $fromCommodity->SKU;
            $platformBarCodes[] = $fromCommodity->barCode;

            // 统计来源商品尺寸
            $weights[] = $fromCommodity->weight;
            $lengths[] = $fromCommodity->length;
            $widths[]  = $fromCommodity->width;
            $heights[] = $fromCommodity->height;
        }
        $uniqueCommodity->platformSKUs = implode(',', $platformSKUs);
        $uniqueCommodity->platformBarCodes = implode(',', $platformBarCodes);

        // 目标商品尺寸
        $weights[] = $uniqueCommodity->weight;
        $lengths[] = $uniqueCommodity->length;
        $widths[]  = $uniqueCommodity->width;
        $heights[] = $uniqueCommodity->height;

        // 转换为保留两位小数
        $weights = array_map(function ($value) {
            return number_format((float)$value, 2, '.', '');
        }, $weights);
        $lengths = array_map(function ($value) {
            return number_format((float)$value, 2, '.', '');
        }, $lengths);
        $widths = array_map(function ($value) {
            return number_format((float)$value, 2, '.', '');
        }, $widths);
        $heights = array_map(function ($value) {
            return number_format((float)$value, 2, '.', '');
        }, $weights);

        // 尺寸、重量去重
        $weights = array_unique($weights);
        $lengths = array_unique($lengths);
        $widths = array_unique($widths);
        $heights = array_unique($heights);

        // 去重以后总数为 1 说明是一致的，否则不一致,不一致时需要重新测量
        if (
            1 == count($weights)
            && 1 == count($lengths)
            && 1 == count($widths)
            && 1 == count($heights)
        ) {
            $uniqueCommodity->need_measure = false;
        } else {
            $uniqueCommodity->need_measure = true;
        }

        // 判断保留哪个条码
        if (empty($commodities) && !empty($bulkCommodities)) {
            // 只有大宗商品，找出大宗商品中 total_mounted_count 最大的商品的 barCode
            $bulkCommodities = array_values($bulkCommodities);
            usort($bulkCommodities, function ($a, $b) {
                return $b['total_mounted_count'] - $a['total_mounted_count'];
            });
            $bulkCommodity = $bulkCommodities[0];
            $uniqueCommodity->barCode = $bulkCommodity['barCode'];
        } elseif (!empty($commodities)) {
            // 有小包商品，找出小包商品中 total_mounted_count 最大的商品的 barCode
            $commodities = array_values($commodities);
            usort($commodities, function ($a, $b) {
                return $b['total_mounted_count'] - $a['total_mounted_count'];
            });
            $commodity = $commodities[0];
            $uniqueCommodity->barCode = $commodity['barCode'];
        }

        $uniqueCommodity->save();
        return $plan;
    }

    public function setLog($msg)
    {
        $this->info($msg);
        $this->log[] = $msg;
    }

    public function setErrLog($msg)
    {
        $this->error($msg);
        $this->errLog[] = $msg;
    }
}
