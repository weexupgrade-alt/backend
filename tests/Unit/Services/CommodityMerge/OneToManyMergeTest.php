<?php

namespace CommodityMerge;

use App\Commodity;
use App\CommodityWarehouse;
use App\CommodityPlan;
use App\Services\CommodityMerge\MergeCommodity;
use App\UniqueCommodity;
use App\Warehouse;
use App\WarehouseCommoditiesArea;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\Unit\UnitTestCase;

class OneToManyMergeTest extends UnitTestCase
{
    /**
     * @test
     * 测试一种情况，如果一对多合并，已经有完成的合并计划，那么阻止合并
     */
    public function testMergeState()
    {
        $userId = 80000;
        $bulkCommodity1 = factory(Commodity::class)->create([
            'user_id' => $userId,
        ]);
        $bulkCommodity2 = factory(Commodity::class)->create([
            'user_id' => $userId,
        ]);
        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId,
        ]);
        $uniqueCommodity = factory(UniqueCommodity::class)->create([
            'user_id' => $userId,
        ]);

        $commodityPlan = factory(CommodityPlan::class)->create([
            'from_commodity_id' => $bulkCommodity1->id,
            'to_commodity_id' => $uniqueCommodity->id,
            'state' => CommodityPlan::STATE_PROCESSED
        ]);
        factory(CommodityPlan::class)->create([
            'from_commodity_id' => $bulkCommodity2->id,
            'to_commodity_id' => $uniqueCommodity->id,
            'state' => CommodityPlan::STATE_PROCESSING
        ]);
        factory(CommodityPlan::class)->create([
            'from_commodity_id' => $commodity->id,
            'to_commodity_id' => $uniqueCommodity->id,
            'state' => CommodityPlan::STATE_WAITING_FOR_BUSINESS_END
        ]);

        $merge = new MergeCommodity($commodityPlan->id, $commodityPlan);
        try {
            $merge->merge();
        } catch (\Throwable $e) {
            $this->assertEquals('已经有完成的合并计划了，请检查后再次尝试', $e->getMessage());
        }
    }

}
