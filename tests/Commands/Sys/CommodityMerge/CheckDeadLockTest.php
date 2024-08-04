<?php

namespace Sys\CommodityMerge;

use App\Commodity;
use App\CommodityPlan;
use App\Services\CommodityMerge\BaseData;
use Illuminate\Support\Facades\Cache;
use Tests\Unit\UnitTestCase;

class CheckDeadLockTest extends UnitTestCase
{
    public function testCheckDeadLock()
    {
        // 创建一个产品合并计划，并且进行一个手动的锁定
        $commodity = factory(Commodity::class)->create();
        $plan = factory(CommodityPlan::class)->create([
            'from_commodity_id' => $commodity->id,
        ]);
        $key = vsprintf(BaseData::COMMODITY_MERGE_LOCK_FOR_COMMODITY_ID, [$commodity->id]);
        // 锁定产品
        Cache::forever($key, now()->subMinutes(30));
        $this->artisan('sys:commodity-merge:check-deal-lock')
            ->assertSuccessful()
            ->expectsOutput("产品合并计划：{$plan->id}，对应产品ID：{$commodity->id}，已经锁定了：30分钟，请注意观察");
    }
}
