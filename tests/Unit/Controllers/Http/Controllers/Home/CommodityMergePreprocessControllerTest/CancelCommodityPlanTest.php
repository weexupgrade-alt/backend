<?php

namespace Tests\Unit\Controllers\Http\Controllers\Home\CommodityMergePreprocess;

use App\CommodityPlan;
use App\User;
use Database\Seeders\TestingSeeder;
use Tests\FeatureTestCase;

class CancelCommodityPlanTest extends FeatureTestCase
{
    protected $user;

    public function setUp(): void
    {
        parent::setUp();

        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->user = User::query()->first();
        $this->mockUserPanel([]);
    }

    /**
     * cancelCommodityPlan - 作废产品处理计划 - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testCancelCommodityPlanSuccess()
    {
        $commodityPlan = factory(CommodityPlan::class)->create();

        // 目标产品是否存在
        $this->assertNotNull($commodityPlan->toCommodity);

        $resposne = $this->signIn($this->user)->patch(route('home.commodities-merge-preprocess.commodity-plans.cancel', [
            'id' => $commodityPlan->id,
        ]));
        $resposne->assertOk();

        // 断言计划是否被删除
        $commodityPlan->refresh();
        $this->assertEquals(CommodityPlan::STATE_DELETED, $commodityPlan->state);
        $this->assertNotNull($commodityPlan->deleted_at);

        // 目标产品是否被删除
        $this->assertNull($commodityPlan->toCommodity);
    }

    /**
     * cancelCommodityPlan - 作废产品处理计划 - 失败
     * @test
     * @group Unit/Controllers
     */
    public function testCancelCommodityPlanFail()
    {
        $commodityPlan = factory(CommodityPlan::class)->create([
            'state' => CommodityPlan::STATE_PROCESSING,
        ]);

        // 不是草稿状态
        $resposne = $this->signIn($this->user)->patch(route('home.commodities-merge-preprocess.commodity-plans.cancel', [
            'id' => $commodityPlan->id,
        ]));

        $resposne->assertExactJson([
            'message' => '产品处理计划不是「草稿」状态不支持作废',
            'code' => 400,
        ]);

        // 计划存在
        $resposne = $this->signIn($this->user)->patch(route('home.commodities-merge-preprocess.commodity-plans.cancel', [
            'id' => 2342343280980,
        ]));

        $resposne->assertExactJson([
            'message' => '产品处理计划不存在',
            'code' => 400,
        ]);
    }
}
