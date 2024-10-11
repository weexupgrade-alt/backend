<?php

namespace Tests\Unit\Models;

use App\BulkCommodity;
use App\Commodity;
use App\CommodityPlan;
use App\Services\DataType\Scopes\DataTypeScope;
use App\UniqueCommodity;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Tests\FeatureTestCase;

class CommodityPlanTest extends FeatureTestCase
{
    use DatabaseTransactions;

    protected $user;

    public function setUp(): void
    {
        parent::setUp();
        $this->seed(TestingSeeder::class);

        $user = User::query()->first();
        $this->user = $user;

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
     * 产品处理计划合并 状态不是 processing - 失败
     * @test
     * @group Unit/Models
     */
    public function testRunMergeStateNotProcessingFail()
    {
        $commodityPlan =  factory(CommodityPlan::class)->create();
        $this->expectExceptionMessage('计划 - ' . $commodityPlan->id . ' - 为「draft」状态不支持执行合并');
        $commodityPlan->runMerge();
    }

    /**
     * 产品处理计划合并 - 删除类型 - 成功
     * @test
     * @group Unit/Models
     */
//    public function testRunMergeDeleteTypeSuccess()
//    {
//        $commodityPlan =  factory(CommodityPlan::class)->create([
//            'state' => CommodityPlan::STATE_PROCESSING,
//            'plan_type' => CommodityPlan::PLAN_TYPE_DELETE,
//        ]);
//        $commodityPlan->to_commodity_id = $commodityPlan->fromCommodity->id;
//        $commodityPlan->save();
//
//        $commodityPlan->fromCommodity->unique_commodity_id = $commodityPlan->to_commodity_id;
//        $commodityPlan->fromCommodity->save();
//
//        $uniqueCommodity = UniqueCommodity::create($commodityPlan->fromCommodity->toArray());
//        // 删除这里应该插入原商品的 id
//        $uniqueCommodity->id = $commodityPlan->from_commodity_id;
//        $uniqueCommodity->save();
//
//
//        $commodityPlan->runMerge();
//
//        // 断言任务是否完成
//        $commodityPlan->refresh();
//        $this->assertEquals(CommodityPlan::STATE_PROCESSED, $commodityPlan->state);
//
//        // 断言来源商品被删除
//        $this->assertNotNull($commodityPlan->fromCommodity()->withTrashed()->first()->deleted_at);
//
//        // 断言目标商品被删除
//        $this->assertNotNull($commodityPlan->toCommodity()->withTrashed()->first()->deleted_at);
//
//        // 断言来源商品的 unique_commodity_id 符合预期
//        $this->assertEquals($commodityPlan->to_commodity_id, $commodityPlan->fromCommodity()->withTrashed()->first()->unique_commodity_id);
//    }

    /**
     * 产品处理计划合并 - 删除类型 - 创建计划时没有插入唯一表 - 成功
     * @test
     * @group Unit/Models
     */
//    public function testRunMergeDeleteTypeNotCreateUniqueCommoditySuccess()
//    {
//        $fromCommodity = factory(Commodity::class)->create([
//            'user_id' => User::query()->first()->id
//        ]);
//
//        $commodityPlan =  factory(CommodityPlan::class)->create([
//            'state' => CommodityPlan::STATE_PROCESSING,
//            'plan_type' => CommodityPlan::PLAN_TYPE_DELETE,
//            'from_commodity_id' => $fromCommodity->id,
//            'to_commodity_id' => $fromCommodity->id,
//        ]);
//        $commodityPlan->fromCommodity->unique_commodity_id = $commodityPlan->to_commodity_id;
//        $commodityPlan->fromCommodity->save();
//        $commodityPlan->runMerge();
//
//        // 断言任务是否完成
//        $commodityPlan->refresh();
//        $this->assertEquals(CommodityPlan::STATE_PROCESSED, $commodityPlan->state);
//
//        // 断言来源商品被删除
//        $this->assertNotNull($commodityPlan->fromCommodity()->withTrashed()->first()->deleted_at);
//
//        // 断言目标商品被删除
//        $this->assertNotNull($commodityPlan->toCommodity()->withTrashed()->first()->deleted_at);
//
//        // 断言来源商品的 unique_commodity_id 符合预期
//        $this->assertEquals($commodityPlan->to_commodity_id, $commodityPlan->fromCommodity()->withTrashed()->first()->unique_commodity_id);
//    }

    /**
     * 产品处理计划合并 - 删除类型 - 被删除产品不在唯一表 - 成功
     * @test
     * @group Unit/Models
     */
//    public function testRunMergeDeleteTypeNotExistUniqueCommoditySuccess()
//    {
//        $commodityPlan =  factory(CommodityPlan::class)->create([
//            'state' => CommodityPlan::STATE_PROCESSING,
//            'plan_type' => CommodityPlan::PLAN_TYPE_DELETE,
//        ]);
//        $commodityPlan->to_commodity_id = $commodityPlan->fromCommodity->id;
//        $commodityPlan->save();
//
//        $commodityPlan->fromCommodity->unique_commodity_id = $commodityPlan->to_commodity_id;
//        $commodityPlan->fromCommodity->save();
//
//        $commodityPlan->runMerge();
//
//        // 断言任务是否完成
//        $commodityPlan->refresh();
//        $this->assertEquals(CommodityPlan::STATE_PROCESSED, $commodityPlan->state);
//
//        // 断言来源商品被删除
//        $this->assertNotNull($commodityPlan->fromCommodity()->withTrashed()->first()->deleted_at);
//
//        // 断言目标商品被删除
//        $this->assertNotNull($commodityPlan->toCommodity()->withTrashed()->first()->deleted_at);
//
//        // 断言来源商品的 unique_commodity_id 符合预期
//        $this->assertEquals($commodityPlan->to_commodity_id, $commodityPlan->fromCommodity()->withTrashed()->first()->unique_commodity_id);
//    }

    /**
     * 产品处理计划合并 - 修改类型 - 成功
     * @test
     * @group Unit/Models
     */
//    public function testRunMergeModifyTypeSuccess()
//    {
//        $commodityPlan =  factory(CommodityPlan::class)->create([
//            'state' => CommodityPlan::STATE_PROCESSING,
//            'plan_type' => CommodityPlan::PLAN_TYPE_MODIFY,
//        ]);
//        $uniqueCommodity = $commodityPlan->toCommodity;
//        $fromCommodityId = $commodityPlan->from_commodity_id;
//
//        $commodityPlan->runMerge();
//
//        // 断言任务是否完成
//        $commodityPlan->refresh();
//        $this->assertEquals(CommodityPlan::STATE_PROCESSED, $commodityPlan->state);
//
//        // id 互换以后，原产品应该还在，目标产品因为互换id会被软删
//        $this->assertNull($commodityPlan->fromCommodity()->withTrashed()->first()->deleted_at);
//        $this->assertNotNull($commodityPlan->toCommodity()->withTrashed()->first()->deleted_at);
//
//        // 断言 id 互换以后是否存在对应的商品
//        // 「v2_commodities」表是否存在商品
//        $this->assertNotNull(Commodity::query()
//            ->withoutGlobalScope(DataTypeScope::class)
//            ->where('SKU', $uniqueCommodity->SKU)
//            ->first());
//
//        // 「唯一商品」表是否存在
//        $this->assertNotNull(UniqueCommodity::query()
//            ->where('SKU', $uniqueCommodity->SKU)
//            ->first());
//
//        // 断言来源商品的 unique_commodity_id 符合预期
//        $this->assertEquals($fromCommodityId, $commodityPlan->fromCommodity()->withTrashed()->first()->unique_commodity_id);
//    }

    /**
     * 产品处理计划合并 合并类型（一对一） - 成功
     * @test
     * @group Unit/Models
     */
//    public function testRunMergeMergeTypeOneOnOneSuccess()
//    {
//        $sku1 = 'SKU' . $this->user->id . '01';
//        $bulkCommodity = factory(BulkCommodity::class)->create([
//            'SKU' => $sku1,
//            'user_id' => $this->user->id,
//        ]);
//        $bulkCommodity->id;
//
//        $commodity = factory(Commodity::class)->create([
//            'SKU' => $sku1,
//            'user_id' => $this->user->id,
//        ]);
//        $commodity->id;
//
//        $sku2 = 'SKU' . $this->user->id . '02';
//        $uniqueCommodity = factory(UniqueCommodity::class)->create([
//            'SKU' => $sku2,
//            'user_id' => $this->user->id,
//        ]);
//
//        $commodityPlan1 =  factory(CommodityPlan::class)->create([
//            'from_commodity_id' => $bulkCommodity->id,
//            'to_commodity_id' => $uniqueCommodity->id,
//            'state' => CommodityPlan::STATE_PROCESSING,
//            'plan_type' => CommodityPlan::PLAN_TYPE_MERGE,
//        ]);
//
//        $commodityPlan2 =  factory(CommodityPlan::class)->create([
//            'from_commodity_id' => $commodity->id,
//            'to_commodity_id' => $uniqueCommodity->id,
//            'state' => CommodityPlan::STATE_PROCESSING,
//            'plan_type' => CommodityPlan::PLAN_TYPE_MERGE,
//        ]);
//
//        $commodityPlan1->runMerge();
//
//        // 断言任务是否完成
//        $commodityPlan1->refresh();
//        $commodityPlan2->refresh();
//        $this->assertEquals(CommodityPlan::STATE_PROCESSED, $commodityPlan1->state);
//        $this->assertEquals(CommodityPlan::STATE_PROCESSED, $commodityPlan2->state);
//
//        // id 互换以后，原产品不会被软删，目标产品也不会被软删
//        $this->assertNull($commodityPlan1->fromCommodity()->withTrashed()->first()->deleted_at);
//        $this->assertNull($commodityPlan1->toCommodity()->withTrashed()->first()->deleted_at);
//        $this->assertNull($commodityPlan2->fromCommodity()->withTrashed()->first()->deleted_at);
//        $this->assertNull($commodityPlan2->toCommodity()->withTrashed()->first()->deleted_at);
//
//        // 断言 id 互换以后是否存在对应的商品
//        // 「v2_commodities」表是否存在唯一商品对应的小包商品
//        $this->assertNotNull(Commodity::query()
//            ->where('SKU', $uniqueCommodity->SKU)
//            ->first());
//
//        // 「v2_commodities」表是否存在唯一商品对应的大宗商品
//        $this->assertNotNull(BulkCommodity::query()
//            ->where('SKU', $uniqueCommodity->SKU)
//            ->first());
//
//        // 断言来源商品的 unique_commodity_id 符合预期
//        $this->assertEquals($uniqueCommodity->id, $commodityPlan1->fromCommodity()->withTrashed()->first()->unique_commodity_id);
//        $this->assertEquals($uniqueCommodity->id, $commodityPlan2->fromCommodity()->withTrashed()->first()->unique_commodity_id);
//    }
}
