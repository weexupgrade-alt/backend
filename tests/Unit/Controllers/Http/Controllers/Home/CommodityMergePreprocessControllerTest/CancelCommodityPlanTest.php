<?php

namespace Tests\Unit\Controllers\Http\Controllers\Home\CommodityMergePreprocess;

use App\CommodityPlan;
use App\UniqueCommodity;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Support\Carbon;
use Tests\FeatureTestCase;

class CancelCommodityPlanTest extends FeatureTestCase
{
    protected $user;

    // public function setUp(): void
    // {
    //     parent::setUp();

    //     parent::setUp();
    //     $this->seed(TestingSeeder::class);
    //     $this->user = User::query()->first();
    //     $this->mockUserPanel([]);

    //     // 将当前时间设置为下午 2 点
    //     $desiredTime = Carbon::create(2024, 8, 1, 14, 0, 0);
    //     Carbon::setTestNow($desiredTime);
    // }

    // public function tearDown(): void
    // {
    //     // 恢复真实时间
    //     Carbon::setTestNow();
    //     parent::tearDown();
    // }

    // /**
    //  * cancelCommodityPlan - 作废产品处理计划 - 成功
    //  * @test
    //  * @group Unit/Controllers
    //  */
    // public function testCancelCommodityPlanSuccess()
    // {
    //     $uniqueCommodity = factory(UniqueCommodity::class)->create();
    //     $commodityPlan = factory(CommodityPlan::class)->create([
    //         'to_commodity_id' => $uniqueCommodity->id,
    //         'plan_type' => CommodityPlan::PLAN_TYPE_MERGE,
    //     ]);
    //     $commodityPlan->fromCommodity->unique_commodity_id = $uniqueCommodity->id;
    //     $commodityPlan->fromCommodity->save();

    //     $commodityPlan1 = factory(CommodityPlan::class)->create([
    //         'to_commodity_id' => $uniqueCommodity->id,
    //         'plan_type' => CommodityPlan::PLAN_TYPE_MERGE,
    //     ]);
    //     $commodityPlan1->fromCommodity->unique_commodity_id = $uniqueCommodity->id;
    //     $commodityPlan1->fromCommodity->save();

    //     // 目标产品是否存在
    //     $this->assertNull($commodityPlan->toCommodity()->withTrashed()->first()->deleted_at);
    //     $this->assertNull($commodityPlan1->toCommodity()->withTrashed()->first()->deleted_at);

    //     // 作废一个计划时，该计划目标产品关联的其他计划也进行作废
    //     $resposne = $this->signIn($this->user)->patch(route('home.commodities-merge-preprocess.commodity-plans.cancel', [
    //         'id' => $commodityPlan->id,
    //     ]));
    //     $resposne->assertOk();

    //     // 断言计划是否被删除
    //     $commodityPlan->refresh();
    //     $commodityPlan1->refresh();
    //     $this->assertEquals(CommodityPlan::STATE_DELETED, $commodityPlan->state);
    //     $this->assertEquals(CommodityPlan::STATE_DELETED, $commodityPlan1->state);
    //     $this->assertNotNull($commodityPlan->deleted_at);
    //     $this->assertNotNull($commodityPlan1->deleted_at);

    //     // 目标产品是否被删除
    //     $this->assertNotNull($commodityPlan->toCommodity()->withTrashed()->first()->deleted_at);
    //     $this->assertNotNull($commodityPlan1->toCommodity()->withTrashed()->first()->deleted_at);

    //     // 断言来源商品的 unique_commodity_id 是否被清空
    //     $this->assertNull($commodityPlan->fromCommodity->refresh()->unique_commodity_id);
    //     $this->assertNull($commodityPlan1->fromCommodity->refresh()->unique_commodity_id);
    // }

    // /**
    //  * cancelCommodityPlan - 作废产品处理计划 - 删除类型 - 成功
    //  * @test
    //  * @group Unit/Controllers
    //  */
    // public function testCancelCommodityPlanDeleteTypeSuccess()
    // {
    //     $uniqueCommodity = factory(UniqueCommodity::class)->create();
    //     $commodityPlan = factory(CommodityPlan::class)->create([
    //         'to_commodity_id' => $uniqueCommodity->id,
    //         'plan_type' => CommodityPlan::PLAN_TYPE_DELETE,
    //     ]);
    //     $commodityPlan->fromCommodity->unique_commodity_id = $uniqueCommodity->id;
    //     $commodityPlan->fromCommodity->save();

    //     // 目标产品是否存在
    //     $this->assertNull($commodityPlan->toCommodity()->withTrashed()->first()->deleted_at);

    //     // 作废一个计划时，该计划目标产品关联的其他计划也进行作废
    //     $resposne = $this->signIn($this->user)->patch(route('home.commodities-merge-preprocess.commodity-plans.cancel', [
    //         'id' => $commodityPlan->id,
    //     ]));
    //     $resposne->assertOk();

    //     // 断言计划是否被删除
    //     $commodityPlan->refresh();

    //     $this->assertEquals(CommodityPlan::STATE_DELETED, $commodityPlan->state);
    //     $this->assertNotNull($commodityPlan->deleted_at);

    //     // 目标产品是否被删除
    //     $this->assertNull($commodityPlan->toCommodity);

    //     // 断言来源商品的 unique_commodity_id 是否被清空
    //     $this->assertNull($commodityPlan->fromCommodity->refresh()->unique_commodity_id);
    // }

    // /**
    //  * cancelCommodityPlan - 作废产品处理计划 - 失败
    //  * @test
    //  * @group Unit/Controllers
    //  */
    // public function testCancelCommodityPlanFail()
    // {
    //     $commodityPlan = factory(CommodityPlan::class)->create([
    //         'state' => CommodityPlan::STATE_PROCESSING,
    //     ]);

    //     // 不是草稿状态
    //     $resposne = $this->signIn($this->user)->patch(route('home.commodities-merge-preprocess.commodity-plans.cancel', [
    //         'id' => $commodityPlan->id,
    //     ]));

    //     $resposne->assertExactJson([
    //         'message' => '产品处理计划不是「草稿」状态不支持作废',
    //         'code' => 400,
    //     ]);

    //     // 计划存在
    //     $resposne = $this->signIn($this->user)->patch(route('home.commodities-merge-preprocess.commodity-plans.cancel', [
    //         'id' => 2342343280980,
    //     ]));

    //     $resposne->assertExactJson([
    //         'message' => '产品处理计划不存在',
    //         'code' => 400,
    //     ]);
    // }
}
