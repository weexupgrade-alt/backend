<?php

namespace CommodityMergePreprocessControllerTest;

use App\Commodity;
use App\CommodityPlan;
use App\CommodityWarehouse;
use App\User;
use App\Warehouse;
use App\WarehouseEntry;
use App\WarehouseEntryBox;
use App\WarehouseEntryBoxItem;
use Illuminate\Support\Carbon;
use Tests\Unit\UnitTestCase;

class BatchConfirmCommodityPlanTest extends UnitTestCase
{
    // public function testRequestError()
    // {
    //     $userId = 80000;
    //     $user = User::query()->find($userId);
    //     $url = 'home.commodities-merge-preprocess.commodity-plans.batch-confirm';

    //     // 整理数据提交
    //     $ids = '1,2,3';

    //     $response = $this->signIn($user)->patch(route($url));

    //     $response->assertStatus(400);
    //     $content = json_decode($response->content(), true);
    //     $this->assertEquals('请勾选需要批量确认的合并计划', $content['message']);

    //     $response = $this->signIn($user)->patch(route($url), [
    //         'ids' => $ids
    //     ]);
    //     $response->assertStatus(422);
    //     $content = json_decode($response->content(), true);
    //     $this->assertEquals('勾选的合并计划没有找到对应计划， 请刷新页面重新提交', $content['message']);
    // }

    // public function testCommodityPlanError()
    // {
    //     $userId = 80000;
    //     $user = User::query()->find($userId);
    //     $url = 'home.commodities-merge-preprocess.commodity-plans.batch-confirm';

    //     $plan1 = factory(CommodityPlan::class)->create([
    //         'state' => CommodityPlan::STATE_PROCESSED,
    //     ]);
    //     $plan2 = factory(CommodityPlan::class)->create([
    //         'state' => CommodityPlan::STATE_DRAFT,
    //     ]);
    //     $ids = $plan1->id . ',' . $plan2->id;

    //     $response = $this->signIn($user)->patch(route($url), [
    //         'ids' => $ids
    //     ]);
    //     $response->assertStatus(422);
    //     $content = json_decode($response->content(), true);
    //     $this->assertEquals($plan1->from_SKU . ' 不是「草稿」状态不支持确认', $content['message']);
    // }

    // public function testPlanOk()
    // {
    //     // 将当前时间设置为下午 2 点
    //     $desiredTime = Carbon::create(2024, 8, 1, 14, 0, 0);
    //     Carbon::setTestNow($desiredTime);

    //     $userId = 80000;
    //     $user = User::query()->find($userId);
    //     $url = 'home.commodities-merge-preprocess.commodity-plans.batch-confirm';

    //     $plan1 = factory(CommodityPlan::class)->create([
    //         'state' => CommodityPlan::STATE_DRAFT,
    //         'plan_type' => CommodityPlan::PLAN_TYPE_DELETE,
    //     ]);
    //     $plan2 = factory(CommodityPlan::class)->create([
    //         'state' => CommodityPlan::STATE_DRAFT,
    //         'plan_type' => CommodityPlan::PLAN_TYPE_DELETE,
    //     ]);
    //     $ids = $plan1->id . ',' . $plan2->id;
    //     // 批量确认
    //     $response = $this->signIn($user)->patch(route($url), [
    //         'ids' => $ids
    //     ]);
    //     $response->assertStatus(200);
    //     // 批量删除成功， 查看下合并计划状态
    //     $plan1->refresh();
    //     $this->assertEquals(CommodityPlan::STATE_PROCESSED, $plan1->state);
    //     $plan2->refresh();
    //     $this->assertEquals(CommodityPlan::STATE_PROCESSED, $plan2->state);

    //     Carbon::setTestNow();
    // }

    // /**
    //  * 试一下如果有业务冲突，能否删除
    //  */
    // public function testDeletedBuStatus()
    // {
    //     $userId = 80000;
    //     $user = User::query()->find($userId);
    //     $url = 'home.commodities-merge-preprocess.commodity-plans.batch-confirm';

    //     // 看下有库存不能删除的限制
    //     $commodity = factory(Commodity::class)->create();
    //     // 制造一个业务冲突
    //     $entry = factory(WarehouseEntry::class)->create([
    //         'user_id' => $userId,
    //         'warehouse_id' => 1,
    //     ]);
    //     $entryBox = factory(WarehouseEntryBox::class)->create([
    //         'entry_id' => $entry->id,
    //     ]);
    //     $entryBoxItem = factory(WarehouseEntryBoxItem::class)->create([
    //         'commodity_id' => $commodity->id,
    //         'box_id' => $entryBox->id,
    //     ]);

    //     // 来一个批量确认删除计划
    //     $plan1 = factory(CommodityPlan::class)->create([
    //         'state' => CommodityPlan::STATE_DRAFT,
    //         'plan_type' => CommodityPlan::PLAN_TYPE_DELETE,
    //         'from_commodity_id' => $commodity->id,
    //     ]);
    //     $ids = $plan1->id;
    //     $response = $this->signIn($user)->patch(route($url), [
    //         'ids' => $ids
    //     ]);
    //     $response->assertStatus(422);
    //     $content = json_decode($response->content(), true);
    //     $this->assertEquals("{$plan1->from_SKU} - SKU:{$commodity->SKU} - 存在未完成的业务 - 不支持删除", $content['message']);
    // }
}
