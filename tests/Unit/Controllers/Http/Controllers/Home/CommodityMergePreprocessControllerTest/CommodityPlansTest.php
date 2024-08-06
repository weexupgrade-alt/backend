<?php

namespace Tests\Unit\Controllers\Http\Controllers\Home\CommodityMergePreprocess;

use App\CommodityPlan;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Support\Carbon;
use Tests\FeatureTestCase;

class CommodityPlansTest extends FeatureTestCase
{
    protected $user;

    public function setUp(): void
    {
        parent::setUp();

        parent::setUp();
        $this->seed(TestingSeeder::class);
        $this->user = User::query()->first();
        $this->mockUserPanel([]);

        // 将当前时间设置为下午 2 点
        $desiredTime = Carbon::create(2024, 8, 1, 14, 0, 0);
        Carbon::setTestNow($desiredTime);
    }

    public function tearDown(): void
    {
        // 恢复真实时间
        Carbon::setTestNow();
        parent::tearDown();
    }

    /**
     * commodityPlans - 产品合并计划列表 - 成功
     * @test
     * @group Unit/Controllers
     */
    public function testCommodityPlansSuccess()
    {
        $commodityPlan = factory(CommodityPlan::class)->create([
            'from_SKU' => null,
        ]);


        $resposne = $this->signIn($this->user)->get(route('home.commodities-merge-preprocess.commodity-plans', [
            'barCode' =>  $commodityPlan->fromCommodity->barCode . ',' . $commodityPlan->toCommodity->SKU,
            'name' =>  $commodityPlan->fromCommodity->declareChineseName,
            'categoryId' => $commodityPlan->fromCommodity->category_id,
            'state' => $commodityPlan->state,
            'planType' => $commodityPlan->plan_type,
        ]));
        $resposne->assertOk();

        // SKU 重复的商品应该出现在查询结果
        $resposne->assertSee($commodityPlan->from_SKU);
        $resposne->assertSee($commodityPlan->from_barCode);
        $resposne->assertSee($commodityPlan->fromCommodity->SKU);
        $resposne->assertSee($commodityPlan->toCommodity->SKU);
    }
}
