<?php

namespace App\Console\Commands\Ones\CommodityMerge;

use App\BulkCommodity;
use App\Commodity;
use App\Services\DataType\Scopes\DataTypeScope;
use App\UniqueCommodity;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class FixUniqueCommodityStateIsNull extends Command
{
    protected $signature = 'ones:commodity-merge:fix-unique-commodity-state-is-null';
    protected $description = '修复唯一产品表 state 为null 的情况';

    /**
     * 第一部分没有涵盖所有的修改情况，大约剩3,4个需要手动修改数据的情况，所以两部分分开来跑，
     * 先跑第一部分，然后手动修改数据，然后在跑第二部分
     */
    public function handle()
    {
//        DB::transaction(function () {
//            // 第二部分
//            // 开始处理v2产品表 state 为空的情况
//            $commodity = Commodity::query()
//                ->whereNull('state')
//                ->get();
//            $bulkCommodity = BulkCommodity::query()
//                ->whereNull('state')
//                ->get();
//
//            $count = 0;
//            $commodity->each(function ($c) use (&$count) {
//               // 查询唯一产品表
//                $uniqueCommodity = UniqueCommodity::query()->find($c->unique_commodity_id);
//
//                if ($uniqueCommodity && $uniqueCommodity->state && !is_null($uniqueCommodity->hasBattery)) {
//                    $c->state = $uniqueCommodity->state;
//                    $c->hasBattery = $uniqueCommodity->hasBattery;
//                    $c->image = $c->image ?: $uniqueCommodity->image;
//                    $c->save();
//
//                    echo vsprintf("V2小包产品ID：%s，缺失state字段，从唯一产品表：%s 处补齐缺失字段", [
//                            $c->id,
//                            $uniqueCommodity->id,
//                        ]) . PHP_EOL;
//                    $count++;
//                }
//            });
//
//            $bulkCommodity->each(function ($bc) use (&$count) {
//               // 查询唯一产品表
//                $uniqueCommodity = UniqueCommodity::query()->find($bc->unique_commodity_id);
//                if ($uniqueCommodity && $uniqueCommodity->state && !is_null($uniqueCommodity->hasBattery)) {
//                    $bc->state = $uniqueCommodity->state;
//                    $bc->hasBattery = $uniqueCommodity->hasBattery;
//                    $bc->image = $bc->image ?: $uniqueCommodity->image;
//                    $bc->save();
//
//                    echo vsprintf("V2小包产品ID：%s，缺失state字段，从唯一产品表：%s 处补齐缺失字段", [
//                            $bc->id,
//                            $uniqueCommodity->id,
//                        ]) . PHP_EOL;
//                    $count++;
//                }
//            });
//
//            $allCount = $commodity->count() + $bulkCommodity->count();
//            print_r('需要处理的条数：');
//            print_r($allCount);
//            echo PHP_EOL;
//            print_r('可以通过关联v2 查询的条数：');
//            print_r($count);
//            echo PHP_EOL;
            // ------------------------------------------------

            // 第一部分
//            $uniqueCommodityStateIsNull = UniqueCommodity::query()
//                ->whereNull('state')
//                ->whereNull('deleted_at')
//                ->get();
//
//            $commodity = Commodity::query()
//                ->withoutGlobalScope(DataTypeScope::class)
//                ->withTrashed()
//                ->get();
//
//            $commodityForSKU = $commodity->groupBy('SKU');
//
//            $count = 0;
//            $uniqueCommodityStateIsNull->each(function ($unique) use (&$count, $commodityForSKU) {
//                // 唯一产品去查询v2产品查看下有是否有对应产品存在
//                $v2Commodity = $commodityForSKU[$unique->SKU]
//                    ->where('user_id', $unique->user_id)
//                    ->where('barCode', $unique->barCode);
//                if ($v2Commodity->count() == 1) {
//                    $v2 = $v2Commodity->first();
//                    if ($v2->state) {
//                        $unique->state = $v2->state;
//                        $unique->image = $unique->image ?: $v2->image;
//                        $unique->hasBattery = $v2->hasBattery;
//                    $unique->save();
//
//                        echo vsprintf("唯一产品ID：%s，缺失state字段，从v2产品表：%s 处补齐缺失字段", [
//                                $unique->id,
//                                $v2->id,
//                            ]) . PHP_EOL;
//                        $count++;
//                        return;
//                    }
//                }
//
//                // 去查未删除两个的
//                $v2Commodity = $commodityForSKU[$unique->SKU]
//                    ->where('user_id', $unique->user_id)
//                    ->where('barCode', $unique->barCode)
//                    ->whereNull('deleted_at');
//                if ($v2Commodity->count() == 2) {
//                    $v20 = $v2Commodity->where('data_type', 'commodity')->first();
//                    $v21 = $v2Commodity->where('data_type', 'bulk_commodity')->first();
//                    if ($v20 && $v21) {
//                        if ($v20->state == 'enabled' && $v21->state == 'enabled') {
//                            $isFix = false;
//                            if ($unique->hasBattery == null) {
//                                if ($v21->hasBattery == $v20->hasBattery) {
//                                    $isFix = true;
//                                }
//                            } else {
//                                $isFix = true;
//                            }
//                            if ($isFix) {
//                                $unique->state = $v20->state;
//                                $unique->image = $unique->image ?: $v20->image;
//                                $unique->hasBattery = $v20->hasBattery;
//                            $unique->save();
//
//                                echo vsprintf("唯一产品ID：%s，缺失state字段，从v2产品表：%s 处补齐缺失字段", [
//                                        $unique->id,
//                                        $v20->id,
//                                    ]) . PHP_EOL;
//                                $count++;
//                                return;
//                            }
//                        }
//                    }
//                }
//
//                // 去查删除的
//                $v2Commodity = $commodityForSKU[$unique->SKU]
//                    ->where('user_id', $unique->user_id)
//                    ->where('barCode', $unique->barCode)
//                    ->whereNotNull('deleted_at');
//                if ($v2Commodity->count() == 2) {
//                    $v20 = $v2Commodity->where('data_type', 'commodity')->first();
//                    $v21 = $v2Commodity->where('data_type', 'bulk_commodity')->first();
//                    if ($v20 && $v21) {
//                        if ($v20->state == 'enabled' && $v21->state == 'enabled') {
//                            $isFix = false;
//                            if ($unique->hasBattery == null) {
//                                if ($v21->hasBattery == $v20->hasBattery) {
//                                    $isFix = true;
//                                }
//                            } else {
//                                $isFix = true;
//                            }
//                            if ($isFix) {
//                                $unique->state = $v20->state;
//                                $unique->image = $unique->image ?: $v20->image;
//                                $unique->hasBattery = $v20->hasBattery;
//                            $unique->save();
//
//                                echo vsprintf("唯一产品ID：%s，缺失state字段，从v2产品表：%s 处补齐缺失字段", [
//                                        $unique->id,
//                                        $v20->id,
//                                    ]) . PHP_EOL;
//                                $count++;
//                                return;
//                            }
//                        }
//                    }
//                }
//
//                print_r($unique->id);
//                echo PHP_EOL;
//            });
//
//            print_r('需要处理的条数：');
//            print_r($uniqueCommodityStateIsNull->count());
//            echo PHP_EOL;
//            print_r('可以通过关联v2 查询的条数：');
//            print_r($count);
//            echo PHP_EOL;
//        });
    }
}
