<?php

namespace Tests\Commands\Ones\CommodityMergePreprocess;

use App\BulkCommodity;
use App\Commodity;
use App\CommodityPlan;
use App\UniqueCommodity;
use App\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Database\Seeders\TestingSeeder;
use Illuminate\Support\Facades\DB;
use Tests\FeatureTestCase;

class DeleteCommoditiesWhichUserIsDisabledTest extends FeatureTestCase
{
    use RefreshDatabase;

    private $user = null;

    public function setUp(): void
    {
        parent::setUp();
        $this->artisan('migrate');
        $this->seed(TestingSeeder::class);
        $this->mockUserPanel([]);
        $user = User::query()->first();
        $this->user = $user;
    }

//    public function testDeleteCommoditiesWhichUserIsDisabledSuccess()
//    {
//        $usersCommodities = [];
//        for ($i = 0; $i < 10; $i++) {
//            $user = factory(User::class)->create([
//                'state' => 'disabled'
//            ]);
//
//            for ($j = 0; $j < 10; $j++) {
//                if (0 == $j % 2) {
//                    $commodity = factory(Commodity::class)->create([
//                        'user_id' => $user->id,
//                    ]);
//                    $usersCommodities[$user->id]['commodities'][] = $commodity;
//                } else {
//                    $bulkCommodity = factory(BulkCommodity::class)->create([
//                        'user_id' => $user->id,
//                    ]);
//                    // 唯一表创建建对应的产品
//                    $uniqueCommodity = factory(UniqueCommodity::class)->create([
//                        'user_id' => $user->id
//                    ]);
//                    $uniqueCommodity->id = $bulkCommodity->id;
//                    $uniqueCommodity->save();
//                    $bulkCommodity->unique_commodity_id = $bulkCommodity->id;
//                    $bulkCommodity->save();
//
//                    // 创建保留计划
//                    $plan = factory(CommodityPlan::class)->create([
//                        'user_id' => $user->id,
//                        'from_commodity_id' => $bulkCommodity->id,
//                        'to_commodity_id' => $bulkCommodity->id,
//                        'plan_type' => CommodityPlan::PLAN_TYPE_PRESERVE,
//                        'state' => CommodityPlan::STATE_PROCESSED,
//                    ]);
//
//                    $usersCommodities[$user->id]['bulkCommodities'][] = $bulkCommodity;
//                    $usersCommodities[$user->id]['uniqueCommodities'][] = $uniqueCommodity;
//                    $usersCommodities[$user->id]['plans'][] = $plan;
//                }
//            }
//        }
//
//        $this->artisan('ones:commodityMergePreprocess:delete-commodities-which-user-is-disabled --save=1')
//             ->expectsOutput('所有客户处理完成')
//             ->assertExitCode(0);
//
//        foreach ($usersCommodities as $key => $userCommoditeis) {
//            // 断言原来的处理计划已被删除
//            foreach ($userCommoditeis['plans'] as $plan) {
//                $this->assertNull(CommodityPlan::query()->find($plan->id));
//            }
//
//            // 断言客户删除类型的产品处理计划数是否和产品总数相等
//            $commoditiesCount = DB::table('v2_commodities')
//                ->whereNotNull('deleted_at')
//                ->whereNotNull('unique_commodity_id')
//                ->where('user_id', $key)
//                ->count();
//
//            $deleteCommodityPlansCount = DB::table('commodity_plans')
//                ->where('plan_type', CommodityPlan::PLAN_TYPE_DELETE)
//                ->where('state', CommodityPlan::STATE_PROCESSED)
//                ->where('user_id', $key)
//                ->count();
//            $this->assertEquals($commoditiesCount, $deleteCommodityPlansCount);
//
//            // 断言 v2 表和唯一表测产品数量相同，且都被软删
//            $uniqueCommoditiesCount = DB::table('unique_commodities')
//                ->whereNotNull('deleted_at')
//                ->where('user_id', $key)
//                ->count();
//
//            $this->assertEquals($commoditiesCount, $uniqueCommoditiesCount);
//        }
//    }
}
