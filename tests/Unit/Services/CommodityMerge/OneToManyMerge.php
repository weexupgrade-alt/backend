<?php

namespace CommodityMerge;

use App\BulkCommodity;
use App\Commodity;
use App\CommodityPlan;
use App\UniqueCommodity;
use Tests\Unit\UnitTestCase;

class OneToManyMerge extends UnitTestCase
{
    /**
     * 验证一对多的合并
     * @return void
     */
    public function testOneManyMerge()
    {
        $this->artisan('migrate');
        // 一个小包产品，2个大宗产品，3个产品SKU 相同
        $sku = 'zpcTestSku';
        $userId = 80000;

        $commodity = factory(Commodity::class)->create([
            'user_id' => $userId,
            'SKU' => $sku,
            'barCode' => 10000,
        ]);

        // 生成两个大宗产品
        $bulkCommodity1 = factory(BulkCommodity::class)->create([
            'user_id' => $userId,
            'SKU' => $sku,
            'barCode' => 20000,
        ]);
        $bulkCommodity2 = factory(BulkCommodity::class)->create([
            'user_id' => $userId,
            'SKU' => $sku,
            'barCode' => 30000,
        ]);
        // 创建一个最终合并的产品
        $uniqueCommodity = factory(UniqueCommodity::class)->create([
            'user_id' => $userId,
            'SKU' => $sku,
        ]);
        // 创建三个合并计划
        $plan1 = factory(CommodityPlan::class)->create([
            'user_id' => $userId,
            'plan_type' => CommodityPlan::PLAN_TYPE_MERGE,
            'from_commodity_id' => $commodity->id,
            'to_commodity_id' => $uniqueCommodity->id,
            'state' => CommodityPlan::STATE_DRAFT,
        ]);
        $plan2 = factory(CommodityPlan::class)->create([
            'user_id' => $userId,
            'plan_type' => CommodityPlan::PLAN_TYPE_MERGE,
            'from_commodity_id' => $bulkCommodity1->id,
            'to_commodity_id' => $uniqueCommodity->id,
            'state' => CommodityPlan::STATE_DRAFT,
        ]);
        $plan2 = factory(CommodityPlan::class)->create([
            'user_id' => $userId,
            'plan_type' => CommodityPlan::PLAN_TYPE_MERGE,
            'from_commodity_id' => $bulkCommodity2->id,
            'to_commodity_id' => $uniqueCommodity->id,
            'state' => CommodityPlan::STATE_DRAFT,
        ]);

        $plan1->oneToManyMerge();

        $commodity = Commodity::query()
            ->onlyTrashed()
            ->get();
        $this->assertCount(1, $commodity);
        $this->assertNotNull($commodity[0]->deleted_at);

        // 查询新的产品创建出来了没有
        $newMixCommodity = Commodity::query()->where('SKU', $sku)->first();
        $this->assertEquals($uniqueCommodity->barCode, $newMixCommodity->barCode);
        $this->assertEquals($uniqueCommodity->SKU, $newMixCommodity->SKU);
    }
}
