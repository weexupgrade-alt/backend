<?php

namespace Tests\Unit\Controllers\Http\Controllers\Home\CommodityMergePreprocess;

use App\CommodityPlan;
use App\User;
use Database\Seeders\TestingSeeder;
use Tests\FeatureTestCase;

class ConfirmCommodityPlanTest extends FeatureTestCase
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
     * confirmCommodityPlan - 确认产品处理计划 - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testConfirmCommodityPlanSuccess()
    {
        $commodityPlan = factory(CommodityPlan::class)->create();

        $resposne = $this->signIn($this->user)->patch(route('home.commodities-merge-preprocess.commodity-plans.confirm', [
            'id' => $commodityPlan->id,
        ]));
        $resposne->assertOk();

        $commodityPlan->refresh();
        $this->assertEquals(CommodityPlan::STATE_WAITING_FOR_BUSINESS_END, $commodityPlan->state);
    }

    /**
     * confirmCommodityPlan - 确认产品处理计划 - 失败
     * @test
     * @group Unit/Controllers
     */
    public function testConfirmCommodityPlanFail()
    {
        $commodityPlan = factory(CommodityPlan::class)->create([
            'state' => CommodityPlan::STATE_PROCESSING,
        ]);

        // 不是草稿状态
        $resposne = $this->signIn($this->user)->patch(route('home.commodities-merge-preprocess.commodity-plans.confirm', [
            'id' => $commodityPlan->id,
        ]));

        $resposne->assertExactJson([
            'message' => '产品处理计划不是「草稿」状态不支持确认',
            'code' => 400,
        ]);

        // 计划存在
        $resposne = $this->signIn($this->user)->patch(route('home.commodities-merge-preprocess.commodity-plans.confirm', [
            'id' => 2342343280980,
        ]));

        $resposne->assertExactJson([
            'message' => '产品处理计划不存在',
            'code' => 400,
        ]);
    }
}
