<?php

namespace Sys\CommodityMerge;

use App\BulkCommodity;
use App\CommodityPlan;
use Tests\Unit\UnitTestCase;

class CheckPlanStateTest extends UnitTestCase
{
    public function testCheckPlanState()
    {
        $userId = 80000;
        $SKU = 'zpc001';
        $bulkCommodity = factory(BulkCommodity::class)->create([
            'SKU' => $SKU,
            'user_id' => 80000,
        ]);

        factory(CommodityPlan::class)->create([
            'to_commodity_id' => $bulkCommodity->id,
            'state' => CommodityPlan::STATE_PROCESSED,
        ]);
        factory(CommodityPlan::class)->create([
            'to_commodity_id' => $bulkCommodity->id,
        ]);
        factory(CommodityPlan::class)->create([
            'to_commodity_id' => $bulkCommodity->id,
        ]);

        $this->artisan('sys:commodity-merge:check-plan-state')->assertSuccessful();
    }
}
