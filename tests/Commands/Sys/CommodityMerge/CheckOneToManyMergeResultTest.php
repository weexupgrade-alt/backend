<?php

namespace Sys\CommodityMerge;

use App\BulkCommodity;
use App\CommodityPlan;
use App\UniqueCommodity;
use App\WarehouseCommoditiesArea;
use Tests\Unit\UnitTestCase;

class CheckOneToManyMergeResultTest extends UnitTestCase
{
    public function testCheckOneToManyMergeResult()
    {
        // 测试一下数据修改不完全的情况
        $userId = 80000;
        $SKU = 'zpc001';
        $newCommodity = factory(BulkCommodity::class)->create([
            'SKU' => $SKU,
            'user_id' => $userId
        ]);
        $oldCommodity1 = factory(BulkCommodity::class)->create([
            'SKU' => $SKU,
            'user_id' => $userId
        ]);
        $oldCommodity2 = factory(BulkCommodity::class)->create([
            'SKU' => $SKU,
            'user_id' => $userId
        ]);
        $oldCommodity1->delete();
        $oldCommodity2->delete();

        $uniqueCommodity = factory(UniqueCommodity::class)->create([
            'SKU' => $SKU,
            'user_id' => $userId,
        ]);
        // 创建合并计划
        factory(CommodityPlan::class)->create([
            'to_commodity_id' => $uniqueCommodity,
            'state' => CommodityPlan::STATE_PROCESSED,
            'updated_at' => now(),
        ]);
        factory(CommodityPlan::class)->create([
            'to_commodity_id' => $uniqueCommodity,
            'state' => CommodityPlan::STATE_PROCESSED,
            'updated_at' => now(),
        ]);
        factory(CommodityPlan::class)->create([
            'to_commodity_id' => $uniqueCommodity,
            'state' => CommodityPlan::STATE_PROCESSED,
            'updated_at' => now(),
        ]);
        print_r($oldCommodity2->id);
        echo PHP_EOL;
        print_r($oldCommodity1->id);
        echo PHP_EOL;

        // 整理一些问题数据
        factory(WarehouseCommoditiesArea::class)->create([
            'commodity_id' => $oldCommodity1->id,
        ]);

        $this->artisan('sys:commodity-merge:check-one-to-many-merge-result')
            ->assertSuccessful();
//            ->expectsOutput("模型：WarehouseCommoditiesArea，依然存在旧产品ID，[{$oldCommodity2->id},{$oldCommodity1->id}]，请查找原因并进行修复");
    }
}
