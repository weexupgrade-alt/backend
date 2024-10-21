<?php

namespace Tests\Unit\Controllers\Http\Controllers\Home\CommodityMergePreprocess;

use App\BulkCommodity;
use App\CommodityPlan;
use App\Models\WarehouseStorageTask;
use App\UniqueCommodity;
use App\User;
use Database\Seeders\TestingSeeder;
use Illuminate\Support\Carbon;
use Tests\FeatureTestCase;

class ConfirmCommodityPlanTest extends FeatureTestCase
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
    //  * confirmCommodityPlan - 确认产品处理计划 - 成功
    //  * @test
    //  * @group Unit/Controllers
    //  */
    // public function testConfirmCommodityPlanSuccess()
    // {
    //     $commodityPlan = factory(CommodityPlan::class)->create([
    //         'plan_type' => CommodityPlan::PLAN_TYPE_DELETE
    //     ]);

    //     // 构造相同 SKU
    //     $bulkCommodity = factory(BulkCommodity::class)->create([
    //         'user_id' => $commodityPlan->user_id,
    //         'SKU' => $commodityPlan->from_SKU,
    //     ]);

    //     $resposne = $this->signIn($this->user)->patch(route('home.commodities-merge-preprocess.commodity-plans.confirm', [
    //         'id' => $commodityPlan->id,
    //     ]));
    //     $resposne->assertOk();

    //     $commodityPlan->refresh();
    //     $this->assertEquals(CommodityPlan::STATE_PROCESSED, $commodityPlan->state);

    //     // 断言小包商品的 unique_commodity_id 是否为计划的 to_commodity_id
    //     $this->assertEquals($commodityPlan->to_commodity_id, $commodityPlan->fromCommodity->refresh()->unique_commodity_id);

    //     // 判断大宗商品是否按照「保留」类型进行了处理
    //     $this->assertEquals(1, CommodityPlan::query()
    //         ->where('from_commodity_id', $bulkCommodity->id)
    //         ->where('plan_type', CommodityPlan::PLAN_TYPE_PRESERVE)
    //         ->where('state', CommodityPlan::STATE_PROCESSED)
    //         ->count());
    //     $this->assertEquals(1, UniqueCommodity::query()
    //         ->where('id', $bulkCommodity->id)
    //         ->count());

    //     // 断言大宗商品的 unique_commodity_id 是否为自身的 id
    //     $this->assertEquals($bulkCommodity->id, $bulkCommodity->refresh()->unique_commodity_id);
    // }

    // /**
    //  * confirmCommodityPlan - 确认产品处理计划 - 失败
    //  * @test
    //  * @group Unit/Controllers
    //  */
    // public function testConfirmCommodityPlanFail()
    // {
    //     $commodityPlan = factory(CommodityPlan::class)->create([
    //         'plan_type' => CommodityPlan::PLAN_TYPE_DELETE,
    //     ]);

    //     // 构造相同 SKU
    //     $bulkCommodity = factory(BulkCommodity::class)->create([
    //         'user_id' => $commodityPlan->user_id,
    //         'SKU' => $commodityPlan->from_SKU,
    //     ]);

    //     // 往唯一产品表插入一个相同 SKU 的产品
    //     factory(UniqueCommodity::class)->create([
    //         'user_id' => 89999,
    //         'SKU' => $commodityPlan->from_SKU,
    //     ]);

    //     $resposne = $this->signIn($this->user)->patch(route('home.commodities-merge-preprocess.commodity-plans.confirm', [
    //         'id' => $commodityPlan->id,
    //     ]));
    //     $resposne->assertExactJson([
    //         'message' => '产品：' . $bulkCommodity->id . ' - ' . $bulkCommodity->SKU . ' - SKU 或 barCode 已存在不能自动创建保留计划',
    //         'code' => 422
    //     ]);

    //     $commodityPlan = factory(CommodityPlan::class)->create([
    //         'state' => CommodityPlan::STATE_PROCESSING,
    //     ]);

    //     // 不是草稿状态
    //     $resposne = $this->signIn($this->user)->patch(route('home.commodities-merge-preprocess.commodity-plans.confirm', [
    //         'id' => $commodityPlan->id,
    //     ]));

    //     $resposne->assertExactJson([
    //         'message' => '产品处理计划不是「草稿」状态不支持确认',
    //         'code' => 400,
    //     ]);

    //     // 计划存在
    //     $resposne = $this->signIn($this->user)->patch(route('home.commodities-merge-preprocess.commodity-plans.confirm', [
    //         'id' => 2342343280980,
    //     ]));

    //     $resposne->assertExactJson([
    //         'message' => '产品处理计划不存在',
    //         'code' => 400,
    //     ]);

    //     // 删除类型，草稿状态
    //     $commodityPlan->plan_type = CommodityPlan::PLAN_TYPE_DELETE;
    //     $commodityPlan->state = CommodityPlan::STATE_DRAFT;
    //     $commodityPlan->save();

    //     // 创建有业务的产品
    //     factory(WarehouseStorageTask::class)->create([
    //         'user_id' => $this->user->id,
    //         'status' => WarehouseStorageTask::STATUS_PICKING,
    //         'commodity_id' => $commodityPlan->fromCommodity->id,
    //     ]);

    //     $resposne = $this->signIn($this->user)->patch(route('home.commodities-merge-preprocess.commodity-plans.confirm', [
    //         'id' => $commodityPlan->id,
    //     ]));

    //     $resposne->assertExactJson([
    //         'message' => '产品处理计划 - ' . $commodityPlan->fromCommodity->SKU . ' - 存在未完成的业务 - 不支持删除',
    //         'code' => 400,
    //     ]);

    //     // 删除类型有库存不能进行确认
    //     $commodityPlan->fromCommodity->addWarehouseMountedCount(10, $this->user->default_warehouse);
    //     $resposne = $this->signIn($this->user)->patch(route('home.commodities-merge-preprocess.commodity-plans.confirm', [
    //         'id' => $commodityPlan->id,
    //     ]));

    //     $resposne->assertExactJson([
    //         'message' => '产品处理计划 - SKU:' . $commodityPlan->fromCommodity->SKU . ' - 仓库 IL1 - 库存数为：10 - 不支持删除',
    //         'code' => 400,
    //     ]);
    // }
}
