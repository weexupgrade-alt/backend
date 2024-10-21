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
    //  * commodityPlans - 产品合并计划列表 - 成功
    //  * @test
    //  * @group Unit/Controllers
    //  */
    // public function testCommodityPlansSuccess()
    // {
    //     $commodityPlan = factory(CommodityPlan::class)->create([
    //         'from_SKU' => null,
    //     ]);

    //     $resposne = $this->signIn($this->user)->get(route('home.commodities-merge-preprocess.commodity-plans', [
    //         'barCode' =>  $commodityPlan->fromCommodity->barCode . ',' . $commodityPlan->toCommodity->SKU,
    //         'name' =>  $commodityPlan->fromCommodity->declareChineseName,
    //         'categoryId' => $commodityPlan->fromCommodity->category_id,
    //         'state' => $commodityPlan->state,
    //         'planType' => $commodityPlan->plan_type,
    //     ]));
    //     $resposne->assertOk();

    //     // SKU 重复的商品应该出现在查询结果
    //     $resposne->assertSee($commodityPlan->from_SKU);
    //     $resposne->assertSee($commodityPlan->from_barCode);
    //     $resposne->assertSee($commodityPlan->fromCommodity->SKU);
    //     $resposne->assertSee($commodityPlan->toCommodity->SKU);

    //     // 已处理修改类型的计划 from_commodity 和 to_commodity 应该互换
    //     $modifyCommodityPlan = factory(CommodityPlan::class)->create([
    //         'user_id' => $this->user->id,
    //         'plan_type' => CommodityPlan::PLAN_TYPE_MODIFY,
    //         'state' => CommodityPlan::STATE_PROCESSED,
    //     ]);

    //     $modifyFromCommodity = $modifyCommodityPlan->fromCommodity;
    //     $modifyToCommodity = $modifyCommodityPlan->toCommodity;

    //     $resposne = $this->signIn($this->user)->get(route('home.commodities-merge-preprocess.commodity-plans', [
    //         'state' => $modifyCommodityPlan->state,
    //         'planType' => $modifyCommodityPlan->plan_type,
    //     ]));
    //     $resposne->assertOk();

    //     // 断言已处理的修改类型 from_commodity 和 to_commodity 是否互换
    //     $data = json_decode($resposne->getContent(), true)['data']['data'][0];
    //     $resultFromCommodity = $data['from_commodity'];
    //     $resultToCommodity = $data['to_commodity'];

    //     $this->assertEquals($modifyToCommodity->SKU, $resultFromCommodity['SKU']);
    //     $this->assertEquals($modifyFromCommodity->SKU, $resultToCommodity['SKU']);

    //     // 处理中修改类型的计划 from_commodity 和 to_commodity 不应该互换
    //     $modifyCommodityPlan1 = factory(CommodityPlan::class)->create([
    //         'user_id' => $this->user->id,
    //         'plan_type' => CommodityPlan::PLAN_TYPE_MODIFY,
    //         'state' => CommodityPlan::STATE_PROCESSING,
    //     ]);

    //     $modifyFromCommodity1 = $modifyCommodityPlan1->fromCommodity;
    //     $modifyToCommodity1 = $modifyCommodityPlan1->toCommodity;

    //     $resposne = $this->signIn($this->user)->get(route('home.commodities-merge-preprocess.commodity-plans', [
    //         'state' => $modifyCommodityPlan1->state,
    //         'planType' => $modifyCommodityPlan1->plan_type,
    //     ]));
    //     $resposne->assertOk();

    //     // 断言已处理的修改类型 from_commodity 和 to_commodity 不互换
    //     $data = json_decode($resposne->getContent(), true)['data']['data'][0];
    //     $resultFromCommodity1 = $data['from_commodity'];
    //     $resultToCommodity1 = $data['to_commodity'];

    //     $this->assertEquals($modifyToCommodity1->SKU, $resultToCommodity1['SKU']);
    //     $this->assertEquals($modifyFromCommodity1->SKU, $resultFromCommodity1['SKU']);
    // }
}
