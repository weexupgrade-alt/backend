<?php

namespace Sys\CommodityMerge;

use App\Commodity;
use App\CommodityPlan;
use App\UniqueCommodity;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Unit\UnitTestCase;

class CheckMergeResultTest extends UnitTestCase
{
    /**
     * 测试检查脚本是否可以检查出来各项错误
     * @return void
     */
    public function testCommonTest1()
    {
        $plan = factory(CommodityPlan::class)->create([
            'updated_at' => now()->subDays(10),
            'state' => CommodityPlan::STATE_WAITING_FOR_BUSINESS_END,
        ]);
        $this->checkResult("合并计划：{$plan->id}, 处于 {$plan->state} 状态 已经过去了 240 小时，请调查员注意");
    }

    public function testCommonTest2()
    {
        $plan = factory(CommodityPlan::class)->create();
        DB::table('unique_commodities')->delete();
        $this->checkResult("合并计划：{$plan->id}, to_commodity_id：{$plan->to_commodity_id}，在唯一表中查询不到数据，请调查员前往调查");
    }

    public function testCommonTest3()
    {
        $plan = factory(CommodityPlan::class)->create([
            'from_commodity_id' => 1,
        ]);
        $plan2 = factory(CommodityPlan::class)->create([
            'from_commodity_id' => 1,
        ]);
        $this->checkResult("合并计划：{$plan->id} | {$plan2->id}, from_commodity_id 相同，请调查员前往调查");
    }

    public function testCommonTest4()
    {
        $plan = factory(UniqueCommodity::class)->create();
        $this->checkResult("唯一产品：{$plan->id}，在合并计划表中数量不等于1，请调查员前往调查");
        $this->checkResult("唯一产品：{$plan->id}，在v2产品表中没有查询到数据，请调查员前往调查");
    }

    public function testCommonTest5()
    {
        $plan = factory(CommodityPlan::class)->create([
            'state' => CommodityPlan::STATE_DRAFT,
            'to_commodity_id' => 2,
        ]);
        $plan2 = factory(CommodityPlan::class)->create([
            'state' => CommodityPlan::STATE_PROCESSED,
            'to_commodity_id' => 2,
        ]);
        $this->checkResult("合并计划：{$plan->id} | {$plan2->id}, 有已完成但是还有其他状态，请调查员前往调查");
    }

    public function testCommonTest6()
    {
        $uni1 = factory(UniqueCommodity::class)->create([
            'SKU' => 123,
            'barCode' => 'zxc',
        ]);
        $uni2 = factory(UniqueCommodity::class)->create([
            'SKU' => 123,
            'barCode' => 'zxc',
        ]);
        $this->checkResult("合并计划：{$uni1->id} | {$uni2->id}, SKU 相同，请调查员前往调查");
        $this->checkResult("合并计划：{$uni1->id} | {$uni2->id}, barCode 相同，请调查员前往调查");
    }

    public function checkResult($msg): void
    {
        ob_start();

        $this->artisan('sys:commodity-merge:check-merge-result');

        $output = ob_get_clean();
        $this->assertStringContainsString($msg, $output);
    }
}
