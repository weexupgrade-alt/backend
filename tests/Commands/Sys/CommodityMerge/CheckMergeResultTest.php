<?php

namespace Sys\CommodityMerge;

use App\BulkCommodity;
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
//    public function testCommonTest1()
//    {
//        $plan = factory(CommodityPlan::class)->create([
//            'updated_at' => now()->subDays(10),
//            'state' => CommodityPlan::STATE_WAITING_FOR_BUSINESS_END,
//        ]);
//        $this->checkResult("合并计划：{$plan->id}, 处于 {$plan->state} 状态 已经过去了 240 小时，请调查员注意");
//    }
//
//    public function testCommonTest2()
//    {
//        $plan = factory(CommodityPlan::class)->create();
//        DB::table('unique_commodities')->delete();
//        $this->checkResult("合并计划：{$plan->id}, to_commodity_id：{$plan->to_commodity_id}，在唯一表中查询不到数据");
//    }
//
//    public function testCommonTest3()
//    {
//        $plan = factory(CommodityPlan::class)->create([
//            'from_commodity_id' => 1,
//        ]);
//        $plan2 = factory(CommodityPlan::class)->create([
//            'from_commodity_id' => 1,
//        ]);
//        $this->checkResult("合并计划：{$plan->id} | {$plan2->id}, from_commodity_id 相同");
//    }
//
//    public function testCommonTest4()
//    {
//        $plan = factory(UniqueCommodity::class)->create();
//        $this->checkResult("唯一产品：{$plan->id}，在v2产品表中没有查询到数据");
//    }
//
//    public function testCommonTest5()
//    {
//        $plan = factory(CommodityPlan::class)->create([
//            'state' => CommodityPlan::STATE_DRAFT,
//            'to_commodity_id' => 2,
//        ]);
//        $plan2 = factory(CommodityPlan::class)->create([
//            'state' => CommodityPlan::STATE_PROCESSED,
//            'to_commodity_id' => 2,
//        ]);
//        $this->checkResult("合并计划：{$plan->id} | {$plan2->id}, 有已完成但是还有其他状态");
//    }
//
//    public function testCommonTest6()
//    {
//        $uni1 = factory(UniqueCommodity::class)->create([
//            'SKU' => 123,
//            'barCode' => 'zxc',
//        ]);
//        $uni2 = factory(UniqueCommodity::class)->create([
//            'SKU' => 123,
//            'barCode' => 'zxc',
//        ]);
//        $this->checkResult("合并计划：{$uni1->id} | {$uni2->id}, SKU 相同");
//        $this->checkResult("合并计划：{$uni1->id} | {$uni2->id}, barCode 相同");
//    }
//
//    public function testCommonTest7()
//    {
//        $unique = factory(UniqueCommodity::class)->create();
//        $c = factory(Commodity::class)->create([
//            'unique_commodity_id' => $unique->id,
//        ]);
//        $this->checkResult("v2产品表：{$c->id}，唯一产品表：{$unique->id}，字段数据不相同");
//    }
//
//    public function testCommonTest8()
//    {
//        $c = factory(Commodity::class)->create([
//            'SKU' => 123,
//            'barCode' => 'zxc',
//        ]);
//        $plan = factory(CommodityPlan::class)->create([
//            'from_commodity_id' => $c->id,
//            'from_SKU' => 123,
//            'from_barCode' => 'zxc',
//            'plan_type' => CommodityPlan::PLAN_TYPE_MODIFY,
//        ]);
//        $this->checkResult("合并计划表：{$plan->id}, 对应v2产品表的产品SKU 和 barCode 和修改之前一样");
//    }
//
//    public function testCommonTest9()
//    {
//        $unique = factory(UniqueCommodity::class)->create();
//        $plan = factory(CommodityPlan::class)->create([
//            'to_commodity_id' => $unique->id,
//            'plan_type' => CommodityPlan::PLAN_TYPE_PRESERVE,
//        ]);
//        DB::table('v2_commodities')->delete();
//        $this->checkResult("唯一产品：{$unique->id}，合并计划：{$plan->id}，在合并计划表中查询不到from_commodity_id 对应的v2产品");
//    }
//
//    public function testCommonTest10()
//    {
//        $unique = factory(UniqueCommodity::class)->create();
//        $commodity1 = factory(Commodity::class)->create();
//        $commodity2 = factory(BulkCommodity::class)->create();
//        $plan1 = factory(CommodityPlan::class)->create([
//            'from_commodity_id' => $commodity1->id,
//            'to_commodity_id' => $unique->id,
//            'plan_type' => CommodityPlan::PLAN_TYPE_MERGE,
//        ]);
//        $plan1->plan_type = CommodityPlan::PLAN_TYPE_MERGE;
//        $plan1->save();
//
//        $plan2 = factory(CommodityPlan::class)->create([
//            'from_commodity_id' => $commodity2->id,
//            'to_commodity_id' => $unique->id,
//            'plan_type' => CommodityPlan::PLAN_TYPE_MERGE,
//        ]);
//        $plan2->plan_type = CommodityPlan::PLAN_TYPE_MERGE;
//        $plan2->save();
//
//        // 清楚干扰数据
//        DB::table('unique_commodities')->whereNotIn('id', [$unique->id])->delete();
//        DB::table('v2_commodities')->whereNotIn('id', [$commodity1->id, $commodity2->id])->delete();
//        DB::table('commodity_plans')->whereNotIn('id', [$plan1->id, $plan2->id])->delete();
//        $this->checkResult("唯一产品：{$unique->id}，通过合并修改计划，在v2产品表能查询出来的两个产品数据属性不同");
//    }
//
//    public function testCommonTest11()
//    {
//        $unique = factory(UniqueCommodity::class)->create();
//        $commodity1 = factory(Commodity::class)->create([
//            'SKU' => $unique->SKU,
//        ]);
//        $commodity2 = factory(BulkCommodity::class)->create([
//            'SKU' => $unique->SKU,
//        ]);
//        $commodity3 = factory(BulkCommodity::class)->create([
//            'SKU' => $unique->SKU,
//        ]);
//        $plan1 = factory(CommodityPlan::class)->create([
//            'from_commodity_id' => $commodity1->id,
//            'to_commodity_id' => $unique->id,
//            'plan_type' => CommodityPlan::PLAN_TYPE_MERGE,
//        ]);
//        $plan2 = factory(CommodityPlan::class)->create([
//            'from_commodity_id' => $commodity2->id,
//            'to_commodity_id' => $unique->id,
//            'plan_type' => CommodityPlan::PLAN_TYPE_MERGE,
//        ]);
//        $plan3 = factory(CommodityPlan::class)->create([
//            'from_commodity_id' => $commodity3->id,
//            'to_commodity_id' => $unique->id,
//            'plan_type' => CommodityPlan::PLAN_TYPE_MERGE,
//        ]);
//
//        // 清楚干扰数据
//        DB::table('unique_commodities')->whereNotIn('id', [$unique->id])->delete();
//        DB::table('v2_commodities')->whereNotIn('id', [$commodity1->id, $commodity2->id, $commodity3->id])->delete();
//        DB::table('commodity_plans')->whereNotIn('id', [$plan1->id, $plan2->id, $plan3->id])->delete();
//
//        $this->checkResult("唯一产品：{$unique->id}，对应SKU：{$unique->SKU}，走的是一对多合并计划，但是在v2产品表能查询出来不是两个未删除的产品数据");
//    }
//
//    public function testCommonTest12()
//    {
//        $unique = factory(UniqueCommodity::class)->create();
//        $commodity1 = factory(Commodity::class)->create();
//        $commodity2 = factory(BulkCommodity::class)->create();
//        $plan1 = factory(CommodityPlan::class)->create([
//            'from_commodity_id' => $commodity1->id,
//            'to_commodity_id' => $unique->id,
//            'plan_type' => CommodityPlan::PLAN_TYPE_MERGE,
//        ]);
//        $plan2 = factory(CommodityPlan::class)->create([
//            'from_commodity_id' => $commodity2->id,
//            'to_commodity_id' => $unique->id,
//            'plan_type' => CommodityPlan::PLAN_TYPE_MERGE,
//        ]);
//
//        // 清楚干扰数据
//        DB::table('unique_commodities')->whereNotIn('id', [$unique->id])->delete();
//        DB::table('v2_commodities')->whereNotIn('id', [$commodity1->id, $commodity2->id])->delete();
//        DB::table('commodity_plans')->whereNotIn('id', [$plan1->id, $plan2->id])->delete();
//
//        $this->checkResult("唯一产品：{$unique->id}，通过合并修改计划，在v2产品表能查询出来的两个产品数据属性不同");
//    }
//
//    public function checkResult($msg): void
//    {
//        ob_start();
//
//        $this->artisan('sys:commodity-merge:check-merge-result');
//
//        $output = ob_get_clean();
//        $this->assertStringContainsString($msg, $output);
//    }
}
