<?php

namespace App\Console\Commands\Ones\CommodityMerge;

use App\Commodity;
use App\CommodityPlan;
use App\Helper;
use App\Services\DataType\Scopes\DataTypeScope;
use App\UniqueCommodity;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class FixCommodityAttributeDiffError extends Command
{
    protected $signature = 'ones:commodity-merge:fix-commodity-attribute-diff-error';

    protected $description = '修复产品表，有唯一产品的字段，但是两者，或者三者属性不同';

    public function handle()
    {
//        DB::transaction(function () {
//            // 将这些字段排除后，需要同步的字段
//            $excludedFields = [
//                'id',
//                'SKU',
//                'barCode',
//                'data_type',
//                'created_at',
//                'updated_at',
//                'deleted_at',
//                'platformSKUs',
//                'sorting_count',
//                'deprecated_storage_count',
//                'return_scan',
//                'platformBarCodes',
//                'unique_commodity_id',
//                'merged_at',
//                'merged_commodity_id',
//                'imageUrl',
//                'user_id',
//                'need_measure',
//            ];
//
//            // 整理数据，数据太多，不使用模型加载，提高效率
//            $commodity = Commodity::query()
//                ->withoutGlobalScope(DataTypeScope::class)
//                ->whereNotNull('unique_commodity_id')
//                ->get();
//
//            $unique = UniqueCommodity::query()
//                ->whereNull('deleted_at')
//                ->get();
//            $uniqueForId = $unique->keyBy('id');
//
//            // 查询合并计划， 主要看下，不是完成的合并计划不用处理
//            $commodityPlan = DB::table('commodity_plans')
//                ->whereNull('deleted_at')
//                ->get();
//            $commodityPlanForToId = $commodityPlan->groupBy('to_commodity_id');
//
//            // 整理一下产品数据
//            $commodityForUnique = $commodity->groupBy('unique_commodity_id');
//            // 创建一个进度条
//            $barCount = $commodityForUnique->count();
//            $bar = $this->output->createProgressBar($barCount);
//
//            $count = 0;
//            $commodityForUnique->each(function ($items) use (&$count, &$bar, $uniqueForId, $commodityPlanForToId, $excludedFields) {
//                $bar->advance();
//
//                // 查看如果合并计划处于未完成的，那么就不需要处理
//                $first = $items->first();
//                // 没有合并计划， 应该是新增的， 正常修改
//                if (!empty($commodityPlanForToId[$first->unique_commodity_id])) {
//                    $plans = $commodityPlanForToId[$first->unique_commodity_id];
//                    // 如果存在未完成的， 则不处理
//                    $plan = $plans->firstWhere('state', '!=', CommodityPlan::STATE_PROCESSED);
//                    if ($plan) {
//                        return;
//                    }
//                }
//
//                // 正式开始处理
//                // 首先查看，是几种产品情况
//                if ($items->count() == 1) {
//                    $commodity = $items->first();
//                    $unique = $uniqueForId[$commodity->unique_commodity_id];
//                    // 一一对应，查看属性是否相同
//                    if (!self::checkCommoditySame($commodity, $unique)) {
//                        // 属性不同，需要处理，以产品表属性为主
//                        // 拿取需要处理的字段
//                        $changes = collect($commodity->toArray())->except($excludedFields);
//                        // 查看哪些数据需要修改
//                        $changesToApply = $changes->filter(function ($value, $key) use ($unique) {
//                            return $unique->$key != $value;
//                        });
//                        if ($changesToApply->isNotEmpty()) {
//                            Helper::writeLog('commodity-merge-model-change-command', json_encode([
//                                'msg' => vsprintf('产品：%s，属性变动（手动修复），同步修改唯一产品表：%s', [$commodity->id, $unique->id]),
//                                'field' => json_encode($changes->toArray()),
//                                'commodity1' =>  json_encode($commodity),
//                                'commodity2' => json_encode($unique)
//                            ]));
//                            $unique->forceFill($changesToApply->toArray());
//                            $unique->save();
//                        }
//                        $count++;
//                    } // 属性相同则不处理
//                    return;
//                }
//
//                // 可以处理
//                // 这种情况下 就要处理三个产品了，
//                if ($items->count() == 2) {
//                    $commodity1 = $items->first();
//                    $commodity2 = $items->last();
//                    $unique = $uniqueForId[$commodity1->unique_commodity_id];
//
//                    // 先看下是否一致
//                    if (!self::checkCommoditySame($commodity1, $commodity2)) {
//                        // 看下哪个更新时间靠后
//                        $calibrationCommodity = null;
//                        if ($commodity1->updated_at->gt($commodity2->updated_at)) {
//                            // 使用commodity1 为标定物
//                            $calibrationCommodity = $commodity1;
//                        } else {
//                            $calibrationCommodity = $commodity2;
//                        }
//
//                        // 在看下唯一产品
//                        if ($unique->updated_at->gt($calibrationCommodity->updated_at)) {
//                            $calibrationCommodity = $unique;
//                        }
//                        // 开始使用标的物进行更新数据
//                        // 需要修改的数据
//                        $changes = collect($calibrationCommodity->toArray())->except($excludedFields);
//                        // 查看哪些数据需要修改
//                        $changesToApply = $changes->filter(function ($value, $key) use ($commodity1) {
//                            return $commodity1->$key != $value;
//                        });
//                        if ($changesToApply->isNotEmpty()) {
//                            Helper::writeLog('commodity-merge-model-change-command', json_encode([
//                                'msg' => vsprintf('产品：%s，属性变动（手动修复），同步修改产品表：%s', [$calibrationCommodity->id, $commodity1->id]),
//                                'field' => json_encode($changes->toArray()),
//                                'commodity1' =>  json_encode($calibrationCommodity),
//                                'commodity2' => json_encode($commodity1)
//                            ]));
//                            $commodity1->forceFill($changesToApply->toArray());
//                            $commodity1->save();
//                        }
//
//                        $changesToApply = $changes->filter(function ($value, $key) use ($commodity2) {
//                            return $commodity2->$key != $value;
//                        });
//                        if ($changesToApply->isNotEmpty()) {
//                            Helper::writeLog('commodity-merge-model-change-command', json_encode([
//                                'msg' => vsprintf('产品：%s，属性变动（手动修复），同步修改产品表：%s', [$calibrationCommodity->id, $commodity2->id]),
//                                'field' => json_encode($changes->toArray()),
//                                'commodity1' =>  json_encode($calibrationCommodity),
//                                'commodity2' => json_encode($commodity2)
//                            ]));
//                            $commodity2->forceFill($changesToApply->toArray());
//                            $commodity2->save();
//                        }
//
//                        $changesToApply = $changes->filter(function ($value, $key) use ($unique) {
//                            return $unique->$key != $value;
//                        });
//                        if ($changesToApply->isNotEmpty()) {
//                            Helper::writeLog('commodity-merge-model-change-command', json_encode([
//                                'msg' => vsprintf('产品：%s，属性变动（手动修复），同步修改唯一产品表：%s', [$calibrationCommodity->id, $unique->id]),
//                                'field' => json_encode($changes->toArray()),
//                                'commodity1' =>  json_encode($calibrationCommodity),
//                                'commodity2' => json_encode($unique)
//                            ]));
//                            $unique->forceFill($changesToApply->toArray());
//                            $unique->save();
//                        }
//                        $count++;
//                        return;
//                    }
//                    // 如果一致，那么看下和唯一产品表是否一致
//                    if (!self::checkCommoditySame($commodity1, $unique)) {
//                        // 如果再用产品属性都一致，那么只用随便找一个产品来更新唯一产品表即可
//                        // 拿取需要处理的字段
//                        $changes = collect($commodity1->toArray())->except($excludedFields);
//                        // 查看哪些数据需要修改
//                        $changesToApply = $changes->filter(function ($value, $key) use ($unique) {
//                            return $unique->$key != $value;
//                        });
//                        if ($changesToApply->isNotEmpty()) {
//                            Helper::writeLog('commodity-merge-model-change-command', json_encode([
//                                'msg' => vsprintf('产品：%s，属性变动（手动修复），同步修改唯一产品表：%s', [$commodity1->id, $unique->id]),
//                                'field' => json_encode($changes->toArray()),
//                                'commodity1' =>  json_encode($commodity1),
//                                'commodity2' => json_encode($unique)
//                            ]));
//                            $unique->forceFill($changesToApply->toArray());
//                            $unique->save();
//                        }
//                        $count++;
//                        return;
//                    }
//                    return;
//                }
//
//                // 意外情况，拿出来看看
//                $this->error($items->first()->unique_commodity_id . '；此唯一产品id 在产品表中有多个');
//            });
//            $bar->finish();
//            echo PHP_EOL;
//
//            $this->info('已经处理的产品条数：' . $count);
//        });
    }

    public static function checkCommoditySame($commodityA, $commodityB)
    {
//        $commodityAArr = $commodityA->toArray();
//        $commodityBArr = $commodityB->toArray();
//
//        // 要排除的字段
//        $excludeFields = [
//            'id',
//            // SKU 和 barCode 不在本次处理计划内
//            'SKU',
//            'barCode',
//            'data_type',
//            'created_at',
//            'updated_at',
//            'deleted_at',
//            'platformSKUs',
//            'sorting_count',
//            'deprecated_storage_count',
//            'return_scan',
//            'platformBarCodes',
//            'unique_commodity_id',
//            'merged_at',
//            'merged_commodity_id',
//            'imageUrl',
//        ];
//
//        // 移除不需要比较的字段
//        foreach ($excludeFields as $field) {
//            unset($commodityAArr[$field]);
//            unset($commodityBArr[$field]);
//        }
//
//        ksort($commodityAArr);
//        ksort($commodityBArr);
//        // 比较剩下的字段
//        return json_encode($commodityAArr) == json_encode($commodityBArr);
    }
}
